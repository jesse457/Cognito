import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Article,
    CheckCircle,
    Clock,
    Exam,
    Eye,
    FileArrowDown,
    PlayCircle,
    Sparkle,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import DocumentViewer from '@/components/lesson/DocumentViewer';
import VideoPlayer from '@/components/lesson/VideoPlayer';
import AssessmentCard from '@/components/learning/AssessmentCard';
import KnowledgeMap from '@/components/learning/KnowledgeMap';
import TutorPanel from '@/components/learning/TutorPanel';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import { reportError, useToast } from '@/components/ui/Toast';
import { embedUrl } from '@/lib/embed';
import { postJson, sendQuietly } from '@/lib/http';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type {
    CourseAssessmentSummary,
    CourseMaterialView as MaterialRow,
    KnowledgeOverview,
    LessonNeighbourView as NeighbourLesson,
    LessonProgressStatus,
    StudentLessonView as LessonPayload,
} from '@/types';

interface LessonProps {
    lesson: LessonPayload;
    previous: NeighbourLesson | null;
    next: NeighbourLesson | null;
    course_progress: { completed: number; total: number; percent: number };
    knowledge: KnowledgeOverview | null;
    assessment: CourseAssessmentSummary | null;
    tutor_url: string;
}

interface ProgressResponse {
    status: LessonProgressStatus;
    completed: boolean;
    completed_at: string | null;
    auto_completed: boolean;
    just_completed: boolean;
    course_completed: boolean;
    assessment_status: string | null;
    assessment_url: string | null;
}

const LESSON_ICONS: Record<string, typeof PlayCircle> = {
    video: PlayCircle,
    article: Article,
    quiz: Exam,
};

