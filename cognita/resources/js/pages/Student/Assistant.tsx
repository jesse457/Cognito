import { Head } from '@inertiajs/react';
import { routes } from '@/lib/routes';

import AssistantChat from '@/components/assistant/AssistantChat';
import EmptyState from '@/components/ui/EmptyState';

/**
 * A course the student is enrolled in.
 *
 * @property id - The course ID.
 * @property title - The course title.
 * @property lessons - The number of lessons in the course.
 */
interface CourseScope {
    id: number;
    title: string;
    lessons: number;
}

/**
 * Props for the student assistant page.
 *
 * @property courses - Courses the student is enrolled in.
 */
interface StudentAssistantProps {
    courses: CourseScope[];
}

/**
 * The student assistant page.
 *
 * The assistant answers questions from the lessons and files in the
 * courses the student is enrolled in, and from the student's assessment
 * history.
 *
 * @param props.courses - Courses the student is enrolled in.
 * @returns The assistant chat page, or an empty state when the student is not enrolled in any course.
 */
export default function StudentAssistant({ courses }: StudentAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    Ask about anything in the courses you are enrolled in. Answers come from those lessons and their
                    files, and from your own assessment history. For questions about one lesson, use the tutor on the
                    lesson page. It has the most context for that lesson.
                </p>
            </header>

            {courses.length === 0 ? (
                <EmptyState
                    title="No courses yet"
                    body="Enrol in a course first. The assistant can only answer from material in courses you are enrolled in."
                />
            ) : (
                <>
                    <AssistantChat
                        url={routes.student.assistantChat}
                        title="Course assistant"
                        subtitle={`Answers use your ${courses.length} enrolled ${courses.length === 1 ? 'course' : 'courses'} and your assessment history.`}
                        welcome="Ask me anything about your courses. I use only the lessons and files you are enrolled in. I will point you to the concepts that your assessments show need review."
                        starters={[
                            'What should I review first?',
                            'Summarise what I am learning',
                            'Quiz me on my weakest topic',
                        ]}
                    />

                    <section className="card p-4 sm:p-5" aria-label="Courses in scope">
                        <h2 className="section-title">Courses in scope</h2>
                        <ul className="mt-3 space-y-2">
                            {courses.map((course) => (
                                <li key={course.id} className="flex items-center justify-between gap-3 text-[14px]">
                                    <span className="truncate">{course.title}</span>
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
