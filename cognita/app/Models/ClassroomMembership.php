<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ClassroomMembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one student's membership in one classroom. Membership is used for call, board and assignment access. */
class ClassroomMembership extends Model
{
    /** @use HasFactory<ClassroomMembershipFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'student_id',
        'school_id',
        'joined_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    /** Returns the classroom relation for this classroom membership. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the student relation for this classroom membership. @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
