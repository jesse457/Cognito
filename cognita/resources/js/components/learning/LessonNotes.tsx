import { CheckCircle, DownloadSimple, NotePencil, Trash } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';

interface LessonNotesProps {
    lessonId: number;
    lessonTitle: string;
}

function storageKey(lessonId: number): string {
    return `cognita:lesson-note:${lessonId}`;
}

/**
 * A notes editor for the current lesson.
 *
 * Notes are stored in the browser under a key for the lesson. The notes can
 * be downloaded as a text file.
 *
 * @param props - Lesson identifiers.
 * @param props.lessonId - The identifier of the lesson that the notes belong to.
 * @param props.lessonTitle - The lesson title, used in the download file name and text.
 * @returns The lesson notes section.
 */
export default function LessonNotes({ lessonId, lessonTitle }: LessonNotesProps) {
    const [note, setNote] = useState('');
    const [loaded, setLoaded] = useState(false);
    const [saved, setSaved] = useState(true);
    const textarea = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (typeof window === 'undefined') {
            setLoaded(true);

            return;
        }

        setNote(window.localStorage.getItem(storageKey(lessonId)) ?? '');
        setLoaded(true);
        setSaved(true);
    }, [lessonId]);

    useEffect(() => {
        if (!loaded || typeof window === 'undefined') {
            return;
        }

        setSaved(false);

        const timer = window.setTimeout(() => {
            if (note.trim() === '') {
                window.localStorage.removeItem(storageKey(lessonId));
            } else {
                window.localStorage.setItem(storageKey(lessonId), note);
            }

            setSaved(true);
        }, 400);

        return () => window.clearTimeout(timer);
    }, [lessonId, loaded, note]);

    const words = note.trim() === '' ? 0 : note.trim().split(/\s+/).length;

    function clearNote(): void {
        setNote('');
        setSaved(false);

        if (typeof window !== 'undefined') {
            window.localStorage.removeItem(storageKey(lessonId));
        }

        textarea.current?.focus();
    }

    function downloadNote(): void {
        if (typeof window === 'undefined') {
            return;
        }

        const blob = new Blob([`${lessonTitle}\n\n${note}`], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');

        anchor.href = url;
        anchor.download = `${lessonTitle.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}-notes.txt`;
        anchor.click();
        URL.revokeObjectURL(url);
    }

    return (
        <div className="px-5 py-6 sm:px-7 sm:py-7">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="max-w-[58ch]">
                    <p className="eyebrow flex items-center gap-1.5">
                        <NotePencil size={13} aria-hidden="true" />
                        Lesson notebook
                    </p>
                    <h2 className="section-title mt-1">You can write your own notes here.</h2>
                    <p className="mt-1.5 text-[12.5px] leading-relaxed text-ink-muted">
                        Write down questions, examples, or ideas that you want to remember. Notes are stored in this browser.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={downloadNote}
                        disabled={note.trim() === ''}
                        className="btn btn-outline btn-sm"
                    >
                        <DownloadSimple size={13} aria-hidden="true" />
                        Download
                    </button>
                    <button
                        type="button"
                        onClick={clearNote}
                        disabled={note === ''}
                        className="btn btn-quiet btn-sm"
                    >
                        <Trash size={13} aria-hidden="true" />
                        Clear
                    </button>
                </div>
            </div>

            <label htmlFor={`lesson-note-${lessonId}`} className="sr-only">
                Notes for {lessonTitle}
            </label>
            <textarea
                ref={textarea}
                id={`lesson-note-${lessonId}`}
                value={note}
                onChange={(event) => setNote(event.target.value)}
                placeholder={`What do you want to remember from “${lessonTitle}”?`}
                className="mt-5 min-h-[280px] w-full resize-y rounded-xl border border-line bg-surface-sunken/35 px-4 py-3.5 text-[14px] leading-[1.8] text-ink transition placeholder:text-ink-soft focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none"
            />

            <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                <p className="text-[11.5px] tabular-nums text-ink-soft">
                    {words} {words === 1 ? 'word' : 'words'}
                </p>
                <p className="flex items-center gap-1.5 text-[11.5px] text-ink-soft" aria-live="polite">
                    {saved ? (
                        <>
                            <CheckCircle size={13} weight="fill" className="text-live" aria-hidden="true" />
                            Saved on this device
                        </>
                    ) : (
                        'Saving…'
                    )}
                </p>
            </div>
        </div>
    );
}
