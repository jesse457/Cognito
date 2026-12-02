<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CourseStatus;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\Course;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

/**
 * Seeds the flagship programmes that live in database/seeders/featured.
 *
 * Every course has its own folder: course.php holds the catalogue entry and
 * sections/NN-*.php holds one module each, so the curriculum can be edited
 * without touching this class. The seeder is idempotent: running it again
 * refreshes the course copy, the modules and the lesson bodies while leaving
 * enrolments, progress and payments untouched.
 */
class FeaturedCourseSeeder extends Seeder
{
    public const CS50X_TITLE = 'CS50: Introduction to Computer Science';

    public const MACHINE_LEARNING_TITLE = 'Machine Learning Specialization';

    public const DATA_ANALYTICS_TITLE = 'Google Data Analytics Professional Certificate';

    public function run(): void
    {
        $instructor = User::query()->where('email', 'instructor@cognita.test')->first();

        if ($instructor === null) {
            return;
        }

        foreach ($this->catalogues() as $directory) {
            $course = $this->seedCourse($directory, $instructor);

            if ($course === null) {
                continue;
            }

            $this->seedSections($course, $directory);
        }
    }

    /**
     * The course folders, in the order they should appear in the catalogue.
     *
     * @return list<string>
     */
    private function catalogues(): array
    {
        $root = database_path('seeders/featured');

        if (! File::isDirectory($root)) {
            return [];
        }

        $directories = File::directories($root);
        sort($directories);

        return array_values($directories);
    }

    private function seedCourse(string $directory, User $instructor): ?Course
    {
        $catalogue = $this->read($directory.DIRECTORY_SEPARATOR.'course.php');

        if ($catalogue === null || ! isset($catalogue['title'])) {
            return null;
        }

        $price = max(0, (int) ($catalogue['price_cents'] ?? 0));

        $course = Course::query()->firstOrNew([
            'title' => (string) $catalogue['title'],
            'instructor_id' => $instructor->getKey(),
        ]);

        $course->fill([
            'description' => (string) ($catalogue['description'] ?? ''),
            'status' => CourseStatus::Published,
            'is_paid' => $price > 0,
            'price_cents' => $price,
            'currency' => (string) ($catalogue['currency'] ?? 'USD'),
            'payment_instructions' => $price > 0
                ? 'Pay by bank transfer or mobile money, then send the reference to your instructor.'
                : null,
        ]);

        $course->save();

        return $course;
    }

    private function seedSections(Course $course, string $directory): void
    {
        $files = File::glob($directory.DIRECTORY_SEPARATOR.'sections'.DIRECTORY_SEPARATOR.'*.php');
        sort($files);

        foreach ($files as $position => $file) {
            $section = $this->read($file);

            if ($section === null || ! isset($section['title'])) {
                continue;
            }

            $model = Section::query()->firstOrNew([
                'course_id' => $course->getKey(),
                'title' => (string) $section['title'],
            ]);

            $model->fill([
                'description' => isset($section['description']) ? (string) $section['description'] : null,
                'position' => $position + 1,
            ]);

            $model->save();

            $this->seedLessons($model, is_array($section['lessons'] ?? null) ? $section['lessons'] : []);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lessons
     */
    private function seedLessons(Section $section, array $lessons): void
    {
        foreach ($lessons as $position => $lesson) {
            if (! is_array($lesson) || ! isset($lesson['title'])) {
                continue;
            }

            $model = $section->lessons()->firstOrNew(['title' => (string) $lesson['title']]);

            $model->fill([
                'type' => LessonType::tryFrom((string) ($lesson['type'] ?? 'article')) ?? LessonType::Article,
                'status' => LessonStatus::Published,
                'content' => (string) ($lesson['content'] ?? ''),
                'duration_minutes' => max(1, (int) ($lesson['duration_minutes'] ?? 15)),
                'position' => $position + 1,
            ]);

            $model->save();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $path): ?array
    {
        if (! File::exists($path)) {
            return null;
        }

        $data = require $path;

        return is_array($data) ? $data : null;
    }
}
