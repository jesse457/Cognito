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
 * Shows the administrator assistant page and answers administrator
 * questions about platform totals. The assistant only reports information.
 * It does not change records.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    /**
     * Shows the administrator assistant page.
     *
     * No database records are written.
     *
     * @param  AdminAssistant  $assistant  Assistant service used to build the platform snapshot.
     * @return Response Inertia response rendering `Admin/Assistant` with payload keys `chat_url` and `snapshot`.
     */
    public function index(AdminAssistant $assistant): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        return Inertia::render('Admin/Assistant', [
            'snapshot' => $assistant->snapshot(),
        ]);
    }

    /**
     * Answers one administrator question about platform totals.
     *
     * No database records are written by this method. The response is streamed
     * when the client accepts text/event-stream. Otherwise the buffered answer
     * is returned as JSON with a `data` key containing `answer`, `source`,
     * `context`, and `notice`.
     *
     * @param  AskAssistantRequest  $request  Validated question and conversation history.
     * @param  AdminAssistant  $assistant  Assistant service that answers the question.
     */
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
