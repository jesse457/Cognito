import { Head } from '@inertiajs/react';

import AssistantChat from '@/components/assistant/AssistantChat';
import EmptyState from '@/components/ui/EmptyState';

interface CourseScope {
    id: number;
    title: string;
    lessons: number;
}

interface StudentAssistantProps {
    chat_url: string;
    courses: CourseScope[];
}

export default function StudentAssistant({ chat_url: chatUrl, courses }: StudentAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    Ask about anything in the courses you are enrolled in. Answers come from those lessons and
                    their files, and from your own assessment history — for one lesson at a time, the tutor on
                    the lesson page knows your context best.
                </p>
            </header>

            {courses.length === 0 ? (
                <EmptyState
                    title="No courses yet"
                    body="Enrol in a course first — the assistant can only answer from material you are enrolled in."
                />
            ) : (
                <>
                    <AssistantChat
                        url={chatUrl}
                        title="Course assistant"
                        subtitle={`Searching ${courses.length} enrolled ${courses.length === 1 ? 'course' : 'courses'} and your assessment history`}
                        welcome="Ask me anything about your courses. I stick to the lessons and files you are enrolled in, and I will point you to the concepts your assessments say need review."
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
