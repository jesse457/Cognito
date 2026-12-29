import { Link } from '@inertiajs/react';
import {
    Article,
    ArrowRight,
    CheckCircle,
    Circle,
    Exam,
    LockKey,
    PlayCircle,
} from '@phosphor-icons/react';
import Modal from '@/components/ui/Modal';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { StudentLessonRow as LessonRow, StudentSectionView as SectionRow } from '@/types';

const LESSON_ICONS: Record<string, typeof PlayCircle> = {
    video: PlayCircle,
    article: Article,
    quiz: Exam,
};

interface LessonOutlineProps {
    open: boolean;
    onClose: () => void;
    sections: SectionRow[];
    currentLessonId: number;
    courseTitle: string;
    courseUrl: string;
    progress: { completed: number; total: number; percent: number };
}

/**
 * A drawer that lists the sections and lessons in a course.
 *
 * The drawer shows course progress and, for each lesson, whether it is the
 * current lesson, completed, available, or locked. Available lessons link
 * to the lesson page.
 *
 * @param props - Drawer state, course sections, and progress.
 * @param props.open - Whether the drawer is open.
 * @param props.onClose - Called when the drawer closes.
 * @param props.sections - The course sections and their lessons.
 * @param props.currentLessonId - The identifier of the lesson currently open.
 * @param props.courseTitle - The course title shown in the drawer header.
 * @param props.courseUrl - The URL that the course outline link points to.
 * @param props.progress - Course progress counts and percentage.
 * @param props.progress.completed - The number of completed lessons.
 * @param props.progress.total - The total number of lessons.
 * @param props.progress.percent - The completion percentage, from 0 to 100.
 * @returns The drawer element in a portal, or null when closed.
 */
export default function LessonOutline({
    open,
    onClose,
    sections,
    currentLessonId,
    courseTitle,
    courseUrl,
    progress,
}: LessonOutlineProps) {
    return (

        <Modal
            open={open}
            title={courseTitle}
            description="Course contents"
            onClose={onClose}
            placement="left"
            size="sm"
            bodyClassName="px-3 py-4"
            footer={
                <Link
                    href={courseUrl}
                    className="btn btn-outline w-full justify-between"
                >
                    Open course outline
                    <ArrowRight size={14} aria-hidden="true" />
                </Link>
            }
        >
            <div className="px-2">
            <div className="border-b border-line pb-3.5">
                    <div className="flex items-baseline justify-between gap-3">
                        <p className="text-[12px] font-medium text-ink">Course progress</p>
                        <p className="text-[12px] tabular-nums text-ink-muted">
                            {progress.completed} / {progress.total}
                        </p>
                    </div>
                    <div
                        className="mt-2 h-1.5 overflow-hidden rounded-full bg-surface-sunken"
                        role="progressbar"
                        aria-label="Course completion"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={progress.percent}
                    >
                        <div className="h-full rounded-full bg-brand" style={{ width: `${progress.percent}%` }} />
                    </div>
                    <p className="meta mt-1.5">{progress.percent}% complete</p>
                </div>

                <div className="pt-1">
                    {sections.length === 0 ? (
                        <p className="px-2 py-6 text-center text-[12.5px] text-ink-muted">
                            No lessons are published in this course yet.
                        </p>
                    ) : (
                        <ol className="flex flex-col gap-5">
                            {sections.map((section, index) => {
                                const completed = section.lessons.filter((lesson) => lesson.completed).length;

                                return (
                                    <li key={section.id}>
                                        <div className="flex items-start justify-between gap-3 px-2">
                                            <div className="min-w-0">
                                                <p className="eyebrow">Section {index + 1}</p>
                                                <h3 className="mt-0.5 text-[13px] leading-snug font-semibold text-ink">
                                                    {section.title}
                                                </h3>
                                            </div>
                                            <span className="shrink-0 text-[11px] tabular-nums text-ink-soft">
                                                {completed}/{section.lessons.length}
                                            </span>
                                        </div>

                                        <ol className="mt-2 flex flex-col gap-1">
                                            {section.lessons.map((lesson: LessonRow) => {
                                                const Glyph = LESSON_ICONS[lesson.type] ?? Article;
                                                const current = lesson.id === currentLessonId;
                                                const content = (
                                                    <>
                                                        <span
                                                            className={cn(
                                                                'flex h-7 w-7 shrink-0 items-center justify-center rounded-md',
                                                                current
                                                                    ? 'bg-brand text-brand-ink'
                                                                    : lesson.completed
                                                                      ? 'bg-live-soft text-live'
                                                                      : lesson.unlocked
                                                                        ? 'bg-surface-sunken text-ink-muted'
                                                                        : 'bg-surface-sunken text-ink-soft',
                                                            )}
                                                        >
                                                            <Glyph size={13} aria-hidden="true" />
                                                        </span>
                                                        <span className="min-w-0 flex-1">
                                                            <span
                                                                className={cn(
                                                                    'block text-[12.5px] leading-snug font-medium',
                                                                    current ? 'text-brand' : 'text-ink',
                                                                )}
                                                            >
                                                                {lesson.title}
                                                            </span>
                                                            <span className="mt-0.5 block text-[11px] text-ink-soft">
                                                                {lesson.type_label}
                                                                {lesson.duration_minutes ? ` · ${lesson.duration_minutes} min` : ''}
                                                            </span>
                                                        </span>
                                                        {current ? (
                                                            <span className="chip chip-brand shrink-0">Now</span>
                                                        ) : lesson.completed ? (
                                                            <CheckCircle
                                                                size={15}
                                                                weight="fill"
                                                                className="shrink-0 text-live"
                                                                aria-label="Completed"
                                                            />
                                                        ) : lesson.unlocked ? (
                                                            <Circle
                                                                size={14}
                                                                className="shrink-0 text-brand"
                                                                aria-label="Available"
                                                            />
                                                        ) : (
                                                            <LockKey
                                                                size={14}
                                                                className="shrink-0 text-ink-soft"
                                                                aria-label="Locked"
                                                            />
                                                        )}
                                                    </>
                                                );

                                                if (lesson.unlocked && !current) {
                                                    return (
                                                        <li key={lesson.id}>
                                                            <Link
                                                                href={routes.student.lesson(lesson.id)}
                                                                onClick={onClose}
                                                                className="flex items-center gap-2.5 rounded-lg px-2 py-2 transition hover:bg-surface-sunken"
                                                            >
                                                                {content}
                                                            </Link>
                                                        </li>
                                                    );
                                                }

                                                return (
                                                    <li
                                                        key={lesson.id}
                                                        aria-current={current ? 'page' : undefined}
                                                        className={cn(
                                                            'flex items-center gap-2.5 rounded-lg px-2 py-2',
                                                            current && 'bg-brand-soft/70',
                                                            !lesson.unlocked && !current && 'opacity-60',
                                                        )}
                                                    >
                                                        {content}
                                                    </li>
                                                );
                                            })}
                                        </ol>
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                </div>
            </div>
        </Modal>
    );
}
