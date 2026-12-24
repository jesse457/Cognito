import { Head, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowsIn,
    ArrowsOut,
    DotsSixVertical,
    BookOpenText,
    CaretDown,
    CaretRight,
    Check,
    Clock,
    Eye,
    FilePdf,
    FloppyDisk,
    PencilSimple,
    PlayCircle,
    SidebarSimple,
    Plus,
    Sparkle,
    Trash,
    X,
} from '@phosphor-icons/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import RichMarkdownEditor from '@/components/editor/RichMarkdownEditor';
import SectionQuestionsPanel from '@/components/editor/SectionQuestionsPanel';
import Markdown from '@/components/learning/Markdown';
import Button from '@/components/ui/Button';
import ConfirmDialog from '@/components/ui/ConfirmDialog';
import type { ConfirmRequest } from '@/components/ui/ConfirmDialog';
import EmptyState from '@/components/ui/EmptyState';
import Select from '@/components/ui/Select';
import { postForm } from '@/lib/http';
import BackLink from '@/components/ui/BackLink';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

/**
 * A lesson in the course being edited.
 *
 * @property id - The lesson ID.
 * @property title - The lesson title.
 * @property type - The lesson type value.
 * @property type_label - The lesson type shown to the user.
 * @property status - The lesson status value.
 * @property status_label - The lesson status shown to the user.
 * @property content - The lesson text, or null if there is none.
 * @property video_url - The lesson video URL, or null if there is none.
 * @property duration_minutes - The lesson duration in minutes, or null if not set.
 * @property position - The lesson position within its section.
 * @property materials_count - The number of files attached to the lesson.
 * @property assessment - The lesson check, or null if there is none.
 */
interface Lesson {
    id: number;
    title: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    content: string | null;
    video_url: string | null;
    duration_minutes: number | null;
    position: number;
    materials_count: number;
    assessment: {
        id: number;
        title: string;
        source: string;
        pass_percent: number;
        questions_count: number;
        questions: Array<{
            type: string;
            prompt: string;
            options: string[];
            correct_index: number | null;
            concept: string;
            explanation: string | null;
            model_answer: string | null;
            key_points: string[];
        }>;
    } | null;
}

/**
 * A section in the course being edited.
 *
 * @property id - The section ID.
 * @property title - The section title.
 * @property description - The section description, or null if there is none.
 * @property position - The section position within the course.
 * @property lessons - Lessons in the section, in order.
 */
interface Section {
    id: number;
    title: string;
    description: string | null;
    position: number;
    lessons: Lesson[];
}

/**
 * A file attached to the course or to a lesson.
 *
 * @property id - The file ID.
 * @property title - The file title.
 * @property lesson_id - The lesson ID the file is attached to, or null for a course file.
 * @property lesson_title - The title of the lesson the file is attached to.
 * @property mime_type - The file MIME type.
 * @property size_label - The file size formatted for display.
 * @property url - The file URL.
 */
interface Material {
    id: number;
    title: string;
    lesson_id: number | null;
    lesson_title: string | null;
    mime_type: string;
    size_label: string;
    url: string;
}

/**
 * Unsaved lesson fields held in the editor.
 *
 * @property title - The lesson title.
 * @property type - The lesson type value.
 * @property status - The lesson status value.
 * @property content - The lesson text.
 * @property video_url - The lesson video URL.
 * @property duration_minutes - The lesson duration in minutes, as text.
 */
interface LessonDraft {
    title: string;
    type: string;
    status: string;
    content: string;
    video_url: string;
    duration_minutes: string;
}

/**
 * Props for the course editor page.
 *
 * @property course - The course being edited.
 * @property sections - Course sections with their lessons.
 * @property materials - Files attached to the course or its lessons.
 * @property lessonTypes - Lesson type options for the lesson form.
 * @property lessonStatuses - Lesson status options for the lesson form.
 */
interface CourseEditorProps {
    course: {
        id: number;
        title: string;
        description: string | null;
        status: string | null;
        status_label: string | null;
        is_private: boolean;
    };
    sections: Section[];
    materials: Material[];
    lessonTypes: Array<{ value: string; label: string }>;
    lessonStatuses: Array<{ value: string; label: string }>;
}

/**
 * Returns the editable draft fields for a lesson.
 *
 * @param lesson - The lesson to create a draft from.
 * @returns The lesson draft.
 */
function draftOf(lesson: Lesson): LessonDraft {
    return {
        title: lesson.title,
        type: lesson.type,
        status: lesson.status,
        content: lesson.content ?? '',
        video_url: lesson.video_url ?? '',
        duration_minutes: lesson.duration_minutes === null ? '' : String(lesson.duration_minutes),
    };
}

