<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\ModerationFlag;
use App\Models\PostMedia;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Classification;
use Laravel\Ai\Prompts\ClassificationPrompt;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use Tests\TestCase;

class AdminModerationTest extends TestCase
{
    use RefreshDatabase;

    private function submitPost(User $author, array $data = []): Question
    {
        $this->actingAs($author)->post('/questions', array_merge([
            'group_id' => null,
            'title' => 'A question for the class',
            'body' => 'Does anyone have a hint?',
        ], $data))->assertRedirect();

        return Question::query()->latest('id')->firstOrFail();
    }

    private function fakeModeration(): void
    {
        config([
            'moderation.enabled' => true,
            'moderation.provider' => 'openai',
            'moderation.model' => 'gpt-test',
            'moderation.threshold' => 50,
            'ai.providers.openai.key' => 'test-key',
        ]);

        Classification::fake(function (ClassificationPrompt $prompt): array {
            $unsafe = $prompt->contains('kill you') || count($prompt->attachments) > 0;

            return [
                'unsafe' => new BooleanAnswer($unsafe ? 0.98 : 0.02),
                'category' => new ChoiceAnswer(
                    $unsafe ? 'violence' : 'none',
                    $unsafe ? ['violence' => 0.98, 'none' => 0.02] : ['violence' => 0.02, 'none' => 0.98],
                    0.98,
                ),
            ];
        });
    }

    public function test_only_an_administrator_can_open_the_queue(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $this->actingAs($admin)
            ->get('/admin/moderation')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Moderation')
                ->where('counts.pending', 0));

        $this->actingAs($student)->get('/admin/moderation')->assertForbidden();
    }

    public function test_the_queue_filters_by_status_kind_and_text(): void
    {
        Storage::fake('local');
        $this->fakeModeration();

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $this->submitPost($author, ['title' => 'A clean question']);
        $this->submitPost($author, ['title' => 'I will kill you', 'body' => 'kill you, you should die.']);
        $this->submitPost($author, [
            'title' => 'Photo post',
            'media' => [UploadedFile::fake()->image('photo.png', 320, 240)],
        ]);

        $this->actingAs($admin)
            ->get('/admin/moderation?status=pending')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('flags.data', 2));

        $this->actingAs($admin)
            ->get('/admin/moderation?status=clean')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('flags.data', 1));

        $this->actingAs($admin)
            ->get('/admin/moderation?kind=question')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('flags.data', 2));

        $this->actingAs($admin)
            ->get('/admin/moderation?q=photo')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('flags.data', 1));
    }

    public function test_a_flagged_answer_is_hidden_and_queued(): void
    {
        $this->fakeModeration();

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $question = $this->submitPost($author);

        $this->actingAs($author)
            ->post(route('questions.answers.store', ['question' => $question]), [
                'body' => 'kill you, you should die.',
            ])
            ->assertRedirect();

        $answer = Answer::query()->latest('id')->firstOrFail();
        $flag = ModerationFlag::query()->where('moderatable_type', Answer::class)->firstOrFail();

        $this->assertSame('answer', $flag->kind());
        $this->assertNotNull($answer->fresh()->hidden_at);

        $this->actingAs($admin)
            ->get('/admin/moderation?kind=answer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('flags.data', 1));
    }

    public function test_dismissing_a_flag_restores_the_post(): void
    {
        $this->fakeModeration();

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $question = $this->submitPost($author, [
            'title' => 'I will kill you',
            'body' => 'kill you, you should die.',
        ]);

        $flag = ModerationFlag::query()->firstOrFail();

        $this->assertNotNull($question->fresh()->hidden_at);

        $this->actingAs($admin)
            ->from('/admin/moderation')
            ->patch("/admin/moderation/{$flag->id}", ['action' => 'dismiss'])
            ->assertRedirect('/admin/moderation');

        $this->assertSame(ModerationFlag::STATUS_DISMISSED, $flag->fresh()->status);
        $this->assertNull($question->fresh()->hidden_at);
        $this->assertSame($admin->id, (int) $flag->fresh()->reviewed_by);
    }

    public function test_confirming_keeps_a_post_hidden_and_restoring_returns_it(): void
    {
        $this->fakeModeration();

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $question = $this->submitPost($author, [
            'title' => 'I will kill you',
            'body' => 'kill you, you should die.',
        ]);

        $flag = ModerationFlag::query()->firstOrFail();

        $this->assertSame(ModerationFlag::DECISION_HIDE, $flag->decision);
        $this->assertNotNull($question->fresh()->hidden_at);

        $this->actingAs($admin)
            ->patch("/admin/moderation/{$flag->id}", ['action' => 'confirm'])
            ->assertRedirect();

        $this->assertNotNull($question->fresh()->hidden_at);
        $this->assertSame(ModerationFlag::STATUS_HIDDEN, $flag->fresh()->status);

        $this->actingAs($admin)
            ->patch("/admin/moderation/{$flag->id}", ['action' => 'restore'])
            ->assertRedirect();

        $this->assertNull($question->fresh()->hidden_at);
        $this->assertSame(ModerationFlag::STATUS_RESTORED, $flag->fresh()->status);
    }

    public function test_deleting_a_flagged_post_removes_it_and_its_files(): void
    {
        Storage::fake('local');
        $this->fakeModeration();

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $question = $this->submitPost($author, [
            'title' => 'I will kill you',
            'body' => 'kill you, you should die.',
            'media' => [UploadedFile::fake()->image('notes.png', 300, 200)],
        ]);

        $media = PostMedia::query()->firstOrFail();
        $path = $media->path;

        Storage::disk('local')->assertExists($path);

        $flag = ModerationFlag::query()->where('moderatable_type', Question::class)->firstOrFail();

        $this->actingAs($admin)
            ->from('/admin/moderation')
            ->delete("/admin/moderation/{$flag->id}")
            ->assertRedirect('/admin/moderation');

        $this->assertModelMissing($question);
        $this->assertDatabaseMissing('post_media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(ModerationFlag::STATUS_DELETED, $flag->fresh()->status);
    }
}
