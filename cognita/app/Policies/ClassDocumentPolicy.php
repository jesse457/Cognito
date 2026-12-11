<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClassDocument;
use App\Models\User;

/**
 * Defines authorization for documents uploaded to a classroom.
 *
 * Class members can view documents subject to the classroom access rules. The classroom instructor can manage documents.
 */
class ClassDocumentPolicy
{
    /** Determines whether the user may view the document. */
    public function view(User $actor, ClassDocument $document): bool
    {
        return $document->classroom !== null
            && app(ClassroomPolicy::class)->viewMaterials($actor, $document->classroom);
    }

    /** Determines whether the user may update the document. */
    public function update(User $actor, ClassDocument $document): bool
    {
        return $document->classroom !== null
            && app(ClassroomPolicy::class)->manageMaterials($actor, $document->classroom);
    }

    /** Determines whether the user may delete the document. */
    public function delete(User $actor, ClassDocument $document): bool
    {
        return $this->update($actor, $document);
    }
}
