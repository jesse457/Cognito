import { router } from '@inertiajs/react';
import { Plus, Sparkle, Trash, X } from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import Button from '@/components/ui/Button';
import Select from '@/components/ui/Select';
import { postJson } from '@/lib/http';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

/**
 * One draft question in the section questions panel.
 *
 * @property type - The question type, either multiple_choice or essay.
 * @property prompt - The question text.
 * @property options - The answer options for a multiple choice question. Empty for essay questions.
 * @property correct_index - The index of the correct option for a multiple choice question, or null when none is marked.
 * @property concept - The concept that the question covers.
 * @property explanation - The explanation of the correct answer, or null.
 * @property model_answer - The model answer for an essay question, or null.
 * @property key_points - The key points for an essay question, or null.
 */
export interface QuestionDraft {
    type: string;
    prompt: string;
    options: string[];
    correct_index: number | null;
    concept: string;
    explanation: string | null;
    model_answer: string | null;
    key_points: string[] | null;
}

interface SectionQuestionsPanelProps {
    section: { id: number; title: string } | null;
    onClose: () => void;
}

const TYPES = [
    { value: 'multiple_choice', label: 'Multiple choice' },
    { value: 'essay', label: 'Essay' },
];

function blankQuestion(): QuestionDraft {
    return {
        type: 'multiple_choice',
        prompt: '',
        options: ['', '', '', ''],
        correct_index: null,
        concept: '',
        explanation: '',
        model_answer: null,
        key_points: null,
    };
}

/**
 * A panel for creating the section check questions for one section.
 *
 * The panel can generate draft questions from the lessons in the section.
 * The instructor reviews and edits the drafts, or writes questions
 * manually. Saving stores the reviewed questions as the section check quiz
 * lesson. Generating drafts does not save anything.
 *
 * @param props - The section being edited and the close callback.
 * @param props.section - The section to create questions for, or null when the panel is closed.
 * @param props.onClose - Called when the panel closes.
 * @returns The questions panel, or null when no section is selected.
 */
