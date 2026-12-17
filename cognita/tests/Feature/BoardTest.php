<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use App\Services\BoardSessions;
use App\Services\LiveBoardStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BoardTest extends TestCase
{
    use RefreshDatabase;

    private function member(User $student, Classroom $classroom): void
    {
        $this->membershipFor($student, $classroom);
    }

    public function test_the_instructor_switches_the_surface_and_the_page(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('deck.pdf', '%PDF-1.4 deck'),
        ])->assertOk();

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'pdf', 'pages' => 8, 'page' => 3])
            ->assertOk()
            ->assertJsonPath('data.surface', 'pdf')
            ->assertJsonPath('data.page', 3)
            ->assertJsonPath('data.pages', 8);

        $board = $classroom->board->fresh();

        $this->assertSame('pdf', $board->surface->value);
        $this->assertSame(3, $board->page);
    }

    public function test_the_pdf_page_survives_a_trip_through_the_canvas(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('deck.pdf', '%PDF-1.4 deck'),
        ])->assertOk();

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'pdf', 'pages' => 8, 'page' => 5])
            ->assertOk()
            ->assertJsonPath('data.page', 5);

        // Switching to canvas does not change the PDF page.
        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'canvas', 'page' => 1])
            ->assertOk()
            ->assertJsonPath('data.surface', 'canvas')
            ->assertJsonPath('data.page', 1)
            ->assertJsonPath('data.pages', 1)
            ->assertJsonPath('data.pdfPage', 5);

        $this->assertSame(5, $classroom->board->fresh()->page);

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'pdf'])
            ->assertOk()
            ->assertJsonPath('data.surface', 'pdf')
            ->assertJsonPath('data.page', 5)
            ->assertJsonPath('data.pages', 8);
    }

    public function test_the_canvas_is_the_other_surface_and_holds_one_page(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'canvas', 'page' => 4])
            ->assertOk()
            ->assertJsonPath('data.surface', 'canvas')
            ->assertJsonPath('data.pages', 1)
            ->assertJsonPath('data.page', 1);

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'notebook'])
            ->assertStatus(422);
    }

    public function test_students_cannot_change_the_board(): void
    {
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->member($student, $classroom);

        $this->actingAs($student)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'canvas'])
            ->assertForbidden();
    }

    public function test_the_board_settings_endpoint_refuses_bulk_drawings(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", [
                'strokes' => [
                    ['id' => 1, 'tool' => 'pen', 'color' => '#0b57d0', 'width' => 0.004, 'surface' => 'canvas', 'page' => 1, 'points' => [[0.1, 0.1], [0.2, 0.25]]],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Drawings cannot be saved here. This request only changes the board surface and page.');

        $this->assertDatabaseCount('call_sessions', 0);
        $this->assertDatabaseMissing('call_sessions', ['classroom_id' => $classroom->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function strokePayload(int $id = 11, string $tool = 'pen'): array
    {
        return [
            'action' => 'add',
            'stroke' => [
                'id' => $id,
                'tool' => $tool,
                'color' => '#0b57d0',
                'width' => 0.004,
                'surface' => 'canvas',
                'page' => 1,
                'points' => [[0.1, 0.1], [0.2, 0.25]],
            ],
        ];
    }

    public function test_drawings_are_stored_for_the_live_session_and_deleted_when_the_class_ends(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->member($student, $classroom);

        $session = app(BoardSessions::class)->open($classroom, $instructor);
        $url = "/classes/{$classroom->id}/call/board/strokes";

        // A student without drawing permission receives a forbidden response.
        $this->actingAs($student)->postJson($url, $this->strokePayload())->assertForbidden();

        // The instructor can save a stroke. The stroke is included in the board
        // state for joining users.
        $this->actingAs($instructor)->postJson($url, $this->strokePayload())->assertOk();

        // Laser strokes are not stored.
        $this->actingAs($instructor)->postJson($url, $this->strokePayload(12, 'laser'))->assertOk();

        // The touch heartbeat without a known session returns the full
        // board state, including stored strokes.
        $state = $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/session/touch")
            ->assertOk()
            ->json('data.board');

        $this->assertCount(1, $state['strokes']);
        $this->assertSame(11, $state['strokes'][0]['id']);

        $this->actingAs($instructor)->postJson($url, ['action' => 'remove', 'id' => 11])->assertOk();

        $state = $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/session/touch")
            ->assertOk()
            ->json('data.board');
        $this->assertSame([], $state['strokes']);

        // Ending the class deletes stored strokes.
        $this->actingAs($instructor)->postJson($url, $this->strokePayload(21))->assertOk();
        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/call/session/end")->assertOk();

        $this->assertSame(
            [],
            app(LiveBoardStore::class)->strokesFor((int) $classroom->id, $session->token),
        );
        $this->assertSame('completed', $session->fresh()->status->value);
    }

    public function test_new_shapes_can_be_stored_with_a_fill_color(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $session = app(BoardSessions::class)->open($classroom, $instructor);
        $url = "/classes/{$classroom->id}/call/board/strokes";

        foreach (['triangle' => 31, 'diamond' => 32, 'pentagon' => 33, 'hexagon' => 34, 'star' => 35] as $tool => $id) {
            $payload = $this->strokePayload($id, $tool);
            $payload['stroke']['fill'] = '#1a7f3c';

            $this->actingAs($instructor)->postJson($url, $payload)->assertOk();
        }

        $strokes = app(LiveBoardStore::class)->strokesFor((int) $classroom->id, $session->token);

        $this->assertCount(5, $strokes);
        $this->assertSame('triangle', $strokes[0]['tool']);
        $this->assertSame('#1a7f3c', $strokes[0]['fill']);
        $this->assertSame('star', $strokes[4]['tool']);
    }

    public function test_the_paint_bucket_fills_an_empty_closed_shape(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $session = app(BoardSessions::class)->open($classroom, $instructor);
        $url = "/classes/{$classroom->id}/call/board/strokes";

        $this->actingAs($instructor)->postJson($url, $this->strokePayload(51, 'rect'))->assertOk();

        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'id' => 51, 'fill' => '#0b57d0'])
            ->assertOk();

        $strokes = app(LiveBoardStore::class)->strokesFor((int) $classroom->id, $session->token);

        $this->assertCount(1, $strokes);
        $this->assertSame('#0b57d0', $strokes[0]['fill']);
    }

    public function test_the_paint_bucket_ignores_filled_and_open_shapes(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $session = app(BoardSessions::class)->open($classroom, $instructor);
        $url = "/classes/{$classroom->id}/call/board/strokes";

        $filled = $this->strokePayload(61, 'rect');
        $filled['stroke']['fill'] = '#1a7f3c';

        $this->actingAs($instructor)->postJson($url, $filled)->assertOk();
        $this->actingAs($instructor)->postJson($url, $this->strokePayload(62))->assertOk();
        $this->actingAs($instructor)->postJson($url, $this->strokePayload(63, 'line'))->assertOk();

        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'id' => 61, 'fill' => '#b3261e'])
            ->assertOk();
        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'id' => 62, 'fill' => '#b3261e'])
            ->assertOk();
        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'id' => 63, 'fill' => '#b3261e'])
            ->assertOk();

        $strokes = app(LiveBoardStore::class)->strokesFor((int) $classroom->id, $session->token);

        $this->assertSame('#1a7f3c', $strokes[0]['fill']);
        $this->assertArrayNotHasKey('fill', $strokes[1]);
        $this->assertArrayNotHasKey('fill', $strokes[2]);
    }

    public function test_the_paint_bucket_requires_drawing_permission(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->member($student, $classroom);

        app(BoardSessions::class)->open($classroom, $instructor);

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/board/strokes", [
                'action' => 'fill',
                'id' => 71,
                'fill' => '#0b57d0',
            ])
            ->assertForbidden();
    }

    public function test_the_fill_action_validates_its_payload(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        app(BoardSessions::class)->open($classroom, $instructor);
        $url = "/classes/{$classroom->id}/call/board/strokes";

        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'fill' => '#0b57d0'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');

        $this->actingAs($instructor)
            ->postJson($url, ['action' => 'fill', 'id' => 81])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fill');
    }

    public function test_a_heartbeat_with_a_known_session_returns_light_board_settings(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $session = app(BoardSessions::class)->open($classroom, $instructor);

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/board/strokes", $this->strokePayload(41))
            ->assertOk();

        $board = $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/session/touch", ['session' => $session->token])
            ->assertOk()
            ->json('data.board');

        // The client already holds documents and strokes for this session,
        // so the heartbeat does not send them again.
        $this->assertSame([], $board['strokes']);
        $this->assertSame([], $board['documents']);
        $this->assertSame('canvas', $board['surface']);
        $this->assertSame($session->token, $board['session']);
    }

    public function test_the_board_state_has_no_drawings_without_a_live_session(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $state = $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'canvas'])
            ->assertOk()
            ->json('data');

        $this->assertSame([], $state['strokes']);
        $this->assertNull($state['session']);
    }

    public function test_only_the_instructor_can_upload_a_pdf(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->member($student, $classroom);

        $file = UploadedFile::fake()->create('lecture.pdf', 120, 'application/pdf');

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/board/document", ['document' => $file])
            ->assertForbidden();

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/board/document", ['document' => $file])
            ->assertOk()
            ->assertJsonPath('data.surface', 'pdf');

        $board = $classroom->board->fresh();

        $this->assertSame('pdf', $board->surface->value);
        $this->assertSame('lecture.pdf', $board->document->name);
        Storage::disk('local')->assertExists($board->document->path);
    }

    public function test_uploaded_pdfs_stay_in_the_class_library_and_can_be_selected_again(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->member($student, $classroom);

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('first.pdf', '%PDF-1.4 first deck'),
        ])->assertOk()->assertJsonPath('data.document.name', 'first.pdf');

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('second.pdf', '%PDF-1.4 second deck'),
        ])->assertOk()->assertJsonPath('data.document.name', 'second.pdf');

        $this->assertDatabaseCount('class_documents', 2);

        $first = $classroom->documents()->where('name', 'first.pdf')->firstOrFail();
        $second = $classroom->documents()->where('name', 'second.pdf')->firstOrFail();

        Storage::disk('local')->assertExists($first->path);
        Storage::disk('local')->assertExists($second->path);

        // The board uses the second PDF. The first PDF remains in the class library.
        $this->assertSame($second->id, $classroom->board->fresh()->document_id);

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/board/documents/{$first->id}/present")
            ->assertOk()
            ->assertJsonPath('data.surface', 'pdf')
            ->assertJsonPath('data.document.name', 'first.pdf');

        $this->assertSame($first->id, $classroom->board->fresh()->document_id);

        // Students cannot change the board document.
        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/board/documents/{$second->id}/present")
            ->assertForbidden();
    }

    public function test_a_stored_pdf_streams_with_range_and_cache_validators(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->member($student, $classroom);

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('deck.pdf', '%PDF-1.4 stream me'),
        ])->assertOk();

        $document = $classroom->documents()->firstOrFail();
        $url = "/classes/{$classroom->id}/board/documents/{$document->id}";

        $response = $this->actingAs($student)->get($url);

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=2592000', (string) $response->headers->get('Cache-Control'));

        $etag = (string) $response->headers->get('ETag');

        $this->assertNotSame('', $etag);

        $this->actingAs($student)
            ->withHeader('If-None-Match', $etag)
            ->get($url)
            ->assertStatus(304);

        $this->flushHeaders();

        $this->actingAs($student)
            ->withHeader('Range', 'bytes=0-3')
            ->get($url)
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_document_from_another_class_cannot_be_selected_or_streamed(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $otherClassroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)->postJson("/classes/{$otherClassroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('other.pdf', '%PDF-1.4 other deck'),
        ])->assertOk();

        $document = $otherClassroom->documents()->firstOrFail();

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/board/documents/{$document->id}/present")
            ->assertNotFound();

        $this->actingAs($instructor)
            ->get("/classes/{$classroom->id}/board/documents/{$document->id}")
            ->assertNotFound();
    }

    public function test_the_document_streams_to_members_only(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->member($student, $classroom);
        $outsider = User::factory()->student()->create();

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->create('deck.pdf', 40, 'application/pdf'),
        ]);

        $this->actingAs($student)
            ->get("/classes/{$classroom->id}/board/document")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($outsider)
            ->get("/classes/{$classroom->id}/board/document")
            ->assertForbidden();
    }
}
