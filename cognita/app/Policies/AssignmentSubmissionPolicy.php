<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AssignmentSubmission;
use App\Models\User;

/** A submission is readable by its student and the class instructor. */
class AssignmentSubmissionPolicy
{
    public function view(User $actor, AssignmentSubmission $submission): bool
    {
        if ($actor->isAdmin() || $actor->is($submission->student)) {
            return true;
        }

        $classroom = $submission->assignment?->classroom;

        return $classroom !== null && (int) $classroom->instructor_id === (int) $actor->getKey();
    }

    public function grade(User $actor, AssignmentSubmission $submission): bool
    {
        $classroom = $submission->assignment?->classroom;

        return $classroom !== null && (int) $classroom->instructor_id === (int) $actor->getKey();
    }
}
