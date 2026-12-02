import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle,
    Exam,
    Target,
    WarningCircle,
    XCircle,
} from '@phosphor-icons/react';
import { useState } from 'react';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { AssessmentQuestionView, AssessmentView } from '@/types';

interface AssessmentPageProps {
    lesson: { id: number; title: string; url: string };
    course: { id: number; title: string; url: string };
    assessment: AssessmentView;
    submit_url: string;
}

function ScoreRing({ percent, passed }: { percent: number; passed: boolean }) {
    return (
        <div
            className="relative flex h-20 w-20 shrink-0 items-center justify-center rounded-full"
            style={{
                background: `conic-gradient(var(--color-${passed ? 'brand' : 'warn'}) ${percent}%, var(--color-surface-sunken) ${percent}% 100%)`,
            }}
            role="img"
            aria-label={`${percent} percent`}
        >
            <span className="flex h-[64px] w-[64px] flex-col items-center justify-center rounded-full bg-surface">
                <span className="text-[19px] leading-none font-semibold tabular-nums">{percent}%</span>
                <span className="meta mt-1 text-[10px]">score</span>
            </span>
        </div>
    );
}

function OptionRow({
    question,
    index,
    selected,
    onSelect,
}: {
    question: AssessmentQuestionView;
    index: number;
    selected: boolean;
    onSelect: () => void;
}) {
    return (
        <label
            className={cn(
                'flex cursor-pointer items-start gap-3 rounded-lg border px-3.5 py-3 transition',
                selected
                    ? 'border-brand bg-brand-soft/60'
                    : 'border-line bg-surface hover:border-line-strong hover:bg-surface-sunken/40',
            )}
        >
            <input
                type="radio"
                name={`question-${question.id}`}
                checked={selected}
                onChange={onSelect}
                className="mt-0.5 h-4 w-4 shrink-0 accent-[var(--color-brand)]"
            />
            <span className="min-w-0">
                <span className="font-mono text-[10.5px] font-medium text-ink-soft">{String.fromCharCode(65 + index)}</span>
                <span className="ml-1.5 text-[13px] leading-relaxed text-ink">{question.options[index]}</span>
            </span>
        </label>
    );
}

function ReviewQuestion({ question }: { question: AssessmentQuestionView }) {
    const chosen = question.chosen_index ?? null;
    const correct = question.correct_index ?? 0;

    return (
        <li className="card overflow-hidden">
            <div className="border-b border-line px-4 py-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className={cn('chip', question.correct ? 'chip-live' : 'chip-danger')}>
                        {question.correct ? (
                            <CheckCircle size={12} weight="fill" aria-hidden="true" />
                        ) : (
                            <XCircle size={12} weight="fill" aria-hidden="true" />
                        )}
                        {question.correct ? 'Correct' : 'Review this'}
                    </span>
                    {question.concept ? <span className="chip chip-neutral">{question.concept}</span> : null}
                </div>
                <p className="mt-2 text-[13.5px] font-medium leading-relaxed">{question.prompt}</p>
            </div>
            <ul className="flex flex-col gap-1.5 px-4 py-3">
                {question.options.map((option, index) => {
                    const isCorrect = index === correct;
                    const isChosen = index === chosen;

                    return (
                        <li
                            key={index}
                            className={cn(
                                'flex items-start gap-2 rounded-md px-2.5 py-2 text-[12.5px] leading-relaxed',
                                isCorrect
                                    ? 'bg-live-soft/70 text-ink'
                                    : isChosen
                                      ? 'bg-danger-soft/70 text-ink'
                                      : 'text-ink-muted',
                            )}
                        >
                            <span className="font-mono text-[10.5px] text-ink-soft">{String.fromCharCode(65 + index)}</span>
                            <span className="min-w-0 flex-1">{option}</span>
                            {isCorrect ? (
                                <CheckCircle size={14} weight="fill" className="mt-0.5 shrink-0 text-live" aria-hidden="true" />
                            ) : isChosen ? (
                                <XCircle size={14} weight="fill" className="mt-0.5 shrink-0 text-danger" aria-hidden="true" />
                            ) : null}
                        </li>
                    );
                })}
            </ul>
            {question.explanation ? (
                <p className="border-t border-line bg-surface-sunken/40 px-4 py-3 text-[12px] leading-relaxed text-ink-muted">
                    {question.explanation}
                </p>
            ) : null}
        </li>
    );
}

