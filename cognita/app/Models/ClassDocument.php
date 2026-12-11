<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Stores a PDF document uploaded to a classroom.
 *
 * Uploaded files are kept so an instructor can show the same document again later without uploading it again. The file is stored on the media disk. This model stores the file metadata, the disk name and a stable URL.
 */
class ClassDocument extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'uploaded_by',
        'name',
        'path',
        'disk',
        'pages',
        'size',
        'checksum',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pages' => 'integer',
            'size' => 'integer',
        ];
    }

    /** Returns the classroom relation for this class document. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the uploader relation for this class document. @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Returns the sessions relation for this class document. @return BelongsToMany<CallSession, $this> */
    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(CallSession::class, 'session_materials')
            ->withTimestamps();
    }

    /**
     * Returns the document data shown to a student for an announced session.
     *
     * @return array{id: int, name: string, pages: int, size: int, classroom_id: int} The classroom id lets the client build the document path.
     */
    public function materialReference(): array
    {
        return [
            'id' => (int) $this->getKey(),
            'name' => (string) $this->name,
            'pages' => max(1, (int) $this->pages),
            'size' => max(0, (int) $this->size),
            'classroom_id' => (int) $this->classroom_id,
        ];
    }

    /**
     * Returns the document data used by the board.
     *
     * @return array{id: int, name: string, classroom_id: int, pages: int, size: int}
     */
    public function boardReference(): array
    {
        return [
            'id' => (int) $this->getKey(),
            'name' => (string) $this->name,
            'classroom_id' => (int) $this->classroom_id,
            'pages' => max(1, (int) $this->pages),
            'size' => max(0, (int) $this->size),
        ];
    }

    /**
     * Returns the document data used by the board, with a flag that shows whether this document is active.
     *
     * @return array{id: int, name: string, classroom_id: int, pages: int, size: int, active: bool}
     */
    public function boardSummary(int $activeId): array
    {
        return [
            ...$this->boardReference(),
            'active' => (int) $this->getKey() === $activeId,
        ];
    }
}
