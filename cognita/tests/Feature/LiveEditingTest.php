<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiveEditingTest extends TestCase
{
    use RefreshDatabase;

    private function membership(User $student, Classroom $classroom): void
    {
        $this->membershipFor($student, $classroom);
    }

    public function test_students_can_follow_the_teachers_page(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);

        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/board/document", [
            'document' => UploadedFile::fake()->createWithContent('deck.pdf', '%PDF-1.4 deck'),
        ])->assertOk();

        $classroom->documents()->firstOrFail()->update(['pages' => 8]);
        $classroom->board->fresh()->update(['page' => 4]);

        $this->actingAs($student)
            ->get("/classes/{$classroom->id}/call")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('board.page', 4)
                ->where('board.pages', 8)
                ->where('board.surface', 'pdf')
            );
    }
}