export default function StudentAssessment({ lesson, course, assessment, submit_url: submitUrl }: AssessmentPageProps) {
    const [reviewing, setReviewing] = useState(assessment.attempt !== null);
    const form = useForm<{ answers: Record<number, number | null> }>({ answers: {} });
    const total = assessment.questions.length;
    const answered = Object.values(form.data.answers).filter((value) => value !== null && value !== undefined).length;
    const allAnswered = total > 0 && answered === total;

    function choose(questionId: number, index: number): void {
        form.setData('answers', { ...form.data.answers, [questionId]: index });
    }

    function submit(): void {
        if (!allAnswered) {
            return;
        }

        form.post(submitUrl, {
            preserveScroll: true,
            onSuccess: () => setReviewing(true),
        });
    }

    function retry(): void {
        form.setData('answers', {});
        form.clearErrors();
        setReviewing(false);
    }

    const attempt = assessment.attempt;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title={`${lesson.title} check`} />

            <nav className="flex flex-wrap items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="hover:text-ink">Courses</Link>
                <span aria-hidden="true">/</span>
                <Link href={course.url} className="hover:text-ink">{course.title}</Link>
                <span aria-hidden="true">/</span>
                <Link href={lesson.url} className="hover:text-ink">{lesson.title}</Link>
                <span aria-hidden="true">/</span>
                <span className="text-ink">Check</span>
            </nav>

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="eyebrow flex items-center gap-1.5">
                        <Exam size={13} aria-hidden="true" />
                        Lesson check
                    </p>
                    <h1 className="page-title mt-1.5">{lesson.title}</h1>
                    <p className="page-sub max-w-[70ch]">
                        {reviewing
                            ? 'Review your answers. A pass opens the next lesson; a miss becomes a note for your tutor.'
                            : `Answer all ${total} questions. You need ${assessment.pass_percent}% to pass.`}
                    </p>
                </div>
                <span className="chip chip-brand">
                    <Target size={12} aria-hidden="true" />
                    {total} {pluralize(total, 'question')}
                </span>
            </header>

            {reviewing && attempt ? (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_260px]">
                    <section className="flex flex-col gap-4" aria-labelledby="review-heading">
                        <h2 id="review-heading" className="section-title">Review every question</h2>
                        <ol className="flex flex-col gap-3">
                            {assessment.questions.map((question, index) => (
                                <li key={question.id}>
                                    <p className="meta mb-1.5 font-mono">Question {index + 1}</p>
                                    <ReviewQuestion question={question} />
                                </li>
                            ))}
                        </ol>
                        <div className="flex flex-wrap gap-2">
                            <Link href={lesson.url} className="btn btn-primary">
                                Back to the lesson
                                <ArrowRight size={15} weight="bold" aria-hidden="true" />
                            </Link>
                            <button type="button" onClick={retry} className="btn btn-outline">
                                Try again
                            </button>
                        </div>
                    </section>

                    <aside className="card p-4">
                        <div className="flex items-center gap-4">
                            <ScoreRing percent={attempt.percent} passed={attempt.passed} />
                            <div>
                                <p className="text-[13px] font-semibold">
                                    {attempt.passed ? 'Passed' : 'Needs review'}
                                </p>
                                <p className="meta mt-1 leading-relaxed">
                                    {attempt.score} of {attempt.total} correct · {attempt.percent}%
                                </p>
                            </div>
                        </div>
                        <p
                            className={cn(
                                'mt-4 flex items-start gap-2 rounded-lg px-3 py-2.5 text-[12.5px] leading-relaxed',
                                attempt.passed ? 'bg-live-soft text-ink' : 'bg-warn-soft text-ink',
                            )}
                        >
                            {attempt.passed ? (
                                <CheckCircle size={15} weight="fill" className="mt-0.5 shrink-0" aria-hidden="true" />
                            ) : (
                                <WarningCircle size={15} weight="fill" className="mt-0.5 shrink-0" aria-hidden="true" />
                            )}
                            {attempt.passed
                                ? 'The next lesson is now open.'
                                : `You need ${assessment.pass_percent}% to continue. Review the misses and try again.`}
                        </p>
                    </aside>
                </div>
            ) : (
                <form onSubmit={(event) => { event.preventDefault(); submit(); }} className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_260px]">
                    <section className="flex flex-col gap-4" aria-labelledby="questions-heading">
                        <h2 id="questions-heading" className="sr-only">Assessment questions</h2>
                        <ol className="flex flex-col gap-4">
                            {assessment.questions.map((question, index) => (
                                <li key={question.id} className="card overflow-hidden">
                                    <div className="border-b border-line px-4 py-3.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="chip chip-neutral">Question {index + 1}</span>
                                            {question.concept ? <span className="chip chip-brand">{question.concept}</span> : null}
                                        </div>
                                        <p className="mt-2 text-[13.5px] font-medium leading-relaxed">{question.prompt}</p>
                                    </div>
                                    <div className="flex flex-col gap-2 p-4">
                                        {question.options.map((option, optionIndex) => (
                                            <OptionRow
                                                key={optionIndex}
                                                question={question}
                                                index={optionIndex}
                                                selected={form.data.answers[question.id] === optionIndex}
                                                onSelect={() => choose(question.id, optionIndex)}
                                            />
                                        ))}
                                        {errors[`answers.${question.id}`] ? (
                                            <p className="text-[12px] text-danger">{errors[`answers.${question.id}`]}</p>
                                        ) : null}
                                    </div>
                                </li>
                            ))}
                        </ol>

                        <div className="flex flex-wrap items-center gap-3">
                            <button type="submit" disabled={!allAnswered || form.processing} className="btn btn-primary">
                                Submit answers
                                <ArrowRight size={15} weight="bold" aria-hidden="true" />
                            </button>
                            <span className="meta">
                                {answered} of {total} answered
                            </span>
                            <Link href={lesson.url} className="btn btn-quiet">
                                <ArrowLeft size={15} aria-hidden="true" />
                                Back to lesson
                            </Link>
                        </div>
                    </section>

                    <aside className="card p-4">
                        <p className="eyebrow">Pass mark</p>
                        <p className="mt-1 text-[28px] leading-none font-semibold tabular-nums">{assessment.pass_percent}%</p>
                        <p className="mt-3 text-[12.5px] leading-relaxed text-ink-muted">
                            Each check can be retaken. Missed concepts are stored for the AI tutor, so the next attempt can be more focused.
                        </p>
                    </aside>
                </form>
            )}
        </>
    );
}
