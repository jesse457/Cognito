<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Stores the drawings made on the board during a live class.
 *
 * Drawings are kept in the shared cache (Redis in production and
 * development, an array store in tests) under a key that combines the
 * classroom id with the live session token. They are loaded into the board
 * state sent to everyone who joins or rejoins the call, and they are
 * deleted when the class session ends or the board is restarted.
 *
 * Surface and page settings stay on the ClassBoard model. Only strokes
 * live here, and only for the duration of one live session.
 *
 * @see BoardSessions::end() deletes the entry when the class ends.
 */
class LiveBoardStore
{
    /** Backstop lifetime for a stored board, in seconds (12 hours). */
    private const TTL_SECONDS = 43_200;

    /** Maximum number of strokes kept for one session. */
    private const MAX_STROKES = 2_000;

    /** Tools whose strokes are closed shapes that can receive a fill. */
    private const FILLABLE_TOOLS = ['rect', 'ellipse', 'triangle', 'diamond', 'pentagon', 'hexagon', 'star'];

    /**
     * Returns every stroke stored for the given session.
     *
     * @return list<array<string, mixed>> strokes in the order they were added
     */
    public function strokesFor(int $classroomId, ?string $sessionToken): array
    {
        if ($sessionToken === null || $sessionToken === '') {
            return [];
        }

        $strokes = $this->store()->get($this->key($classroomId, $sessionToken), []);

        if (! is_array($strokes)) {
            return [];
        }

        return array_values(array_filter(
            $strokes,
            static fn (mixed $stroke): bool => is_array($stroke) && (($stroke['tool'] ?? null) !== 'laser'),
        ));
    }

    /**
     * Adds one stroke to the stored board.
     *
     * Laser strokes are pointer trails rather than drawings, so they are
     * never stored. Adding a stroke id that is already stored does nothing.
     *
     * @param  array<string, mixed>  $stroke  validated stroke fields
     */
    public function add(int $classroomId, string $sessionToken, array $stroke): void
    {
        if (($stroke['tool'] ?? null) === 'laser' || ! isset($stroke['id'])) {
            return;
        }

        $id = (int) $stroke['id'];

        $this->mutate($classroomId, $sessionToken, static function (array $strokes) use ($stroke, $id): array {
            foreach ($strokes as $existing) {
                if (is_array($existing) && (int) ($existing['id'] ?? 0) === $id) {
                    return $strokes;
                }
            }

            $strokes[] = $stroke;

            return array_slice($strokes, -self::MAX_STROKES);
        });
    }

    /**
     * Fills one empty closed shape. Used by the paint bucket.
     *
     * Only a stored closed shape without a fill is changed, so pouring never
     * overwrites a colour another participant already chose. Other strokes
     * and missing ids are left untouched.
     *
     * @param  string  $fill  the fill colour chosen in the toolbar
     */
    public function fill(int $classroomId, string $sessionToken, int $strokeId, string $fill): void
    {
        if ($fill === '') {
            return;
        }

        $this->mutate($classroomId, $sessionToken, static function (array $strokes) use ($strokeId, $fill): array {
            foreach ($strokes as $index => $stroke) {
                if (! is_array($stroke) || (int) ($stroke['id'] ?? 0) !== $strokeId) {
                    continue;
                }

                if (! in_array($stroke['tool'] ?? null, self::FILLABLE_TOOLS, true)) {
                    return $strokes;
                }

                if (($stroke['fill'] ?? '') !== '') {
                    return $strokes;
                }

                $strokes[$index]['fill'] = $fill;

                return $strokes;
            }

            return $strokes;
        });
    }

    /**
     * Removes one stroke by id. Used for per-user undo.
     */
    public function remove(int $classroomId, string $sessionToken, int $strokeId): void
    {
        $this->mutate($classroomId, $sessionToken, static fn (array $strokes): array => array_values(array_filter(
            $strokes,
            static fn (mixed $stroke): bool => ! is_array($stroke) || (int) ($stroke['id'] ?? 0) !== $strokeId,
        )));
    }

    /**
     * Removes every stroke drawn on one surface and page.
     */
    public function clearPage(int $classroomId, string $sessionToken, string $surface, int $page): void
    {
        $this->mutate($classroomId, $sessionToken, static fn (array $strokes): array => array_values(array_filter(
            $strokes,
            static fn (mixed $stroke): bool => ! is_array($stroke)
                || ($stroke['surface'] ?? null) !== $surface
                || (int) ($stroke['page'] ?? 0) !== $page,
        )));
    }

    /**
     * Deletes all strokes stored for one session.
     */
    public function clear(int $classroomId, ?string $sessionToken): void
    {
        if ($sessionToken === null || $sessionToken === '') {
            return;
        }

        $this->store()->forget($this->key($classroomId, $sessionToken));
    }

    /**
     * Builds the cache key for one classroom and session token.
     */
    private function key(int $classroomId, string $sessionToken): string
    {
        return 'cognita:board:'.$classroomId.':'.$sessionToken;
    }

    /**
     * Runs a read-modify-write cycle on the stored strokes.
     *
     * When the cache store supports locks (Redis does), the update is locked
     * so two participants drawing at the same time cannot overwrite each
     * other's strokes. Stores without locks fall back to a plain update.
     *
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $apply
     */
    private function mutate(int $classroomId, string $sessionToken, callable $apply): void
    {
        $store = $this->store();
        $key = $this->key($classroomId, $sessionToken);

        $update = function () use ($store, $key, $apply): void {
            $strokes = $store->get($key, []);
            $strokes = is_array($strokes) ? $strokes : [];

            $store->put($key, $apply($strokes), self::TTL_SECONDS);
        };

        if (method_exists($store, 'lock')) {
            try {
                $store->lock($key.':lock', 5)->block(3, $update);

                return;
            } catch (Throwable) {
                // Fall through to the unlocked update below.
            }
        }

        $update();
    }

    /**
     * Returns the cache repository used for live board data.
     *
     * This is the application cache configured in cache.default (Redis in
     * production and development, an array store in tests), matching the
     * store used by {@see DrawPermissions}.
     */
    private function store(): Repository
    {
        return app(CacheManager::class)->store(DrawPermissions::store());
    }
}
