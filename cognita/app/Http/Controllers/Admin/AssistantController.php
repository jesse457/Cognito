<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsWithAssistantStream;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\AskAssistantRequest;
use App\Models\User;
use App\Services\AdminAssistant;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The administrator's system informant: answers questions about the
 * platform from a fresh snapshot of aggregates (see {@see AdminAssistant}).
 * Read-only — record-level work stays on the console screens it points to.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    public function index(AdminAssistant $assistant): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        return Inertia::render('Admin/Assistant', [
            'chat_url' => '/admin/assistant/chat',
            'snapshot' => $assistant->snapshot(),
        ]);
    }

    public function store(AskAssistantRequest $request, AdminAssistant $assistant): JsonResponse|StreamedResponse
    {
        $this->authorize('viewAdminConsole', User::class);

        /** @var array{question: string} $data */
        $data = $request->validated();
        $history = $request->history();

        return $this->assistantResponse(
            $assistant->stream($data['question'], $history),
            fn (): array => $assistant->answer($data['question'], $history),
            (string) $request->header('Accept'),
        );
    }
}
