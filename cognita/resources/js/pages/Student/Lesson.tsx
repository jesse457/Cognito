import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Article,
    CheckCircle,
    Clock,
    Exam,
    FileArrowDown,
    FolderOpen,
    Lightbulb,
    ListBullets,
    LockKey,
    NotePencil,
    PlayCircle,
    Sparkle,
} from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import AssessmentCard from '@/components/learning/AssessmentCard';
import LessonNotes from '@/components/learning/LessonNotes';
import LessonOutline from '@/components/learning/LessonOutline';
import Markdown from '@/components/learning/Markdown';
import TutorPanel from '@/components/learning/TutorPanel';
import DocumentViewer from '@/components/lesson/DocumentViewer';
import VideoPlayer from '@/components/lesson/VideoPlayer';
import EmptyState from '@/components/ui/EmptyState';
import { embedUrl } from '@/lib/embed';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type {
    CourseMaterialView as MaterialRow,
    LessonAssessmentSummary,
    LessonNeighbourView as NeighbourLesson,
    StudentLessonView as LessonPayload,
    StudentSectionView as SectionRow,
} from '@/types';

/**
 * Props for the student lesson page.
 *
 * @property lesson - The lesson shown on the page.
 * @property previous - The previous lesson in the course, or null at the start.
 * @property next - The next lesson in the course, or null at the end.
 * @property sections - Course sections with their lessons.
 * @property course_progress - Completed, total, and percent progress for the course.
 * @property assessment - Lesson check state for this lesson.
 */
interface LessonProps {
    lesson: LessonPayload;
    previous: NeighbourLesson | null;
    next: NeighbourLesson | null;
    sections: SectionRow[];
    course_progress: { completed: number; total: number; percent: number };
    assessment: LessonAssessmentSummary;
}

/** Tabs available on the lesson page. */
type LessonTab = 'lesson' | 'resources' | 'notes';

/**
 * A playable media item on the lesson page.
 *
 * @property key - A unique key for the item.
 * @property title - The item title.
 * @property kind - Whether the item is embedded, external, or a course material.
 * @property url - The media URL.
 * @property material - The course material, when the item is a material.
 */
interface MediaItem {
    key: string;
    title: string;
    kind: 'embed' | 'external' | 'material';
    url: string;
    material?: MaterialRow;
}

/** Icons shown for each lesson type value. */
const LESSON_ICONS: Record<string, typeof PlayCircle> = {
    video: PlayCircle,
    article: Article,
    quiz: Exam,
};

/** Tab definitions shown on the lesson page. */
const TABS: Array<{ id: LessonTab; label: string; icon: typeof Article }> = [
    { id: 'lesson', label: 'Lesson', icon: Article },
    { id: 'resources', label: 'Resources', icon: FolderOpen },
    { id: 'notes', label: 'Notes', icon: NotePencil },
];

/**
 * Returns the display label for a material kind.
 *
 * @param kind - The material kind.
 * @returns The label shown to the user.
 */
function materialKindLabel(kind: MaterialRow['kind']): string {
    if (kind === 'video') {
        return 'Video';
    }

    if (kind === 'pdf') {
        return 'PDF document';
    }

    if (kind === 'image') {
        return 'Image';
    }

    return 'File';
}

/**
 * The student lesson page.
 *
 * This page shows the lesson content, videos, files, and notes. It also
 * shows the lesson check, the course outline, and previous and next
 * lesson links.
 *
 * @param props.lesson - The lesson shown on the page.
 * @param props.previous - The previous lesson in the course, or null.
 * @param props.next - The next lesson in the course, or null.
 * @param props.sections - Course sections with their lessons.
 * @param props.course_progress - Course progress counts and percent.
 * @param props.assessment - Lesson check state for this lesson.
 * @returns The lesson page.
 */
