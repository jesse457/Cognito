<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ClassDocument;
use App\Models\User;
use App\Services\ClassroomAccess;
use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lists PDF files stored in the classrooms a student has joined.
 */
class MaterialController extends Controller
{
    public function __construct(
        private readonly ClassroomAccess $access,
    ) {}

    /**
     * Lists PDF files stored in the classrooms the student has joined, with an
     * optional search by file name.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `q` search value.
     * @return Response Inertia response rendering `Student/Materials` with payload keys `filters`, `stats`, and `documents`. `stats` contains documents, classes, pages, and size; `documents` is a paginator.
     */
    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('viewAny', Classroom::class);

        $classrooms = $this->access->forStudent($student);
        $ids = $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $term = trim((string) $request->query('q', ''));

        $query = ClassDocument::query()
            ->whereIn('classroom_id', $ids)
            ->when($term !== '', fn ($query) => $query->whereLike('name', '%'.$term.'%', caseSensitive: false));

        $totals = (clone $query)
            ->selectRaw('count(*) as documents, count(distinct classroom_id) as classes, coalesce(sum(pages), 0) as pages, coalesce(sum(size), 0) as size')
            ->toBase()
            ->first();

        $documents = $query
            ->with(['classroom:id,name,course_id', 'classroom.course:id,title'])
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (ClassDocument $document): array => [
                'id' => (int) $document->getKey(),
                'name' => $document->name,
                'pages' => max(1, (int) $document->pages),
                'size' => Number::fileSize((int) $document->size),
                'classroom' => (string) $document->classroom?->name,
                'classroom_id' => (int) $document->classroom_id,
                'course' => $document->classroom?->course?->title,
                'added' => HumanTime::ago($document->created_at),
            ]);

        return Inertia::render('Student/Materials', [
            'filters' => ['q' => $term],
            'stats' => [
                'documents' => (int) ($totals?->documents ?? 0),
                'classes' => (int) ($totals?->classes ?? 0),
                'pages' => (int) ($totals?->pages ?? 0),
                'size' => Number::fileSize((int) ($totals?->size ?? 0)),
            ],
            'documents' => $documents,
        ]);
    }
}
