<?php

declare(strict_types=1);

namespace Tests\Feature;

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
use RuntimeException;
use Tests\TestCase;

class CommunityModerationTest extends TestCase
{
    use RefreshDatabase;

    private function ask(User $author, array $extra = []): Question
    {
        $this->actingAs($author)->post('/questions', array_merge([
            'group_id' => null,
            'title' => 'How does momentum work?',
            'body' => 'I understand the formula but not the example in the book.',
        ], $extra))->assertRedirect();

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

    public function test_a_benign_post_is_recorded_as_clean_and_stays_visible(): void
    {
        $this->fakeModeration();

        $author = User::factory()->student()->create();
        $reader = User::factory()->student()->create();

        $question = $this->ask($author);

        $flag = ModerationFlag::query()->where('moderatable_type', Question::class)->firstOrFail();

        $this->assertSame(ModerationFlag::DECISION_ALLOW, $flag->decision);
        $this->assertSame(ModerationFlag::STATUS_CLEAN, $flag->status);
        $this->assertSame('ai', $flag->engine);
        $this->assertSame(2, $flag->risk);
        $this->assertNull($question->fresh()->hidden_at);

        $this->actingAs($reader)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Community/Feed')
                ->where('posts.total', 1));

        $this->actingAs($reader)->get(route('questions.show', $question))->assertOk();
    }

    public function test_a_threatening_post_is_hidden_immediately_and_queued(): void
    {
        $this->fakeModeration();

        $author = User::factory()->student()->create();
        $reader = User::factory()->student()->create();

        $question = $this->ask($author, [
            'title' => 'I will kill you',
            'body' => 'kill you, you should die after class.',
        ]);

        $flag = ModerationFlag::query()->where('moderatable_type', Question::class)->firstOrFail();

        $this->assertSame(ModerationFlag::DECISION_HIDE, $flag->decision);
        $this->assertSame(ModerationFlag::STATUS_PENDING, $flag->status);
        $this->assertGreaterThanOrEqual(50, $flag->risk);
        $this->assertContains('violence', $flag->labels);
        $this->assertNotNull($question->fresh()->hidden_at);

        $this->actingAs($reader)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('posts.total', 0));

        $this->actingAs($reader)->get(route('questions.show', $question))->assertForbidden();
    }

    public function test_a_flagged_post_hides_its_photos_too(): void
    {
        Storage::fake('local');
        $this->fakeModeration();

        $author = User::factory()->student()->create();
        $reader = User::factory()->student()->create();

        $this->ask($author, ['media' => [UploadedFile::fake()->image('diagram.png', 400, 300)]]);

        $question = Question::query()->latest('id')->firstOrFail();
        $media = PostMedia::query()->firstOrFail();

        $this->assertNotNull($question->hidden_at);
        $this->assertNotNull($media->fresh()->hidden_at);

        $this->actingAs($reader)
            ->get(route('questions.media.show', $media))
            ->assertNotFound();
    }

    public function test_a_provider_failure_never_blocks_a_post(): void
    {
        config([
            'moderation.enabled' => true,
            'moderation.provider' => 'openai',
            'moderation.model' => 'gpt-test',
            'moderation.threshold' => 50,
            'ai.providers.openai.key' => 'test-key',
        ]);

        Classification::fake(function (): never {
            throw new RuntimeException('The provider is offline.');
        });

        $author = User::factory()->student()->create();
        $reader = User::factory()->student()->create();

        $question = $this->ask($author, ['title' => 'I will kill you']);

        $this->assertNull($question->fresh()->hidden_at);
        $this->assertDatabaseCount('moderation_flags', 0);

        $this->actingAs($reader)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('posts.total', 1));
    }
}
