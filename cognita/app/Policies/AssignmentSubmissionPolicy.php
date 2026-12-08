<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AssignmentSubmission;
use App\Models\User;

/** A submission is readable by its student and by the instructor who set the work. */
class AssignmentSubmissionPolicy
{
    public function view(User $actor, AssignmentSubmission $submission): bool
    {
        if ($actor->isAdmin() || $actor->is($submission->student)) {
            return true;
        }

        return $this->ownsAssignment($actor, $submission);
    }

    public function grade(User $actor, AssignmentSubmission $submission): bool
    {
        return $this->ownsAssignment($actor, $submission);
    }

    private function ownsAssignment(User $actor, AssignmentSubmission $submission): bool
    {
        $assignment = $submission->assignment;

        if ($assignment === null) {
            return false;
        }

        $classroom = $assignment->classroom;

        if ($classroom !== null) {
            return (int) $classroom->instructor_id === (int) $actor->getKey();
        }

        return (int) $assignment->course?->instructor_id === (int) $actor->getKey();
    }
}