export default function SectionQuestionsPanel({ section, onClose }: SectionQuestionsPanelProps) {
    const [drafts, setDrafts] = useState<QuestionDraft[]>([]);
    const [generating, setGenerating] = useState(false);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [entered, setEntered] = useState(false);

    useEffect(() => {
        const frame = requestAnimationFrame(() => setEntered(true));
        return () => cancelAnimationFrame(frame);
    }, []);

    function close(): void {
        setEntered(false);
        window.setTimeout(onClose, 240);
    }

    useEffect(() => {
        setDrafts([]);
        setNotice(null);
    }, [section?.id]);

    if (section === null) {
        return null;
    }

    const invalid = drafts.some(
        (draft) =>
            draft.prompt.trim() === '' ||
            (draft.type === 'multiple_choice' &&
                (draft.correct_index === null || draft.options.some((option) => option.trim() === ''))),
    );

    async function generate(): Promise<void> {
        setGenerating(true);
        setNotice(null);

        try {
            const result = await postJson<{ questions: QuestionDraft[] }>(
                routes.instructor.sectionQuestionsGenerate(section!.id),
                { count: 5 },
            );

            setDrafts(
                result.questions.map((question) => ({
                    ...question,
                    options: question.type === 'multiple_choice'
                        ? [...question.options, '', '', '', ''].slice(0, 4)
                        : [],
                    key_points: question.key_points ?? null,
                })),
            );
            setNotice('Drafts were generated. Review each draft, set the correct answer, and then save.');
        } catch {
            setNotice('Generation failed. Check your connection and try again, or add questions manually.');
        } finally {
            setGenerating(false);
        }
    }

    function update(index: number, patch: Partial<QuestionDraft>): void {
        setDrafts((current) => current.map((draft, i) => (i === index ? { ...draft, ...patch } : draft)));
    }

    function save(): void {
        setSaving(true);
        router.post(
            routes.instructor.sectionQuestions(section!.id),
            {
                questions: drafts.map((draft) => ({
                    ...draft,
                    options: draft.type === 'multiple_choice' ? draft.options.map((option) => option.trim()) : [],
                    explanation: draft.explanation?.trim() === '' ? null : draft.explanation,
                    model_answer: draft.type === 'essay' ? draft.model_answer : null,
                    key_points: draft.type === 'essay' ? draft.key_points : null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => close(),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label={`Questions for ${section.title}`}>
            <button
                type="button"
                aria-label="Close questions panel"
                onClick={close}
                className={cn(
                    'absolute inset-0 cursor-default bg-black/40 backdrop-blur-[2px] transition-opacity duration-300',
                    entered ? 'opacity-100' : 'opacity-0',
                )}
            />
            <aside
                className={cn(
                    'absolute inset-y-0 right-0 flex w-full max-w-[560px] flex-col border-l border-line bg-canvas shadow-float transition-transform duration-300 ease-out',
                    entered ? 'translate-x-0' : 'translate-x-full',
                )}
            >
                <div className="flex items-start justify-between gap-3 border-b border-line px-4 py-3.5">
                    <div>
                        <h2 className="text-[15px] font-semibold text-ink">Section questions</h2>
                        <p className="mt-0.5 text-[12.5px] text-ink-muted">
                            {section.title}. AI has drafted the questions for your review. Nothing is saved until you approve the questions.
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        onClick={close}
                        className="rounded-md p-1.5 text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
                    >
                        <X size={16} aria-hidden="true" />
                    </button>
                </div>

                <div className="flex flex-1 flex-col gap-3 overflow-y-auto px-4 py-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" loading={generating} onClick={() => void generate()}>
                            <Sparkle size={15} aria-hidden="true" />
                            Generate with AI
                        </Button>
                        <Button
                            variant="quiet"
                            onClick={() => setDrafts((current) => [...current, blankQuestion()])}
                        >
                            <Plus size={14} weight="bold" aria-hidden="true" />
                            Add manually
                        </Button>
                        <span className="meta ml-auto">{pluralize(drafts.length, 'draft')}</span>
                    </div>

                    {notice ? (
                        <p className="rounded-lg border border-line bg-surface-sunken/60 px-3 py-2 text-[12.5px] text-ink-muted" role="status">
                            {notice}
                        </p>
                    ) : null}

                    {drafts.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-line-strong px-4 py-8 text-center text-[13px] leading-relaxed text-ink-muted">
                            No drafts have been created yet. Generate questions from this section’s lessons, or add a question yourself.
                            You approve every question before it is saved.
                        </p>
                    ) : (
                        drafts.map((draft, index) => (
                            <article key={index} className="flex flex-col gap-2.5 rounded-xl border border-line bg-surface p-3.5">
                                <div className="flex items-center gap-2">
                                    <span className="text-[12px] font-semibold tracking-wide text-ink-soft uppercase">
                                        Q{index + 1}
                                    </span>
                                    <div className="w-[160px]">
                                        <Select
                                            value={draft.type}
                                            ariaLabel={`Question ${index + 1} type`}
                                            size="sm"
                                            onChange={(type) =>
                                                update(index, type === 'essay'
                                                    ? { type, options: [], correct_index: null, model_answer: draft.model_answer ?? '', key_points: draft.key_points ?? [''] }
                                                    : { type, options: ['', '', '', ''], correct_index: null, model_answer: null, key_points: null })
                                            }
                                            options={TYPES}
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        aria-label={`Remove draft ${index + 1}`}
                                        onClick={() => setDrafts((current) => current.filter((_, i) => i !== index))}
                                        className="ml-auto rounded-md p-1.5 text-ink-soft transition hover:bg-red-50 hover:text-red-600"
                                    >
                                        <Trash size={15} aria-hidden="true" />
                                    </button>
                                </div>

                                <textarea
                                    value={draft.prompt}
                                    onChange={(event) => update(index, { prompt: event.target.value })}
                                    placeholder="Question prompt"
                                    rows={2}
                                    className="input resize-y text-[13.5px]"
                                    aria-label={`Question ${index + 1} prompt`}
                                />

                                {draft.type === 'multiple_choice' ? (
                                    <div className="flex flex-col gap-1.5">
                                        {draft.options.map((option, optionIndex) => (
                                            <label key={optionIndex} className="flex items-center gap-2">
                                                <input
                                                    type="radio"
                                                    name={`correct-${index}`}
                                                    checked={draft.correct_index === optionIndex}
                                                    onChange={() => update(index, { correct_index: optionIndex })}
                                                    className="size-4 shrink-0 accent-brand"
                                                    aria-label={`Mark option ${optionIndex + 1} correct`}
                                                />
                                                <input
                                                    value={option}
                                                    onChange={(event) =>
                                                        update(index, {
                                                            options: draft.options.map((item, i) =>
                                                                i === optionIndex ? event.target.value : item,
                                                            ),
                                                        })
                                                    }
                                                    placeholder={`Option ${optionIndex + 1}`}
                                                    className="input h-9 flex-1 text-[13px]"
                                                    aria-label={`Question ${index + 1} option ${optionIndex + 1}`}
                                                />
                                            </label>
                                        ))}
                                        <p className="meta">Select the radio beside the correct option.</p>
                                    </div>
                                ) : (
                                    <>
                                        <textarea
                                            value={draft.model_answer ?? ''}
                                            onChange={(event) => update(index, { model_answer: event.target.value })}
                                            placeholder="Write a model answer that a strong response should approach."
                                            rows={3}
                                            className="input resize-y text-[13px]"
                                            aria-label={`Question ${index + 1} model answer`}
                                        />
                                        <textarea
                                            value={(draft.key_points ?? []).join('\n')}
                                            onChange={(event) =>
                                                update(index, { key_points: event.target.value.split('\n') })
                                            }
                                            placeholder={"Enter key points, one per line."}
                                            rows={3}
                                            className="input resize-y text-[13px]"
                                            aria-label={`Question ${index + 1} key points`}
                                        />
                                    </>
                                )}

                                <div className="grid gap-2 sm:grid-cols-2">
                                    <input
                                        value={draft.concept}
                                        onChange={(event) => update(index, { concept: event.target.value })}
                                        placeholder="Concept (e.g. Momentum)"
                                        className="input h-9 text-[13px]"
                                        aria-label={`Question ${index + 1} concept`}
                                    />
                                    <input
                                        value={draft.explanation ?? ''}
                                        onChange={(event) => update(index, { explanation: event.target.value })}
                                        placeholder="Explain why the answer is correct."
                                        className="input h-9 text-[13px]"
                                        aria-label={`Question ${index + 1} explanation`}
                                    />
                                </div>
                            </article>
                        ))
                    )}
                </div>

                <div className="flex items-center gap-2 border-t border-line px-4 py-3">
                    <p className="min-w-0 flex-1 truncate text-[12.5px] text-ink-muted">
                        {invalid && drafts.length > 0
                            ? 'Every multiple-choice draft needs 4 options and a marked correct answer.'
                            : 'Questions are saved as the “Section check” quiz lesson.'}
                    </p>
                    <Button variant="quiet" onClick={close}>Cancel</Button>
                    <Button
                        variant="primary"
                        loading={saving}
                        disabled={drafts.length === 0 || invalid}
                        onClick={save}
                    >
                        Save questions
                    </Button>
                </div>
            </aside>
        </div>
    );
}
