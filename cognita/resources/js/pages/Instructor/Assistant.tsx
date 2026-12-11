import { Head } from '@inertiajs/react';
import { routes } from '@/lib/routes';

import AssistantChat from '@/components/assistant/AssistantChat';
import EmptyState from '@/components/ui/EmptyState';

/**
 * A course that the assistant can use as source material.
 *
 * @property id - The course ID.
 * @property title - The course title.
 * @property status - The course status value.
 * @property status_label - The course status shown to the user.
 * @property lessons - The number of lessons in the course.
 */
interface CourseScope {
    id: number;
    title: string;
    status: string;
    status_label: string;
    lessons: number;
}

/**
 * Props for the instructor assistant page.
 *
 * @property courses - Courses in scope for the assistant.
 */
interface InstructorAssistantProps {
    courses: CourseScope[];
}

/**
 * The instructor assistant page.
 *
 * The assistant drafts course outlines, lesson material, and assessment
 * questions from the instructor's courses. Drafts are not saved or
 * published. The instructor adds a draft in the curriculum page to use it.
 *
 * @param props.courses - Courses in scope for the assistant.
 * @returns The assistant chat page, or an empty state when there are no courses.
 */
export default function InstructorAssistant({ courses }: InstructorAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    This assistant drafts outlines, lesson material, and assessment questions from your own courses.
                    It produces drafts only. Nothing is saved or published until you add a draft in the curriculum page.
                </p>
            </header>

            {courses.length === 0 ? (
                <EmptyState
                    title="No courses yet"
                    body="Create a course draft and add lesson text first. The assistant drafts from your course material, and no material is in scope yet."
                />
            ) : (
                <>
                    <AssistantChat
                        url={routes.instructor.assistantChat}
                        title="Subject-matter assistant"
                        subtitle={`Drafts are based on your ${courses.length} ${courses.length === 1 ? 'course' : 'courses'}.`}
                        welcome="Tell me what you are building. You can ask for a course outline, a lesson draft, or questions with an answer key. I will draft it from your existing material. Review every draft before you save it."
                        starters={[
                            'Draft quiz questions for my course',
                            'Outline a new section for my course',
                            'Write essay questions with a rubric',
                        ]}
                    />

                    <section className="card p-4 sm:p-5" aria-label="Your courses in scope">
                        <h2 className="section-title">Your courses in scope</h2>
                        <ul className="mt-3 space-y-2">
                            {courses.map((course) => (
                                <li key={course.id} className="flex items-center justify-between gap-3 text-[14px]">
                                    <span className="truncate">
                                        {course.title}
                                        <span className="ml-2 text-ink-muted">({course.status_label})</span>
                                    </span>
                                    <span className="shrink-0 text-ink-muted">{course.lessons} lessons</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                </>
            )}
        </>
    );
}
