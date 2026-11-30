<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ModerationFlagResource;
use App\Models\ModerationFlag;
use App\Models\PostMedia;
use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The administrator's community review queue.
 *
 * High-risk posts are hidden the moment the AI scans them; this is where a
 * person makes the final call — clear them, keep them hidden, put them back,
 * or remove the content altogether.
 */
class ModerationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ModerationFlag::class);

        $status = (string) $request->query('status', 'pending');

        if (! in_array($status, ['pending', 'reviewed', 'clean', 'all'], true)) {
            $status = 'pending';
        }

        $kind = (string) $request->query('kind', 'all');

        if (! in_array($kind, ['all', 'question', 'answer'], true)) {
            $kind = 'all';
        }

        $term = trim((string) $request->query('q', ''));

        $query = ModerationFlag::query()
            ->with('reviewer:id,name')
            ->latest();

        match ($status) {
            'pending' => $query->pending(),
            'reviewed' => $query->whereIn('status', [
                ModerationFlag::STATUS_DISMISSED,
                ModerationFlag::STATUS_HIDDEN,
                ModerationFlag::STATUS_RESTORED,
                ModerationFlag::STATUS_DELETED,
            ]),
            'clean' => $query->where('status', ModerationFlag::STATUS_CLEAN),
            default => null,
        };

        if ($kind !== 'all') {
            $query->whereRaw("snapshot->>'kind' = ?", [$kind]);
        }

        if ($term !== '') {
            $like = '%'.mb_strtolower($term).'%';

            $query->where(static function ($inner) use ($like): void {
                $inner->whereRaw("LOWER(snapshot->>'title') LIKE ?", [$like])
                    ->orWhereRaw("LOWER(snapshot->>'excerpt') LIKE ?", [$like])
                    ->orWhereRaw("LOWER(snapshot->>'author') LIKE ?", [$like]);
            });
        }

        $flags = $query
            ->paginate(12)
            ->withQueryString()
            ->through(fn (ModerationFlag $flag): array => ModerationFlagResource::make($flag)->resolve());

        return Inertia::render('Admin/Moderation', [
            'filters' => [
                'status' => $status,
                'kind' => $kind,
                'q' => $term,
            ],
            'counts' => [
                'pending' => (int) ModerationFlag::query()->pending()->count(),
                'hidden' => (int) ModerationFlag::query()->where('status', ModerationFlag::STATUS_HIDDEN)->count(),
                'reviewed_today' => (int) ModerationFlag::query()
                    ->whereNotNull('reviewed_at')
                    ->where('reviewed_at', '>=', now()->startOfDay())
                    ->count(),
                'total' => (int) ModerationFlag::query()->count(),
            ],
            'flags' => $flags,
        ]);
    }

    public function update(Request $request, ModerationFlag $flag): RedirectResponse
    {
        $this->authorize('review', $flag);

        /** @var array{action: string, note?: string} $data */
        $data = $request->validate([
            'action' => ['required', Rule::in(['dismiss', 'confirm', 'restore'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $target = $flag->moderatable;
        $note = isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null;

        $status = match ($data['action']) {
            'dismiss' => ModerationFlag::STATUS_DISMISSED,
            'confirm' => ModerationFlag::STATUS_HIDDEN,
            'restore' => ModerationFlag::STATUS_RESTORED,
        };

        $this->visibility($target, $status === ModerationFlag::STATUS_HIDDEN);

        $flag->forceFill([
            'status' => $status,
            'reviewed_by' => $request->user()?->getKey(),
            'reviewed_at' => now(),
            'review_note' => $note,
        ])->save();

        return back()->with('success', match ($data['action']) {
            'dismiss' => 'Flag dismissed and the content is visible again.',
            'confirm' => 'Flag confirmed. The content stays hidden.',
            'restore' => 'Content restored to the community.',
        });
    }

    public function destroy(ModerationFlag $flag): RedirectResponse
    {
        $this->authorize('destroy', $flag);

        $target = $flag->moderatable;

        if ($target instanceof PostMedia) {
            $this->deleteFile($target);
            $target->delete();
        } elseif ($target !== null && method_exists($target, 'media')) {
            foreach ($target->media as $media) {
                if ($media instanceof PostMedia) {
                    $this->deleteFile($media);
                    $media->delete();
                }
            }

            $target->delete();
        }

        $flag->forceFill([
            'status' => ModerationFlag::STATUS_DELETED,
            'reviewed_by' => request()->user()?->getKey(),
            'reviewed_at' => now(),
        ])->save();

        return back()->with('success', 'The reported content has been deleted.');
    }

    /** Hide or restore the post and, with it, the photos attached to it. */
    private function visibility(?Model $target, bool $hide): void
    {
        if ($target === null) {
            return;
        }

        if (array_key_exists('hidden_at', $target->getAttributes())) {
            $target->forceFill(['hidden_at' => $hide ? now() : null])->save();
        }

        if (method_exists($target, 'media')) {
            $target->media()->update(['hidden_at' => $hide ? now() : null]);
        }
    }

    private function deleteFile(PostMedia $media): void
    {
        try {
            $disk = MediaDisk::of($media->disk);

            if ($disk->exists($media->path)) {
                $disk->delete($media->path);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