export default function StudentLesson({
    lesson,
    previous,
    next,
    sections,
    course_progress: courseProgress,
    assessment,
}: LessonProps) {
    const [viewing, setViewing] = useState<MaterialRow | null>(null);
    const [tab, setTab] = useState<LessonTab>('lesson');
    const [outlineOpen, setOutlineOpen] = useState(false);
    const [activeMedia, setActiveMedia] = useState(0);

    useEffect(() => {
        if (!assessment.preparing || assessment.available) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['assessment'] });
        }, 3000);

        return () => window.clearInterval(timer);
    }, [assessment.available, assessment.preparing]);

    const Glyph = LESSON_ICONS[lesson.type] ?? Article;
    const embed = embedUrl(lesson.video_url);
    const videos = lesson.materials.filter((material) => material.kind === 'video');
    const files = lesson.materials.filter((material) => material.kind !== 'video');
    const flatLessons = sections.flatMap((section) => section.lessons);
    const lessonIndex = flatLessons.findIndex((item) => item.id === lesson.id);
    const sectionIndex = sections.findIndex((section) => section.lessons.some((item) => item.id === lesson.id));
    const positionLabel =
        lessonIndex >= 0
            ? `Lesson ${lessonIndex + 1} of ${flatLessons.length}`
            : `${courseProgress.completed}/${courseProgress.total} lessons`;
    const mediaItems: MediaItem[] = [
        ...(lesson.video_url
            ? [
                  {
                      key: 'lesson-video',
                      title: lesson.title,
                      kind: embed ? ('embed' as const) : ('external' as const),
                      url: lesson.video_url,
                  },
              ]
            : []),
        ...videos.map((video): MediaItem => ({
            key: `material-${video.id}`,
            title: video.title,
            kind: 'material',
            url: routes.courseMaterial(video.id),
            material: video,
        })),
    ];
    const mediaIndex = mediaItems[activeMedia] ? activeMedia : 0;
    const selectedMedia = mediaItems[mediaIndex];

    function playMaterial(material: MaterialRow): void {
        const index = mediaItems.findIndex((item) => item.material?.id === material.id);

        if (index >= 0) {
            setActiveMedia(index);
        }

        setTab('lesson');
    }

    return (
        <>
            <Head title={lesson.title} />

            <nav className="flex flex-wrap items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="hover:text-ink">Courses</Link>
                <span aria-hidden="true">/</span>
                <Link href={routes.student.course(lesson.course.id)} className="hover:text-ink">{lesson.course.title}</Link>
                {lesson.section ? (
                    <>
                        <span aria-hidden="true">/</span>
                        <span className="text-ink">{lesson.section}</span>
                    </>
                ) : null}
            </nav>

            <header className="relative overflow-hidden rounded-2xl border border-line bg-surface">
                <div className="pointer-events-none absolute -top-20 right-0 h-56 w-56 rounded-full bg-brand-soft/70 blur-3xl" aria-hidden="true" />
                <div className="pointer-events-none absolute -bottom-24 left-1/3 h-48 w-48 rounded-full bg-live-soft/50 blur-3xl" aria-hidden="true" />

                <div className="relative flex flex-col gap-5 px-5 py-5 sm:px-6 sm:py-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0 max-w-[72ch]">
                            <p className="eyebrow flex items-center gap-1.5">
                                <Glyph size={13} aria-hidden="true" />
                                {sectionIndex >= 0 ? `Section ${sectionIndex + 1} · ` : ''}
                                {lesson.type_label}
                                {lesson.duration_minutes ? ` · ${lesson.duration_minutes} min` : ''}
                            </p>
                            <h1 className="page-title mt-1.5 text-balance">{lesson.title}</h1>
                            <p className="page-sub">
                                {lesson.completed
                                    ? 'You passed this lesson. You can review the ideas at any time, or continue with the next lesson in the course.'
                                    : 'Read the lesson, review the key terms, then pass the short check to unlock the next one.'}
                            </p>
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <span className="chip chip-neutral">
                                    <ListBullets size={12} aria-hidden="true" />
                                    {positionLabel}
                                </span>
                                {lesson.completed ? (
                                    <span className="chip chip-live">
                                        <CheckCircle size={12} weight="fill" aria-hidden="true" />
                                        Completed
                                    </span>
                                ) : lesson.progress === 'in_progress' ? (
                                    <span className="chip chip-brand">
                                        <Clock size={12} aria-hidden="true" />
                                        In progress
                                    </span>
                                ) : null}
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setOutlineOpen(true)}
                                className="btn btn-outline btn-sm"
                            >
                                <ListBullets size={14} aria-hidden="true" />
                                Course contents
                            </button>
                            <a href="#tutor" className="btn btn-tonal btn-sm xl:hidden">
                                <Sparkle size={13} weight="fill" aria-hidden="true" />
                                Ask the tutor
                            </a>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <div
                            className="h-1.5 min-w-36 flex-1 overflow-hidden rounded-full bg-surface-sunken sm:max-w-xs"
                            role="progressbar"
                            aria-label="Course progress"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={courseProgress.percent}
                        >
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-brand to-live"
                                style={{ width: `${courseProgress.percent}%` }}
                            />
                        </div>
                        <span className="meta">
                            {courseProgress.completed} of {courseProgress.total} lessons complete · {courseProgress.percent}%
                        </span>
                    </div>
                </div>
            </header>

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_480px] 2xl:grid-cols-[minmax(0,1fr)_560px]">
                <div className="flex min-w-0 flex-col gap-4">
                    <section className="card overflow-hidden" aria-label="Lesson workspace">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-3 py-2.5 sm:px-4">
                            <div
                                role="tablist"
                                aria-label="Lesson sections"
                                className="flex items-center gap-1 rounded-lg bg-surface-sunken p-1"
                            >
                                {TABS.map((item) => {
                                    const Icon = item.icon;
                                    const active = tab === item.id;
                                    const count = item.id === 'resources' ? lesson.materials.length : null;

                                    return (
                                        <button
                                            key={item.id}
                                            id={`lesson-tab-${item.id}`}
                                            type="button"
                                            role="tab"
                                            aria-selected={active}
                                            aria-controls={`lesson-panel-${item.id}`}
                                            onClick={() => setTab(item.id)}
                                            className={cn(
                                                'inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-[12.5px] font-medium transition sm:px-3',
                                                active
                                                    ? 'bg-surface text-ink shadow-sm'
                                                    : 'text-ink-muted hover:text-ink',
                                            )}
                                        >
                                            <Icon size={14} aria-hidden="true" />
                                            {item.label}
                                            {count !== null && count > 0 ? (
                                                <span className="text-[10.5px] tabular-nums text-ink-soft">{count}</span>
                                            ) : null}
                                        </button>
                                    );
                                })}
                            </div>

                            <p className="hidden text-[11.5px] text-ink-soft sm:block">
                                {lesson.completed ? 'Passed' : 'Completing the check unlocks the next lesson'}
                            </p>
                        </div>

                        <div
                            id={`lesson-panel-${tab}`}
                            role="tabpanel"
                            aria-labelledby={`lesson-tab-${tab}`}
                        >
                            {tab === 'lesson' ? (
                                <>
                                    {selectedMedia ? (
                                        <div className="border-b border-line bg-surface-sunken/50 p-3 sm:p-4">
                                            {selectedMedia.kind === 'embed' ? (
                                                <div className="aspect-video overflow-hidden rounded-xl border border-line bg-black">
                                                    <iframe
                                                        src={selectedMedia.url}
                                                        title={selectedMedia.title}
                                                        className="h-full w-full"
                                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; picture-in-picture"
                                                        allowFullScreen
                                                    />
                                                </div>
                                            ) : selectedMedia.kind === 'material' ? (
                                                <VideoPlayer
                                                    src={selectedMedia.url}
                                                    title={selectedMedia.title}
                                                />
                                            ) : (
                                                <a
                                                    href={selectedMedia.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="flex items-center gap-3 rounded-xl border border-line bg-surface p-4 transition hover:border-line-strong"
                                                >
                                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand">
                                                        <PlayCircle size={18} aria-hidden="true" />
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block text-[12.5px] font-medium text-ink">
                                                            Video lesson
                                                        </span>
                                                        <span className="meta mt-0.5 block">
                                                            Open the video in a new tab
                                                        </span>
                                                    </span>
                                                    <ArrowRight size={15} className="shrink-0 text-brand" aria-hidden="true" />
                                                </a>
                                            )}

                                            {mediaItems.length > 1 ? (
                                                <div
                                                    className="mt-3 flex items-center gap-2 overflow-x-auto pb-1"
                                                    aria-label="Lesson videos"
                                                >
                                                    {mediaItems.map((item, index) => {
                                                        const active = index === mediaIndex;

                                                        return (
                                                            <button
                                                                key={item.key}
                                                                type="button"
                                                                onClick={() => setActiveMedia(index)}
                                                                aria-pressed={active}
                                                                className={cn(
                                                                    'flex shrink-0 items-center gap-2 rounded-lg border px-2.5 py-2 text-left transition',
                                                                    active
                                                                        ? 'border-brand/40 bg-brand-soft text-brand'
                                                                        : 'border-line bg-surface text-ink-muted hover:border-line-strong hover:text-ink',
                                                                )}
                                                            >
                                                                <PlayCircle
                                                                    size={14}
                                                                    weight={active ? 'fill' : 'regular'}
                                                                    aria-hidden="true"
                                                                />
                                                                <span className="max-w-[220px] truncate text-[12px] font-medium">
                                                                    {item.title}
                                                                </span>
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                            ) : null}
                                        </div>
                                    ) : (
                                        <div className="relative overflow-hidden border-b border-line bg-surface-sunken/40 px-5 py-5 sm:px-6">
                                            <div className="pointer-events-none absolute -top-14 -right-10 h-40 w-40 rounded-full bg-brand-soft/70 blur-2xl" aria-hidden="true" />
                                            <div className="relative flex items-center gap-3.5">
                                                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-brand/15 bg-surface text-brand shadow-sm">
                                                    <Glyph size={22} aria-hidden="true" />
                                                </span>
                                                <div className="min-w-0">
                                                    <p className="eyebrow">Reading lesson</p>
                                                    <p className="mt-0.5 truncate text-[14px] font-semibold text-ink">
                                                        {lesson.course.title}
                                                    </p>
                                                </div>
                                                <div className="ml-auto hidden shrink-0 items-center gap-1.5 text-[11.5px] text-ink-soft sm:flex">
                                                    <Clock size={13} aria-hidden="true" />
                                                    {lesson.duration_minutes
                                                        ? `${lesson.duration_minutes} min read`
                                                        : 'Self-paced'}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    <div className="px-5 py-6 sm:px-7 sm:py-7">
                                        <div className="max-w-[74ch]">
                                            {lesson.summary ? (
                                                <div className="rounded-xl border border-brand/15 bg-brand-soft/35 p-4">
                                                    <p className="eyebrow flex items-center gap-1.5 text-brand">
                                                        <Lightbulb size={13} weight="fill" aria-hidden="true" />
                                                        The big idea
                                                    </p>
                                                    <p className="mt-1.5 text-[13.5px] leading-relaxed text-ink">
                                                        {lesson.summary}
                                                    </p>
                                                </div>
                                            ) : null}

                                            {lesson.key_terms.length > 0 ? (
                                                <div className="mt-5 flex flex-wrap items-center gap-2">
                                                    <span className="eyebrow">Key terms</span>
                                                    {lesson.key_terms.map((term) => (
                                                        <span key={term} className="tag">{term}</span>
                                                    ))}
                                                </div>
                                            ) : null}

                                            <div className="mt-7 flex items-center gap-3">
                                                <p className="eyebrow">Lesson notes</p>
                                                <span className="h-px flex-1 bg-line" aria-hidden="true" />
                                            </div>

                                            {(lesson.content ?? '').trim() !== '' ? (
                                                <div className="mt-5 max-w-[68ch]">
                                                    <Markdown source={lesson.content ?? ''} variant="lesson" />
                                                </div>
                                            ) : (
                                                <div className="mt-4">
                                                    <EmptyState
                                                        title="No written notes yet"
                                                        body="Your instructor has not added lesson text. Check the resources or ask the tutor for a summary."
                                                    />
                                                </div>
                                            )}

                                            {files.length > 0 ? (
                                                <button
                                                    type="button"
                                                    onClick={() => setTab('resources')}
                                                    className="mt-8 flex w-full items-center gap-3 rounded-xl border border-line bg-surface-sunken/40 px-4 py-3 text-left transition hover:border-line-strong hover:bg-surface-sunken"
                                                >
                                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-surface text-brand">
                                                        <FolderOpen size={16} aria-hidden="true" />
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block text-[12.5px] font-medium text-ink">
                                                            Lesson files
                                                        </span>
                                                        <span className="meta">
                                                            {files.length} {files.length === 1 ? 'file' : 'files'} attached to this lesson
                                                        </span>
                                                    </span>
                                                    <span className="flex shrink-0 items-center gap-1 text-[12px] font-medium text-brand">
                                                        View resources
                                                        <ArrowRight size={13} aria-hidden="true" />
                                                    </span>
                                                </button>
                                            ) : null}
                                        </div>
                                    </div>
                                </>
                            ) : null}

                            {tab === 'resources' ? (
                                <div className="px-5 py-6 sm:px-7 sm:py-7">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="eyebrow">Lesson resources</p>
                                            <h2 className="section-title mt-1">Videos and files</h2>
                                            <p className="mt-1.5 max-w-[62ch] text-[12.5px] leading-relaxed text-ink-muted">
                                                This lists everything attached to this lesson.
                                            </p>
                                        </div>
                                        <span className="chip chip-neutral">
                                            {lesson.materials.length} {lesson.materials.length === 1 ? 'item' : 'items'}
                                        </span>
                                    </div>

                                    {lesson.materials.length === 0 ? (
                                        <div className="mt-5">
                                            <EmptyState
                                                title="No resources attached"
                                                body="This lesson has no extra files or videos yet."
                                            />
                                        </div>
                                    ) : (
                                        <ul className="mt-5 divide-y divide-line overflow-hidden rounded-xl border border-line">
                                            {lesson.materials.map((material) => (
                                                <li
                                                    key={material.id}
                                                    className="flex flex-wrap items-center gap-3 bg-surface px-4 py-3"
                                                >
                                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-brand">
                                                        {material.kind === 'video' ? (
                                                            <PlayCircle size={16} aria-hidden="true" />
                                                        ) : (
                                                            <FileArrowDown size={16} aria-hidden="true" />
                                                        )}
                                                    </span>
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate text-[13px] font-medium text-ink">
                                                            {material.title}
                                                        </p>
                                                        <p className="meta mt-0.5">
                                                            {materialKindLabel(material.kind)} · {material.size_label}
                                                        </p>
                                                    </div>
                                                    <div className="flex shrink-0 items-center gap-1.5">
                                                        {material.kind === 'video' ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => playMaterial(material)}
                                                                className="btn btn-outline-brand btn-sm"
                                                            >
                                                                <PlayCircle size={13} aria-hidden="true" />
                                                                Play
                                                            </button>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                onClick={() => setViewing(material)}
                                                                className="btn btn-outline btn-sm"
                                                            >
                                                                Open
                                                            </button>
                                                        )}
                                                        <a
                                                            href={routes.courseMaterialDownload(material.id)}
                                                            className="btn btn-quiet btn-sm"
                                                        >
                                                            Download
                                                        </a>
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ) : null}

                            {tab === 'notes' ? (
                                <LessonNotes key={lesson.id} lessonId={lesson.id} lessonTitle={lesson.title} />
                            ) : null}
                        </div>
                    </section>

                    <AssessmentCard assessment={assessment} />

                    <section className="grid gap-3 sm:grid-cols-2" aria-label="Lesson navigation">
                        <Link
                            href={previous !== null ? routes.student.lesson(previous.id) : routes.student.course(lesson.course.id)}
                            className="card group flex items-center gap-3 p-4 transition hover:border-line-strong hover:bg-surface-sunken/40"
                        >
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted transition group-hover:text-ink">
                                <ArrowLeft size={15} aria-hidden="true" />
                            </span>
                            <span className="min-w-0">
                                <span className="eyebrow block">
                                    {previous ? 'Previous lesson' : 'Course'}
                                </span>
                                <span className="mt-0.5 block truncate text-[13px] font-medium text-ink">
                                    {previous?.title ?? 'Back to course outline'}
                                </span>
                            </span>
                        </Link>

                        {next ? (
                            <Link
                                href={routes.student.lesson(next.id)}
                                className="card group flex items-center gap-3 p-4 transition hover:border-line-strong hover:bg-surface-sunken/40"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="eyebrow block">Up next</span>
                                    <span className="mt-0.5 block truncate text-[13px] font-medium text-ink">
                                        {next.title}
                                    </span>
                                </span>
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand transition group-hover:bg-brand group-hover:text-brand-ink">
                                    <ArrowRight size={15} aria-hidden="true" />
                                </span>
                            </Link>
                        ) : (
                            <div className="card flex items-center gap-3 p-4">
                                <span
                                    className={cn(
                                        'flex h-9 w-9 shrink-0 items-center justify-center rounded-lg',
                                        lesson.completed
                                            ? 'bg-live-soft text-live'
                                            : 'bg-surface-sunken text-ink-soft',
                                    )}
                                >
                                    {lesson.completed ? (
                                        <CheckCircle size={16} weight="fill" aria-hidden="true" />
                                    ) : (
                                        <LockKey size={16} aria-hidden="true" />
                                    )}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="eyebrow block">
                                        {lesson.completed ? 'Course complete' : 'Up next is locked'}
                                    </span>
                                    <span className="mt-0.5 block text-[12.5px] leading-snug text-ink-muted">
                                        {lesson.completed
                                            ? 'You have reached the end of this course.'
                                            : 'Pass the lesson check to open the next lesson.'}
                                    </span>
                                </span>
                            </div>
                        )}
                    </section>
                </div>

                <aside
                    id="tutor"
                    className="min-w-0 scroll-mt-20 xl:sticky xl:top-[72px] xl:col-start-2 xl:row-span-2 xl:row-start-1"
                >
                    <TutorPanel
                        url={routes.student.lessonTutor(lesson.id)}
                        lessonTitle={lesson.title}
                        className="xl:h-[calc(100dvh-88px)] xl:min-h-0"
                    />
                </aside>
            </div>

            <DocumentViewer material={viewing} onClose={() => setViewing(null)} />
            <LessonOutline
                open={outlineOpen}
                onClose={() => setOutlineOpen(false)}
                sections={sections}
                currentLessonId={lesson.id}
                courseTitle={lesson.course.title}
                courseUrl={routes.student.course(lesson.course.id)}
                progress={courseProgress}
            />
        </>
    );
}
