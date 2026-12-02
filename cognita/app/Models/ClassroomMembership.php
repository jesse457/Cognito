<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ClassroomMembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's membership of one class, for calls, boards and assignments. */
class ClassroomMembership extends Model
{
    /** @use HasFactory<ClassroomMembershipFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'student_id',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
