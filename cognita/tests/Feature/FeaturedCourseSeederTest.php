<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\FeaturedCourseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeaturedCourseSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function featuredTitles(): array
    {
        return [
            FeaturedCourseSeeder::CS50X_TITLE,
            FeaturedCourseSeeder::MACHINE_LEARNING_TITLE,
            FeaturedCourseSeeder::DATA_ANALYTICS_TITLE,
        ];
    }

    public function test_the_three_featured_courses_are_published_with_one_free_and_two_paid(): void
    {
        $this->seed([UserSeeder::class, FeaturedCourseSeeder::class]);

        $courses = Course::query()
            ->whereIn('title', $this->featuredTitles())
            ->get();

        $this->assertCount(3, $courses);
        $this->assertSame(1, $courses->where('is_paid', false)->count());
        $this->assertSame(2, $courses->where('is_paid', true)->count());

        foreach ($courses as $course) {
            $this->assertTrue($course->isPublished());
            $this->assertGreaterThan(120, strlen((string) $course->description));
        }

        $this->assertSame(0, (int) Course::query()
            ->where('title', FeaturedCourseSeeder::CS50X_TITLE)
            ->value('price_cents'));

        foreach ([FeaturedCourseSeeder::MACHINE_LEARNING_TITLE, FeaturedCourseSeeder::DATA_ANALYTICS_TITLE] as $title) {
            $this->assertGreaterThan(0, (int) Course::query()->where('title', $title)->value('price_cents'));
        }
    }

    public function test_each_featured_course_carries_a_full_curriculum(): void
    {
        $this->seed([UserSeeder::class, FeaturedCourseSeeder::class]);

        $courses = Course::query()
            ->whereIn('title', $this->featuredTitles())
            ->with('sections.lessons')
            ->get();

        foreach ($courses as $course) {
            $this->assertGreaterThanOrEqual(9, $course->sections->count(), $course->title.' needs a full module list.');
            $this->assertGreaterThanOrEqual(32, $course->lessons->count(), $course->title.' needs a full lesson list.');

            foreach ($course->sections as $section) {
                $this->assertGreaterThanOrEqual(4, $section->lessons->count(), $section->title.' is too thin.');
            }
        }
    }

    public function test_featured_lessons_carry_substantial_written_material(): void
    {
        $this->seed([UserSeeder::class, FeaturedCourseSeeder::class]);

        $lessons = Lesson::query()
            ->whereHas('section.course', fn ($query) => $query->whereIn('title', $this->featuredTitles()))
            ->get();

        $this->assertGreaterThanOrEqual(110, $lessons->count());

        foreach ($lessons as $lesson) {
            $content = (string) $lesson->content;

            $this->assertGreaterThan(800, strlen($content), $lesson->title.' is a stub, not a lesson.');
            $this->assertGreaterThanOrEqual(5, substr_count($content, "\n\n") + 1, $lesson->title.' needs several paragraphs.');
            $this->assertGreaterThan(0, $lesson->duration_minutes);
        }
    }

    public function test_seeding_the_featured_courses_twice_changes_nothing(): void
    {
        $this->seed([UserSeeder::class, FeaturedCourseSeeder::class]);

        $courses = Course::query()->count();
        $sections = Section::query()->count();
        $lessons = Lesson::query()->count();

        $this->seed(FeaturedCourseSeeder::class);

        $this->assertSame($courses, Course::query()->count());
        $this->assertSame($sections, Section::query()->count());
        $this->assertSame($lessons, Lesson::query()->count());
    }

    public function test_a_student_can_enrol_in_the_free_featured_course_and_open_the_first_lesson(): void
    {
        $this->seed([UserSeeder::class, FeaturedCourseSeeder::class]);

        $course = Course::query()->where('title', FeaturedCourseSeeder::CS50X_TITLE)->firstOrFail();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->post(route('student.courses.enroll', ['course' => $course]))
            ->assertRedirect(route('student.courses.show', ['course' => $course]));

        $lessons = $course->sections()->with('lessons')->get()->flatMap->lessons;

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Course')
                ->where('enrolled', true)
                ->where('can_access', true)
                ->where('sections.0.lessons.0.unlocked', true)
                ->where('sections.0.lessons.1.unlocked', false)
            );

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lessons->first()]))
            ->assertOk();
    }
}
