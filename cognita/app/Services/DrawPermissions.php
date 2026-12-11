<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Manages which students may draw on the board during a live class.
 *
 * Drawing permission applies to one classroom session. The instructor allows one student to draw at a time. The allowed student ids are kept in the shared cache, keyed by classroom, and are deleted when the session ends. No drawing permission is written to the database. Permissions can be changed only from inside the live room.
 */
class DrawPermissions
{
    /** Backstop lifetime for a stored drawing permission, in seconds. Permissions are normally deleted when the session ends. */
    private const TTL_SECONDS = 43_200;

    /**
     * Returns the ids of the students who may draw in this classroom at this time. Reads the ids from the cache.
     *
     * @return list<int>
     */
    public function allowed(int $classroomId): array
    {
        $ids = Cache::store(self::store())->get($this->key($classroomId), []);

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $ids)));
    }

    /** Returns whether the given student may draw in this classroom at this time. */
    public function permits(int $classroomId, int $studentId): bool
    {
        return in_array($studentId, $this->allowed($classroomId), true);
    }

    /**
     * Allows or refuses drawing for one student. Writes the allowed student ids to the cache.
     *
     * @return bool the state after the change
     */
    public function set(int $classroomId, int $studentId, bool $allowed): bool
    {
        $ids = $this->allowed($classroomId);

        if ($allowed) {
            if (! in_array($studentId, $ids, true)) {
                $ids[] = $studentId;
            }
        } else {
            $ids = array_values(array_filter($ids, static fn (int $id): bool => $id !== $studentId));
        }

        Cache::store(self::store())->put($this->key($classroomId), $ids, self::TTL_SECONDS);

        return $allowed;
    }

    /** Clears drawing permissions for the classroom. Called when a session ends. Deletes the cache entry for the classroom. */
    public function clear(int $classroomId): void
    {
        Cache::store(self::store())->forget($this->key($classroomId));
    }

    /** Returns the cache key for drawing permissions in a classroom. */
    private function key(int $classroomId): string
    {
        return 'cognita:draw:'.$classroomId;
    }

    /**
     * Returns the name of the cache store used for live classroom state. This is the application cache configured in cache.default. It uses Redis in production and development and an array store in tests. Permissions stored here are shared by all processes serving the room.
     */
    public static function store(): string
    {
        return (string) config('cache.default', 'array');
    }
}
