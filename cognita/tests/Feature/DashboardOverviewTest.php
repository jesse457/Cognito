<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Classification;
use Laravel\Ai\Prompts\ClassificationPrompt;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_student_dashboard_carries_a_whole_account_summary(): void
    {
        $student = User::factory()->student()->create();

        Question::factory()->general()->create(['user_id' => $student->getKey()]);
        Answer::factory()->create(['user_id' => $student->getKey()]);

        $this->actingAs($student)
            ->get('/my-classes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Home')
                ->where('overview.name', $student->name)
                ->where('overview.email', $student->email)
                ->where('overview.posts', 1)
                ->where('overview.answers', 1)
                ->where('overview.role_label', 'Student'));
    }

    public function test_the_admin_dashboard_carries_platform_and_moderation_totals(): void
    {
        config([
            'moderation.enabled' => true,
            'moderation.provider' => 'openai',
            'moderation.model' => 'gpt-test',
            'ai.providers.openai.key' => 'test-key',
        ]);

        Classification::fake(fn (ClassificationPrompt $prompt): array => [
            'unsafe' => new BooleanAnswer($prompt->contains('kill you') ? 0.98 : 0.02),
            'category' => new ChoiceAnswer(
                $prompt->contains('kill you') ? 'violence' : 'none',
                $prompt->contains('kill you')
                    ? ['violence' => 0.98, 'none' => 0.02]
                    : ['violence' => 0.02, 'none' => 0.98],
                0.98,
            ),
        ]);

        $admin = User::factory()->admin()->create();
        $author = User::factory()->student()->create();

        $this->actingAs($author)->post('/questions', [
            'group_id' => null,
            'title' => 'I will kill you',
            'body' => 'kill you, you should die.',
        ])->assertRedirect();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Dashboard')
                ->where('counts.posts', 1)
                ->where('moderation.pending', 1)
                ->has('recentFlags', 1));
    }
}