/**
 * The course editor page.
 *
 * The instructor writes the course on this page. Sections contain
 * lessons in order. Lessons open in tabs, and each tab keeps its unsaved
 * draft while the instructor works on other lessons. The outline is
 * visible on desktop screens and can be hidden on mobile screens.
 *
 * @param props.course - The course being edited.
 * @param props.sections - Course sections with their lessons.
 * @param props.materials - Files attached to the course or its lessons.
 * @param props.lessonTypes - Lesson type options for the lesson form.
 * @param props.lessonStatuses - Lesson status options for the lesson form.
 * @returns The course editor page.
 */
export default function CourseEditor(props: CourseEditorProps) {
    const { course, sections, materials, lessonTypes, lessonStatuses } = props;
    const flat = useMemo(
        () => sections.flatMap((section) => section.lessons.map((lesson) => ({ lesson, section }))),
        [sections],
    );
    const byId = useMemo(() => new Map(flat.map(({ lesson }) => [lesson.id, lesson])), [flat]);

    const [drafts, setDrafts] = useState<Record<number, LessonDraft>>(() =>
        Object.fromEntries(flat.map(({ lesson }) => [lesson.id, draftOf(lesson)])),
    );
    const [baselines, setBaselines] = useState<Record<number, LessonDraft>>(() =>
        Object.fromEntries(flat.map(({ lesson }) => [lesson.id, draftOf(lesson)])),
    );
    const [openTabs, setOpenTabs] = useState<number[]>(() => (flat.length > 0 ? [flat[0].lesson.id] : []));
    const [activeId, setActiveId] = useState<number | null>(flat.length > 0 ? flat[0].lesson.id : null);
    const [preview, setPreview] = useState(false);
    const [questionsSection, setQuestionsSection] = useState<Section | null>(null);
    const [outlineVisible, setOutlineVisible] = useState<boolean>(() => {
        try {
            return localStorage.getItem('cognita:editor-outline') !== '0';
        } catch {
            return true;
        }
    });

    useEffect(() => {
        try {
            localStorage.setItem('cognita:editor-outline', outlineVisible ? '1' : '0');
        } catch {
            // Storage may be unavailable in a private browsing window. The toggle still applies for this visit.
        }
    }, [outlineVisible]);

    function closeOutlineOnMobile(): void {
        if (window.innerWidth < 1024) {
            setOutlineVisible(false);
        }
    }
    const [confirm, setConfirm] = useState<ConfirmRequest | null>(null);
    const [newSectionTitle, setNewSectionTitle] = useState('');
    const [editingSection, setEditingSection] = useState<number | null>(null);
    const [sectionTitleDraft, setSectionTitleDraft] = useState('');
    const [saving, setSaving] = useState(false);
    const [collapsed, setCollapsed] = useState<Record<number, boolean>>({});
    const [dragLesson, setDragLesson] = useState<{ id: number; sectionId: number } | null>(null);
    const [dropLessonId, setDropLessonId] = useState<number | null>(null);
    const [dragSectionId, setDragSectionId] = useState<number | null>(null);
    const [armedSectionId, setArmedSectionId] = useState<number | null>(null);
    const [dropSectionId, setDropSectionId] = useState<number | null>(null);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const editorRegionRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const sync = (): void => setIsFullscreen(document.fullscreenElement !== null);
        document.addEventListener('fullscreenchange', sync);
        return () => document.removeEventListener('fullscreenchange', sync);
    }, []);

    function toggleFullscreen(): void {
        if (document.fullscreenElement !== null) {
            void document.exitFullscreen();
            return;
        }

        void editorRegionRef.current?.requestFullscreen();
    }

    function persistReorder(payload: { sections?: number[]; lessons?: Record<number, number[]> }): void {
        router.post(routes.instructor.courseReorder(course.id), payload, { preserveScroll: true });
    }

    function dropLessonOn(section: Section, targetId: number | null): void {
        if (dragLesson === null || dragLesson.sectionId !== section.id) {
            return;
        }

        const ids = section.lessons.map((lesson) => lesson.id).filter((id) => id !== dragLesson.id);
        const at = targetId === null ? ids.length : ids.indexOf(targetId);
        ids.splice(at < 0 ? ids.length : at, 0, dragLesson.id);
        persistReorder({ lessons: { [section.id]: ids } });
    }

    function dropSectionOn(targetId: number): void {
        if (dragSectionId === null || dragSectionId === targetId) {
            return;
        }

        const ids = sections.map((section) => section.id).filter((id) => id !== dragSectionId);
        const at = ids.indexOf(targetId);
        ids.splice(at < 0 ? ids.length : at, 0, dragSectionId);
        persistReorder({ sections: ids });
    }

    const courseForm = useForm({
        title: course.title,
        description: course.description ?? '',
        status: course.status ?? 'draft',
        is_private: course.is_private,
    });

    // Lessons added or deleted in the forms below are synced into the drafts.
    const propsRef = useRef(props);
    propsRef.current = props;

    useEffect(() => {
        setDrafts((current) => {
            const next = { ...current };
            let changed = false;

            for (const { lesson } of flat) {
                if (next[lesson.id] === undefined) {
                    next[lesson.id] = draftOf(lesson);
                    changed = true;
                }
            }

            return changed ? next : current;
        });
        setBaselines((current) => {
            const next = { ...current };
            let changed = false;

            for (const { lesson } of flat) {
                if (next[lesson.id] === undefined) {
                    next[lesson.id] = draftOf(lesson);
                    changed = true;
                }
            }

            return changed ? next : current;
        });
    }, [flat]);

    const activeLesson = activeId === null ? null : (byId.get(activeId) ?? null);
    const activeDraft = activeId === null ? null : (drafts[activeId] ?? null);
    const isDirty = (id: number): boolean =>
        JSON.stringify(drafts[id] ?? null) !== JSON.stringify(baselines[id] ?? null);

    function openLesson(id: number): void {
        const owner = sections.find((section) => section.lessons.some((lesson) => lesson.id === id));

        if (owner !== undefined) {
            setCollapsed((current) => ({ ...current, [owner.id]: false }));
        }

        setOpenTabs((tabs) => (tabs.includes(id) ? tabs : [...tabs, id]));
        setActiveId(id);
        closeOutlineOnMobile();
    }

    function closeTab(id: number): void {
        const remaining = openTabs.filter((tab) => tab !== id);
        setOpenTabs(remaining);

        if (activeId === id) {
            setActiveId(remaining.length > 0 ? remaining[remaining.length - 1] : null);
        }
    }

    function updateDraft(id: number, patch: Partial<LessonDraft>): void {
        setDrafts((current) => ({ ...current, [id]: { ...current[id], ...patch } }));
    }

    function saveLesson(id: number): void {
        const draft = drafts[id];

        if (draft === undefined) {
            return;
        }

        setSaving(true);
        router.patch(
            routes.instructor.lesson(id),
            {
                title: draft.title,
                type: draft.type,
                status: draft.status,
                content: draft.content.trim() === '' ? null : draft.content,
                video_url: draft.video_url.trim() === '' ? null : draft.video_url.trim(),
                duration_minutes: draft.duration_minutes === '' ? null : Number(draft.duration_minutes),
            },
            {
                preserveScroll: true,
                onSuccess: () => setBaselines((current) => ({ ...current, [id]: draft })),
                onFinish: () => setSaving(false),
            },
        );
    }

    async function uploadEditorImage(file: File): Promise<string> {
        if (activeId === null) {
            throw new Error('Open a lesson first.');
        }

        const form = new FormData();
        form.append('document', file);

        const result = await postForm<{ id: number }>(
            routes.instructor.editorImage(course.id, activeId),
            form,
        );

        return routes.courseMaterial(result.id);
    }

    function addSection(event: FormEvent): void {
        event.preventDefault();

        if (newSectionTitle.trim() === '') {
            return;
        }

        router.post(
            routes.instructor.courseSections(course.id),
            { title: newSectionTitle.trim() },
            { preserveScroll: true, onSuccess: () => setNewSectionTitle('') },
        );
    }

    function addLesson(section: Section, type: string): void {
        router.post(
            routes.instructor.sectionLessons(section.id),
            { title: 'Untitled lesson', type, status: 'draft', content: '', duration_minutes: 5 },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const nextSections = (page.props.sections ?? []) as Section[];
                    const ids = nextSections.flatMap((item) => item.lessons.map((lesson) => lesson.id));
                    const known = new Set(Object.keys(drafts).map(Number));
                    const created = ids.filter((id) => !known.has(id)).sort((a, b) => b - a)[0];

                    if (created !== undefined) {
                        setOpenTabs((tabs) => [...tabs, created]);
                        setActiveId(created);
                        closeOutlineOnMobile();
                    }
                },
            },
        );
    }

    function renameSection(section: Section): void {
        const title = sectionTitleDraft.trim();
        setEditingSection(null);

        if (title === '' || title === section.title) {
            return;
        }

        router.patch(routes.instructor.section(section.id), { title }, { preserveScroll: true });
    }

    function askDeleteLesson(lesson: Lesson): void {
        setConfirm({
            title: `Delete “${lesson.title}”?`,
            description: 'The lesson and its files are removed from the course.',
            confirmLabel: 'Delete lesson',
            tone: 'danger',
            onConfirm: () => {
                setConfirm(null);
                closeTab(lesson.id);
                router.delete(routes.instructor.lesson(lesson.id), { preserveScroll: true });
            },
        });
    }

    function askDeleteSection(section: Section): void {
        setConfirm({
            title: `Delete section “${section.title}”?`,
            description: 'The section and every lesson in it are removed.',
            confirmLabel: 'Delete section',
            tone: 'danger',
            onConfirm: () => {
                setConfirm(null);
                router.delete(routes.instructor.section(section.id), { preserveScroll: true });
            },
        });
    }

    const activeMaterials = activeId === null ? [] : materials.filter((material) => material.lesson_id === activeId);

    const outline = (
        <div className="flex flex-col gap-4">
            {sections.length === 0 ? (
                <p className="text-[13px] leading-relaxed text-ink-muted">
                    No sections yet. Add your first section below. Lessons go inside sections, in order.
                </p>
            ) : (
                sections.map((section) => (
                    <div
                        key={section.id}
                        onDragOver={(event) => {
                            if (dragSectionId !== null && dragSectionId !== section.id) {
                                event.preventDefault();
                                setDropSectionId(section.id);
                            }
                        }}
                        onDrop={(event) => {
                            event.preventDefault();
                            dropSectionOn(section.id);
                            setDragSectionId(null);
                            setDropSectionId(null);
                        }}
                    >
                        <div
                            className={cn(
                                'group flex items-center gap-1 rounded-md px-0.5',
                                dropSectionId === section.id && dragSectionId !== section.id && 'bg-brand-soft',
                            )}
                            draggable={armedSectionId === section.id}
                            onDragStart={(event) => {
                                event.dataTransfer.setData('text/plain', String(section.id));
                                event.dataTransfer.effectAllowed = 'move';
                                setDragSectionId(section.id);
                            }}
                            onDragEnd={() => {
                                setDragSectionId(null);
                                setDropSectionId(null);
                                setArmedSectionId(null);
                            }}
                        >
                            <button
                                type="button"
                                aria-label={`${collapsed[section.id] ? 'Expand' : 'Collapse'} ${section.title}`}
                                aria-expanded={!collapsed[section.id]}
                                onClick={() => setCollapsed((current) => ({ ...current, [section.id]: !current[section.id] }))}
                                className="rounded p-0.5 text-ink-soft transition hover:text-ink"
                            >
                                {collapsed[section.id] ? (
                                    <CaretRight size={13} aria-hidden="true" />
                                ) : (
                                    <CaretDown size={13} aria-hidden="true" />
                                )}
                            </button>
                            <span
                                role="presentation"
                                title="Drag to reorder section"
                                className="cursor-grab rounded p-0.5 text-ink-soft/60 active:cursor-grabbing"
                                onMouseDown={() => setArmedSectionId(section.id)}
                            >
                                <DotsSixVertical size={13} aria-hidden="true" />
                            </span>
                            {editingSection === section.id ? (
                                <input
                                    autoFocus
                                    value={sectionTitleDraft}
                                    onChange={(event) => setSectionTitleDraft(event.target.value)}
                                    onBlur={() => renameSection(section)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            renameSection(section);
                                        }
                                    }}
                                    className="input h-8 min-w-0 flex-1 text-[13px]"
                                    aria-label="Section title"
                                />
                            ) : (
                                <>
                                    <h3 className="min-w-0 flex-1 truncate text-[13px] font-semibold text-ink">
                                        {section.title}
                                    </h3>
                                    <button
                                        type="button"
                                        aria-label={`Questions for ${section.title}`}
                                        title="AI questions for this section"
                                        className="rounded p-1 text-brand transition hover:bg-brand-soft"
                                        onClick={() => setQuestionsSection(section)}
                                    >
                                        <Sparkle size={14} aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        aria-label={`Rename ${section.title}`}
                                        className="rounded p-1 text-ink-soft opacity-0 transition group-hover:opacity-100 hover:text-ink"
                                        onClick={() => {
                                            setEditingSection(section.id);
                                            setSectionTitleDraft(section.title);
                                        }}
                                    >
                                        <PencilSimple size={13} aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        aria-label={`Delete ${section.title}`}
                                        className="rounded p-1 text-ink-soft opacity-0 transition group-hover:opacity-100 hover:text-red-600"
                                        onClick={() => askDeleteSection(section)}
                                    >
                                        <Trash size={13} aria-hidden="true" />
                                    </button>
                                </>
                            )}
                        </div>

                        {!collapsed[section.id] ? (
                            <>
                        <ul
                            className="mt-1.5 flex flex-col"
                            onDragOver={(event) => {
                                if (dragLesson !== null && dragLesson.sectionId === section.id) {
                                    event.preventDefault();
                                    const target = (event.target as HTMLElement).closest('[data-lesson-id]');
                                    setDropLessonId(target === null ? null : Number(target.getAttribute('data-lesson-id')));
                                }
                            }}
                            onDrop={(event) => {
                                event.preventDefault();
                                dropLessonOn(section, dropLessonId);
                                setDragLesson(null);
                                setDropLessonId(null);
                            }}
                            onDragLeave={() => setDropLessonId(null)}
                        >
                            {section.lessons.map((lesson) => (
                                <li key={lesson.id} data-lesson-id={lesson.id}>
                                    <button
                                        type="button"
                                        draggable
                                        onDragStart={(event) => {
                                            event.dataTransfer.setData('text/plain', String(lesson.id));
                                            event.dataTransfer.effectAllowed = 'move';
                                            setDragLesson({ id: lesson.id, sectionId: section.id });
                                        }}
                                        onDragEnd={() => {
                                            setDragLesson(null);
                                            setDropLessonId(null);
                                        }}
                                        onClick={() => openLesson(lesson.id)}
                                        aria-current={activeId === lesson.id ? 'true' : undefined}
                                        className={cn(
                                            'flex w-full cursor-grab items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-[13px] transition active:cursor-grabbing',
                                            activeId === lesson.id
                                                ? 'bg-brand-soft font-medium text-brand'
                                                : 'text-ink-muted hover:bg-surface-sunken hover:text-ink',
                                            dropLessonId === lesson.id && dragLesson?.id !== lesson.id && 'ring-2 ring-brand/60',
                                            dragLesson?.id === lesson.id && 'opacity-40',
                                        )}
                                    >
                                        {lesson.type === 'video' ? (
                                            <PlayCircle size={15} className="shrink-0" aria-hidden="true" />
                                        ) : (
                                            <BookOpenText size={15} className="shrink-0" aria-hidden="true" />
                                        )}
                                        <span className="min-w-0 flex-1 truncate">{lesson.title}</span>
                                        {isDirty(lesson.id) ? (
                                            <span className="size-1.5 shrink-0 rounded-full bg-brand" aria-label="Unsaved changes" />
                                        ) : (
                                            <span className={cn('size-1.5 shrink-0 rounded-full', lesson.status === 'published' ? 'bg-live' : 'bg-line-strong')} aria-hidden="true" />
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-1.5 flex gap-1 pl-2.5">
                            {lessonTypes.map((type) => (
                                <button
                                    key={type.value}
                                    type="button"
                                    onClick={() => addLesson(section, type.value)}
                                    className="rounded-md px-1.5 py-1 text-[11.5px] font-medium text-ink-soft transition hover:bg-surface-sunken hover:text-ink"
                                >
                                    + {type.label}
                                </button>
                            ))}
                        </div>
                            </>
                        ) : null}
                    </div>
                ))
            )}

            <form onSubmit={addSection} className="flex gap-2 border-t border-line pt-3">
                <input
                    value={newSectionTitle}
                    onChange={(event) => setNewSectionTitle(event.target.value)}
                    placeholder="New section title"
                    className="input h-9 min-w-0 flex-1 text-[13px]"
                    aria-label="New section title"
                />
                <Button type="submit" variant="outline" className="shrink-0">
                    <Plus size={14} weight="bold" aria-hidden="true" />
                    Section
                </Button>
            </form>
        </div>
    );

    return (
        <>
            <Head title={`Edit · ${course.title}`} />

            <header className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-3">
                    <BackLink
                        fallback={routes.instructor.courses}
                        className="flex items-center gap-1.5 text-[13px] font-medium text-ink-muted transition hover:text-ink"
                    >
                        <ArrowLeft size={15} aria-hidden="true" />
                        All courses
                    </BackLink>
                    <span className="chip chip-neutral">{course.status_label}</span>

                    <div className="ml-auto flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setOutlineVisible((visible) => !visible)}
                            aria-pressed={outlineVisible}
                            aria-expanded={outlineVisible}
                            title={outlineVisible ? 'Hide outline' : 'Show outline'}
                            aria-label={outlineVisible ? 'Hide outline' : 'Show outline'}
                            className="btn btn-outline btn-sm"
                        >
                            <SidebarSimple size={15} aria-hidden="true" />
                            <span className="hidden sm:inline">Outline</span>
                        </button>
                        <button
                            type="button"
                            onClick={toggleFullscreen}
                            aria-pressed={isFullscreen}
                            title={isFullscreen ? 'Exit full screen' : 'Maximize editor'}
                            aria-label={isFullscreen ? 'Exit full screen' : 'Maximize editor'}
                            className="btn btn-outline btn-sm"
                        >
                            {isFullscreen ? (
                                <ArrowsIn size={15} aria-hidden="true" />
                            ) : (
                                <ArrowsOut size={15} aria-hidden="true" />
                            )}
                        </button>
                        <Button
                            variant="primary"
                            loading={courseForm.processing}
                            onClick={() => courseForm.patch(routes.instructor.course(course.id), { preserveScroll: true })}
                        >
                            <Check size={15} weight="bold" aria-hidden="true" />
                            Save course
                        </Button>
                    </div>
                </div>

                <div className="flex flex-col gap-2">
                    <input
                        value={courseForm.data.title}
                        onChange={(event) => courseForm.setData('title', event.target.value)}
                        placeholder="Course title"
                        aria-label="Course title"
                        className="w-full bg-transparent text-[26px] leading-tight font-bold tracking-[-0.02em] text-ink outline-none placeholder:text-ink-soft/60 sm:text-[30px]"
                    />
                    {courseForm.errors.title ? <p className="text-[13px] text-red-600">{courseForm.errors.title}</p> : null}
                    <textarea
                        value={courseForm.data.description}
                        onChange={(event) => courseForm.setData('description', event.target.value)}
                        placeholder="Write one or two sentences on what students will learn. This is shown in the library."
                        aria-label="Course description"
                        rows={2}
                        className="w-full resize-none bg-transparent text-[14.5px] leading-relaxed text-ink-muted outline-none placeholder:text-ink-soft/70"
                    />
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="w-[170px]">
                            <Select
                                value={courseForm.data.status}
                                ariaLabel="Course status"
                                onChange={(next) => courseForm.setData('status', next)}
                                options={[
                                    { value: 'draft', label: 'Draft (visible only to you)' },
                                    { value: 'published', label: 'Published' },
                                    { value: 'archived', label: 'Archived' },
                                ]}
                            />
                        </div>
                        <label className="flex cursor-pointer items-center gap-2 text-[13px] text-ink-muted">
                            <input
                                type="checkbox"
                                checked={courseForm.data.is_private}
                                onChange={(event) => courseForm.setData('is_private', event.target.checked)}
                                className="size-4 rounded border-line-strong accent-brand"
                            />
                            Private (only classes you invite can open this course)
                        </label>
                    </div>
                </div>
            </header>

            {outlineVisible ? (
                <section className="card p-4 lg:hidden" aria-label="Course outline">
                    {outline}
                </section>
            ) : null}

            <div ref={editorRegionRef} className="editor-maximize-region flex items-start gap-5">
                {outlineVisible ? (
                    <aside className="sticky top-20 hidden w-[260px] shrink-0 lg:block" aria-label="Course outline">
                        {outline}
                    </aside>
                ) : null}

                <main className="min-w-0 flex-1">
                    {flat.length === 0 ? (
                        <div className="card">
                            <EmptyState
                                title="This course has no content yet"
                                body="Add a section from the outline, then add a lesson inside it. Open a lesson here to write it. Each lesson opens in its own tab."
                            />
                        </div>
                    ) : (
                        <>
                            <div
                                className="flex items-end gap-1 overflow-x-auto border-b border-line"
                                role="tablist"
                                aria-label="Open lessons"
                            >
                                {openTabs.map((id) => {
                                    const lesson = byId.get(id);

                                    if (lesson === undefined) {
                                        return null;
                                    }

                                    return (
                                        <div
                                            key={id}
                                            className={cn(
                                                'group flex shrink-0 items-center gap-1.5 rounded-t-lg border border-b-0 px-3 py-2 text-[13px]',
                                                activeId === id
                                                    ? 'border-line bg-surface font-medium text-ink'
                                                    : 'border-transparent text-ink-muted hover:text-ink',
                                            )}
                                        >
                                            <button
                                                type="button"
                                                role="tab"
                                                aria-selected={activeId === id}
                                                onClick={() => setActiveId(id)}
                                                className="flex max-w-[180px] items-center gap-1.5"
                                            >
                                                <span className="truncate">{lesson.title}</span>
                                                {isDirty(id) ? (
                                                    <span className="size-1.5 shrink-0 rounded-full bg-brand" aria-label="Unsaved changes" />
                                                ) : null}
                                            </button>
                                            <button
                                                type="button"
                                                aria-label={`Close ${lesson.title}`}
                                                onClick={() => closeTab(id)}
                                                className="rounded p-0.5 text-ink-soft opacity-0 transition group-hover:opacity-100 hover:text-ink"
                                            >
                                                <X size={12} aria-hidden="true" />
                                            </button>
                                        </div>
                                    );
                                })}

                                <div className="ml-auto flex shrink-0 items-center gap-1 pb-1.5 pl-3">
                                    <button
                                        type="button"
                                        onClick={() => setPreview(false)}
                                        aria-pressed={!preview}
                                        className={cn('btn btn-sm', preview ? 'btn-quiet' : 'btn-tonal')}
                                    >
                                        <PencilSimple size={14} aria-hidden="true" />
                                        Write
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setPreview(true)}
                                        aria-pressed={preview}
                                        className={cn('btn btn-sm', preview ? 'btn-tonal' : 'btn-quiet')}
                                    >
                                        <Eye size={14} aria-hidden="true" />
                                        Student view
                                    </button>
                                </div>
                            </div>

                            {activeLesson === null || activeDraft === null ? (
                                <div className="card rounded-tl-none">
                                    <EmptyState
                                        title="No lesson open"
                                        body="Pick a lesson from the outline to start writing."
                                    />
                                </div>
                            ) : (
                                <div className="card rounded-tl-none p-4 sm:p-5">
                                    <div className="flex flex-col gap-3">
                                        <input
                                            value={activeDraft.title}
                                            onChange={(event) => updateDraft(activeLesson.id, { title: event.target.value })}
                                            placeholder="Lesson title"
                                            aria-label="Lesson title"
                                            className="w-full bg-transparent text-[20px] font-semibold tracking-[-0.01em] text-ink outline-none placeholder:text-ink-soft/60"
                                        />

                                        <div className="flex flex-wrap items-center gap-2.5">
                                            <div className="w-[150px]">
                                                <Select
                                                    value={activeDraft.type}
                                                    ariaLabel="Lesson type"
                                                    onChange={(next) => updateDraft(activeLesson.id, { type: next })}
                                                    options={lessonTypes}
                                                />
                                            </div>
                                            <div className="w-[140px]">
                                                <Select
                                                    value={activeDraft.status}
                                                    ariaLabel="Lesson status"
                                                    onChange={(next) => updateDraft(activeLesson.id, { status: next })}
                                                    options={lessonStatuses.map((status) => ({
                                                        value: status.value,
                                                        label: status.value === 'published' ? 'Published' : 'Draft',
                                                    }))}
                                                />
                                            </div>
                                            <label className="flex items-center gap-1.5 text-[12.5px] text-ink-muted">
                                                <Clock size={14} aria-hidden="true" />
                                                <input
                                                    value={activeDraft.duration_minutes}
                                                    onChange={(event) => updateDraft(activeLesson.id, { duration_minutes: event.target.value.replace(/[^0-9]/g, '') })}
                                                    placeholder="5"
                                                    inputMode="numeric"
                                                    className="input h-8 w-[58px] text-center text-[13px]"
                                                    aria-label="Duration in minutes"
                                                />
                                                min
                                            </label>

                                            <div className="ml-auto flex items-center gap-2">
                                                <Button
                                                    variant="primary"
                                                    loading={saving}
                                                    disabled={!isDirty(activeLesson.id)}
                                                    onClick={() => saveLesson(activeLesson.id)}
                                                >
                                                    <FloppyDisk size={15} aria-hidden="true" />
                                                    {saving ? 'Saving…' : isDirty(activeLesson.id) ? 'Save lesson' : 'Saved'}
                                                </Button>
                                                <button
                                                    type="button"
                                                    aria-label={`Delete ${activeLesson.title}`}
                                                    onClick={() => askDeleteLesson(activeLesson)}
                                                    className="flex size-9 items-center justify-center rounded-lg text-ink-soft transition hover:bg-red-50 hover:text-red-600"
                                                >
                                                    <Trash size={16} aria-hidden="true" />
                                                </button>
                                            </div>
                                        </div>

                                        {activeDraft.type === 'video' ? (
                                            <input
                                                value={activeDraft.video_url}
                                                onChange={(event) => updateDraft(activeLesson.id, { video_url: event.target.value })}
                                                placeholder="Video URL (YouTube, Vimeo or a direct file link)"
                                                aria-label="Video URL"
                                                className="input text-[13.5px]"
                                            />
                                        ) : null}

                                        {preview ? (
                                            <div className="rounded-xl border border-line bg-surface px-5 py-6 sm:px-7" aria-label="Student preview">
                                                {activeDraft.content.trim() === '' ? (
                                                    <p className="text-[15px] text-ink-muted">Nothing is written yet. Switch to Write to add content.</p>
                                                ) : (
                                                    <Markdown source={activeDraft.content} variant="lesson" />
                                                )}
                                            </div>
                                        ) : (
                                            <RichMarkdownEditor
                                                value={activeDraft.content}
                                                onChange={(markdown) => updateDraft(activeLesson.id, { content: markdown })}
                                                onImageUpload={uploadEditorImage}
                                                placeholder={
                                                    activeDraft.type === 'quiz'
                                                        ? 'Write the quiz prompt and any material students need…'
                                                        : 'Write this lesson with headings, lists, tables and images…'
                                                }
                                            />
                                        )}

                                        {activeLesson.assessment !== null && activeLesson.assessment.questions.length > 0 ? (
                                            <section aria-label="Quiz preview" className="overflow-hidden rounded-xl border border-line">
                                                <p className="border-b border-line bg-surface-sunken/60 px-4 py-2.5 text-[12px] font-semibold tracking-[0.06em] text-ink-soft uppercase">
                                                    Quiz preview · {activeLesson.assessment.pass_percent}% to pass
                                                </p>
                                                <ol className="flex flex-col divide-y divide-line">
                                                    {activeLesson.assessment.questions.map((question, qIndex) => (
                                                        <li key={qIndex} className="flex flex-col gap-2 px-4 py-3">
                                                            <p className="text-[13.5px] font-medium text-ink">
                                                                {qIndex + 1}. {question.prompt}
                                                            </p>
                                                            {question.type === 'essay' ? (
                                                                <>
                                                                    {question.model_answer ? (
                                                                        <p className="text-[13px] leading-relaxed text-ink-muted">
                                                                            <span className="font-medium text-ink">Model answer: </span>
                                                                            {question.model_answer}
                                                                        </p>
                                                                    ) : null}
                                                                    {question.key_points.length > 0 ? (
                                                                        <p className="flex flex-wrap gap-1.5">
                                                                            {question.key_points.map((point, pointIndex) => (
                                                                                <span key={pointIndex} className="chip chip-neutral">{point}</span>
                                                                            ))}
                                                                        </p>
                                                                    ) : null}
                                                                </>
                                                            ) : (
                                                                <ul className="flex flex-col gap-1">
                                                                    {question.options.map((option, optionIndex) => (
                                                                        <li
                                                                            key={optionIndex}
                                                                            className={cn(
                                                                                'flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px]',
                                                                                question.correct_index === optionIndex
                                                                                    ? 'bg-brand-soft font-medium text-brand'
                                                                                    : 'text-ink-muted',
                                                                            )}
                                                                        >
                                                                            {question.correct_index === optionIndex ? (
                                                                                <Check size={14} weight="bold" aria-hidden="true" />
                                                                            ) : (
                                                                                <span className="size-[14px] shrink-0" aria-hidden="true" />
                                                                            )}
                                                                            {option}
                                                                        </li>
                                                                    ))}
                                                                </ul>
                                                            )}
                                                            {question.explanation ? (
                                                                <p className="meta">{question.explanation}</p>
                                                            ) : null}
                                                        </li>
                                                    ))}
                                                </ol>
                                            </section>
                                        ) : null}

                                        <div className="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                                            <p className="text-[13px] text-ink-muted">
                                                {activeLesson.assessment === null
                                                    ? 'No check question yet.'
                                                    : `${pluralize(activeLesson.assessment.questions_count, 'question')} · ${activeLesson.assessment.pass_percent}% to pass`}
                                            </p>
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(routes.instructor.lessonAssessmentStore(activeLesson.id), {}, { preserveScroll: true })
                                                }
                                            >
                                                <Sparkle size={14} aria-hidden="true" />
                                                {activeLesson.assessment === null ? 'Generate questions' : 'Regenerate questions'}
                                            </Button>

                                            <label className="btn btn-outline ml-auto cursor-pointer">
                                                <FilePdf size={15} aria-hidden="true" />
                                                Add file
                                                <input
                                                    type="file"
                                                    className="hidden"
                                                    aria-label="Upload a lesson file"
                                                    onChange={(event) => {
                                                        const file = event.target.files?.[0];

                                                        if (file !== undefined) {
                                                            const form = new FormData();
                                                            form.append('lesson_id', String(activeLesson.id));
                                                            form.append('document', file);
                                                            router.post(routes.instructor.courseMaterials(course.id), form, {
                                                                forceFormData: true,
                                                                preserveScroll: true,
                                                            });
                                                        }

                                                        event.target.value = '';
                                                    }}
                                                />
                                            </label>
                                        </div>

                                        {activeMaterials.length > 0 ? (
                                            <ul className="flex flex-col divide-y divide-line rounded-xl border border-line">
                                                {activeMaterials.map((material) => (
                                                    <li key={material.id} className="flex items-center gap-3 px-3.5 py-2.5">
                                                        {material.mime_type.startsWith('image/') ? (
                                                            <a
                                                                href={material.url}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="h-10 w-10 shrink-0 overflow-hidden rounded-lg border border-line bg-surface-sunken"
                                                                aria-label={`Open ${material.title}`}
                                                            >
                                                                <img
                                                                    src={material.url}
                                                                    alt=""
                                                                    loading="lazy"
                                                                    className="h-full w-full object-cover"
                                                                />
                                                            </a>
                                                        ) : (
                                                            <span
                                                                className={cn(
                                                                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                                                                    material.mime_type === 'application/pdf'
                                                                        ? 'bg-danger-soft text-danger'
                                                                        : 'bg-surface-sunken text-brand',
                                                                )}
                                                                aria-hidden="true"
                                                            >
                                                                <FilePdf size={17} aria-hidden="true" />
                                                            </span>
                                                        )}
                                                        <a
                                                            href={material.url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="min-w-0 flex-1 truncate text-[13px] font-medium text-ink hover:text-brand"
                                                        >
                                                            {material.title}
                                                        </a>
                                                        <span className="meta shrink-0">{material.size_label}</span>
                                                        <button
                                                            type="button"
                                                            aria-label={`Remove ${material.title}`}
                                                            onClick={() =>
                                                                router.delete(
                                                                    routes.instructor.courseMaterial(course.id, material.id),
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                            className="rounded p-1 text-ink-soft transition hover:text-red-600"
                                                        >
                                                            <Trash size={14} aria-hidden="true" />
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : null}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </main>

                <SectionQuestionsPanel
                    section={questionsSection}
                    onClose={() => setQuestionsSection(null)}
                />
            </div>

            <ConfirmDialog request={confirm} onClose={() => setConfirm(null)} />
        </>
    );
}