function formatStudyTime(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    if (minutes < 1) {
        return 'under a minute';
    }

    if (minutes < 60) {
        return `${minutes} min`;
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return rest === 0 ? `${hours} h` : `${hours} h ${String(rest).padStart(2, '0')} min`;
}

export default function StudentLesson({
    lesson,
    previous,
    next,
    course_progress: courseProgress,
    knowledge,
    assessment: initialAssessment,
    tutor_url: tutorUrl,
}: LessonProps) {
    const toast = useToast();
    const [completed, setCompleted] = useState(lesson.completed);
    const [status, setStatus] = useState<LessonProgressStatus>(lesson.progress);
    const [watched, setWatched] = useState(lesson.watched_seconds);
    const [saving, setSaving] = useState(false);
    const [viewing, setViewing] = useState<MaterialRow | null>(null);
    const [assessment, setAssessment] = useState<CourseAssessmentSummary | null>(initialAssessment);
    const [courseCompleted, setCourseCompleted] = useState(courseProgress.percent >= 100);
    const watchedRef = useRef(lesson.watched_seconds);
    const completedRef = useRef(lesson.completed);
    const savingRef = useRef(false);
    const Glyph = LESSON_ICONS[lesson.type] ?? Article;
    const embed = embedUrl(lesson.video_url);
    const videos = lesson.materials.filter((material) => material.kind === 'video');
    const files = lesson.materials.filter((material) => material.kind !== 'video');
    const paragraphs = (lesson.content ?? '').split(/\n{2,}/).filter((part) => part.trim() !== '');
    const current = knowledge?.current ?? null;
    const required = Math.max(1, lesson.required_seconds);
    const percent = completed ? 100 : Math.min(100, Math.round((watched / required) * 100));

    useEffect(() => {
        completedRef.current = completed;
    }, [completed]);

    useEffect(() => {
        setAssessment(initialAssessment);
    }, [initialAssessment]);

    useEffect(() => {
        if (completed) {
            return;
        }

        const timer = window.setInterval(() => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            watchedRef.current += 1;

            if (watchedRef.current % 5 === 0) {
                setWatched(watchedRef.current);
            }
        }, 1000);

        return () => window.clearInterval(timer);
    }, [completed]);

    useEffect(() => {
        if (completed) {
            return;
        }

        const heartbeat = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void saveProgress('in_progress', true);
            }
        }, 20_000);

        const leave = (): void => {
            if (document.visibilityState === 'hidden' && !completedRef.current) {
                sendQuietly(routes.community.lessonProgress(lesson.id), {
                    method: 'POST',
                    json: { status: 'in_progress', watched_seconds: watchedRef.current },
                });
            }
        };

        document.addEventListener('visibilitychange', leave);

        return () => {
            window.clearInterval(heartbeat);
            document.removeEventListener('visibilitychange', leave);
        };
    }, [completed, lesson.id]);

    async function saveProgress(
        nextStatus: LessonProgressStatus,
        quiet = false,
    ): Promise<void> {
        if (savingRef.current) {
            return;
        }

        savingRef.current = true;
        setSaving(true);

        try {
            const response = await postJson<ProgressResponse>(
                routes.community.lessonProgress(lesson.id),
                { status: nextStatus, watched_seconds: watchedRef.current },
            );

            setStatus(response.status);
            setCompleted(response.completed);
            setCourseCompleted(response.course_completed);

            if (response.completed) {
                setWatched(Math.max(watchedRef.current, required));
            }

            if (response.assessment_url) {
                setAssessment({
                    status: (response.assessment_status ?? 'ready') as CourseAssessmentSummary['status'],
                    status_label: response.course_completed ? 'Ready' : 'In progress',
                    available: true,
                    ready: response.assessment_status === 'ready',
                    completed: response.assessment_status === 'completed',
                    passed: false,
                    score: null,
                    percent: null,
                    total: 0,
                    weaknesses_count: 0,
                    summary: null,
                    url: response.assessment_url,
                });
            }

            if (!quiet) {
                toast.push({
                    title: response.auto_completed
                        ? 'Lesson complete'
                        : response.just_completed
                          ? 'Lesson marked complete'
                          : 'Progress saved',
                    description: response.auto_completed
                        ? 'You studied long enough for this concept to count. Your learning map has been updated.'
                        : undefined,
                    tone: 'success',
                });
            }

            if (response.course_completed && response.assessment_url) {
                toast.push({
                    title: 'Your final assessment is ready',
                    description: 'Every lesson is complete. The course AI has written a test from your lessons.',
                    tone: 'success',
                    duration: 9_000,
                    action: {
                        label: 'Open assessment',
                        onClick: () => router.visit(response.assessment_url as string),
                    },
                });
            }

            if (response.just_completed) {
                router.reload({ only: ['lesson', 'knowledge', 'course_progress', 'assessment'] });
            }
        } catch (error) {
            if (!quiet) {
                reportError(toast.push, error);
            }
        } finally {
            savingRef.current = false;
            setSaving(false);
        }
    }

    return (
        <>
            <Head title={lesson.title} />

            <nav className="flex flex-wrap items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="hover:text-ink">
                    Courses
                </Link>
                <span aria-hidden="true">/</span>
                <Link href={lesson.course.url} className="hover:text-ink">
                    {lesson.course.title}
                </Link>
                {lesson.section ? (
                    <>
                        <span aria-hidden="true">/</span>
                        <span className="text-ink">{lesson.section}</span>
                    </>
                ) : null}
            </nav>

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="eyebrow flex items-center gap-1.5">
                        <Glyph size={13} aria-hidden="true" />
                        {lesson.type_label}
                        {lesson.duration_minutes ? ` · ${lesson.duration_minutes} min` : ''}
                    </p>
                    <h1 className="page-title mt-1.5">{lesson.title}</h1>
                    <p className="page-sub max-w-[70ch]">
                        {completed
                            ? 'This lesson is complete. Revisit it any time, or keep moving through the course.'
                            : 'Read, watch and ask questions. The lesson completes itself once you have spent enough time with it.'}
                    </p>
                </div>

                <div className="flex shrink-0 items-center gap-2">
                    {completed ? (
                        <span className="chip chip-live">
                            <CheckCircle size={13} weight="fill" aria-hidden="true" />
                            Completed
                        </span>
                    ) : status === 'in_progress' ? (
                        <span className="chip chip-brand">
                            <Clock size={13} aria-hidden="true" />
                            In progress
                        </span>
                    ) : null}
                    <span className="chip chip-neutral">
                        {courseProgress.completed}/{courseProgress.total} lessons
                    </span>
                </div>
            </header>

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <section className="flex min-w-0 flex-col gap-4" aria-labelledby="lesson-body-heading">
                    <h2 id="lesson-body-heading" className="sr-only">
                        Lesson content
                    </h2>

                    <article className="card overflow-hidden">
                        {videos.length > 0 ? (
                            <div className="flex flex-col gap-3 border-b border-line bg-surface-sunken/40 p-4">
                                {videos.map((video) => (
                                    <div key={video.id}>
                                        <p className="mb-1.5 text-[12px] font-medium text-ink-muted">{video.title}</p>
                                        <VideoPlayer src={video.url} title={video.title} />
                                    </div>
                                ))}
                            </div>
                        ) : null}

                        {lesson.video_url ? (
                            <div className="border-b border-line bg-black/5 p-4 dark:bg-black/30">
                                {embed ? (
                                    <div className="aspect-video overflow-hidden rounded-xl border border-line bg-black">
                                        <iframe
                                            src={embed}
                                            title={lesson.title}
                                            className="h-full w-full"
                                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; picture-in-picture"
                                            allowFullScreen
                                        />
                                    </div>
                                ) : (
                                    <a href={lesson.video_url} target="_blank" rel="noreferrer" className="btn btn-outline">
                                        <PlayCircle size={15} aria-hidden="true" />
                                        Open the video
                                    </a>
                                )}
                            </div>
                        ) : null}

                        <div className="px-5 py-5 sm:px-6 sm:py-6">
                            {paragraphs.length > 0 ? (
                                <div className="flex flex-col gap-4">
                                    {paragraphs.map((paragraph, index) => (
                                        <p key={index} className="max-w-[72ch] text-[14.5px] leading-7 text-ink">
                                            {paragraph}
                                        </p>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState
                                    title="No written content yet"
                                    body="Your instructor has not added notes for this lesson. Use the files beside it, or ask the tutor to explain the concept."
                                />
                            )}
                        </div>
                    </article>

                    <section className="card overflow-hidden" aria-labelledby="study-progress-heading">
                        <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <div>
                                <p className="eyebrow flex items-center gap-1.5">
                                    <Clock size={13} aria-hidden="true" />
                                    Study progress
                                </p>
                                <h2 id="study-progress-heading" className="section-title mt-1">
                                    {completed
                                        ? 'Concept recorded'
                                        : percent >= 80
                                          ? 'Almost complete'
                                          : 'Keep going'}
                                </h2>
                            </div>
                            <p className="font-mono text-[12px] tabular-nums text-ink-muted">
                                {formatStudyTime(watched)} / {formatStudyTime(required)}
                            </p>
                        </div>

                        <div className="px-5 pb-4">
                            <div
                                className="h-2 overflow-hidden rounded-full bg-surface-sunken"
                                role="progressbar"
                                aria-valuenow={percent}
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-label="Lesson study progress"
                            >
                                <div
                                    className={cn(
                                        'h-full rounded-full transition-[width] duration-500',
                                        completed ? 'bg-live' : 'bg-brand',
                                    )}
                                    style={{ width: `${Math.max(2, percent)}%` }}
                                />
                            </div>
                            <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                                <p className="meta">
                                    {completed
                                        ? lesson.completed_at
                                            ? `Completed on ${lesson.completed_at}`
                                            : 'Completed and added to your learning map.'
                                        : `This lesson completes automatically at ${formatStudyTime(required)} of study.`}
                                </p>
                                <p className="font-mono text-[11px] tabular-nums text-ink-soft">{percent}%</p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-surface-sunken/30 px-5 py-3">
                            <p className="text-[12px] text-ink-muted">
                                {completed
                                    ? 'Your answer here now feeds the course AI.'
                                    : 'You can also mark it complete now; the time you spent is still saved.'}
                            </p>
                            {completed ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={saving}
                                    onClick={() => void saveProgress('in_progress')}
                                >
                                    Mark as in progress
                                </Button>
                            ) : (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        variant="quiet"
                                        size="sm"
                                        disabled={saving}
                                        onClick={() => void saveProgress('in_progress')}
                                    >
                                        Save progress
                                    </Button>
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        disabled={saving}
                                        onClick={() => void saveProgress('completed')}
                                    >
                                        <CheckCircle size={14} aria-hidden="true" />
                                        Mark complete
                                    </Button>
                                </div>
                            )}
                        </div>
                    </section>

                    <nav className="flex items-stretch justify-between gap-3" aria-label="Lesson navigation">
                        {previous ? (
                            <Link href={previous.url} className="btn btn-outline min-w-0 justify-start">
                                <ArrowLeft size={15} aria-hidden="true" />
                                <span className="min-w-0">
                                    <span className="block text-[11px] uppercase tracking-wide text-ink-muted">
                                        Previous
                                    </span>
                                    <span className="block truncate text-[13px] font-medium">{previous.title}</span>
                                </span>
                            </Link>
                        ) : (
                            <span />
                        )}

                        {next ? (
                            <Link href={next.url} className="btn btn-outline min-w-0 justify-end text-right">
                                <span className="min-w-0">
                                    <span className="block text-[11px] uppercase tracking-wide text-ink-muted">
                                        Next
                                    </span>
                                    <span className="block truncate text-[13px] font-medium">{next.title}</span>
                                </span>
                                <ArrowRight size={15} aria-hidden="true" />
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>

                    {completed && courseCompleted ? (
                        <section className="card flex flex-wrap items-center justify-between gap-3 border-brand/30 bg-brand-soft/50 px-5 py-4">
                            <div className="flex items-start gap-3">
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand text-brand-ink">
                                    <Sparkle size={17} weight="fill" aria-hidden="true" />
                                </span>
                                <div>
                                    <p className="text-[13px] font-semibold text-ink">Course complete</p>
                                    <p className="meta mt-0.5">
                                        The final assessment is ready. It checks the concepts in your learning map.
                                    </p>
                                </div>
                            </div>
                            <Link
                                href={assessment?.url ?? routes.community.assessment.show(lesson.course.id)}
                                className="btn btn-primary"
                            >
                                Open assessment
                                <ArrowRight size={15} weight="bold" aria-hidden="true" />
                            </Link>
                        </section>
                    ) : null}
                </section>

                <aside className="flex flex-col gap-4">
                    <TutorPanel url={tutorUrl} lessonTitle={lesson.title} current={current} />

                    <KnowledgeMap overview={knowledge} compact />

                    <AssessmentCard
                        assessment={assessment}
                        courseCompleted={courseCompleted}
                    />

                    <section className="card" aria-labelledby="lesson-materials-heading">
                        <div className="card-head">
                            <h2 id="lesson-materials-heading" className="section-title">
                                Lesson files
                            </h2>
                        </div>

                        {files.length === 0 ? (
                            <p className="px-4 py-4 text-[13px] text-ink-muted">
                                No notes or documents attached to this lesson yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line">
                                {files.map((material) => {
                                    const previewable = material.kind === 'pdf' || material.kind === 'image';

                                    return (
                                        <li key={material.id}>
                                            {previewable ? (
                                                <button
                                                    type="button"
                                                    onClick={() => setViewing(material)}
                                                    className="flex w-full items-start gap-2.5 px-4 py-2.5 text-left transition hover:bg-surface-sunken/60"
                                                >
                                                    <Eye size={15} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-[13px] font-medium">
                                                            {material.title}
                                                        </span>
                                                        <span className="meta mt-0.5 block">
                                                            {material.kind === 'pdf' ? 'PDF · ' : 'Image · '}
                                                            {material.size_label} · View
                                                        </span>
                                                    </span>
                                                </button>
                                            ) : (
                                                <a
                                                    href={material.download_url}
                                                    className="flex items-start gap-2.5 px-4 py-2.5 transition hover:bg-surface-sunken/60"
                                                >
                                                    <FileArrowDown size={15} className="mt-0.5 shrink-0 text-ink-soft" aria-hidden="true" />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-[13px] font-medium">
                                                            {material.title}
                                                        </span>
                                                        <span className="meta mt-0.5 block">{material.size_label} · Download</span>
                                                    </span>
                                                </a>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>

                    <Link href={lesson.course.url} className="btn btn-quiet justify-start">
                        <ArrowLeft size={15} aria-hidden="true" />
                        Back to {lesson.course.title}
                    </Link>
                </aside>
            </div>

            <DocumentViewer material={viewing} onClose={() => setViewing(null)} />
        </>
    );
}
