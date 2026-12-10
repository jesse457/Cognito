import { Head } from '@inertiajs/react';

import AssistantChat from '@/components/assistant/AssistantChat';
import EmptyState from '@/components/ui/EmptyState';

interface CourseScope {
    id: number;
    title: string;
    status: string;
    status_label: string;
    lessons: number;
}

interface InstructorAssistantProps {
    chat_url: string;
    courses: CourseScope[];
}

export default function InstructorAssistant({ chat_url: chatUrl, courses }: InstructorAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    Your subject-matter assistant. It drafts outlines, lesson material and assessment questions
                    from your own courses — drafts only. Nothing is saved or published until you add it in the
                    curriculum screens.
                </p>
            </header>

            {courses.length === 0 ? (
                <EmptyState
                    title="No courses yet"
                    body="Create a course draft and add lesson text first — the assistant drafts against your material, and there is none in scope yet."
                />
            ) : (
                <>
                    <AssistantChat
                        url={chatUrl}
                        title="Subject-matter assistant"
                        subtitle={`Drafting from your ${courses.length} ${courses.length === 1 ? 'course' : 'courses'}`}
                        welcome="Tell me what you are building — a course outline, a lesson draft, or questions with an answer key — and I will draft it against your existing material. Review every draft before you save it."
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
