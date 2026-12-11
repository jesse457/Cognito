import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle,
    Exam,
    Hourglass,
    NotePencil,
    Target,
    WarningCircle,
    XCircle,
} from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { AssessmentQuestionView, AssessmentView } from '@/types';

/**
 * Props for the student assessment page.
 *
 * @property lesson - The lesson this check belongs to.
 * @property course - The course this check belongs to.
 * @property assessment - The check questions, pass mark, and attempt state.
 */
interface AssessmentPageProps {
    lesson: { id: number; title: string; url: string };
    course: { id: number; title: string; url: string };
    assessment: AssessmentView;
}

/** One answer value. A number is a selected option index. A string is essay text. Null means no answer. */
type AssessmentAnswer = number | string | null;

/**
 * Shows the attempt score as a percentage in a ring.
 *
 * @param props.percent - The score as a percentage.
 * @param props.passed - Whether the attempt passed.
 * @returns The score ring.
 */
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

/**
 * Shows one answer option for a multiple choice question.
 *
 * @param props.question - The question the option belongs to.
 * @param props.index - The option index within the question.
 * @param props.selected - Whether this option is selected.
 * @param props.onSelect - Called when the option is selected.
 * @returns The option row.
 */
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

/**
 * Shows a reviewed essay answer.
 *
 * @param props.question - The essay question and the submitted answer.
 * @param props.answerKeyVisible - Whether the model answer and feedback can be shown.
 * @returns The essay review card.
 */
function EssayReview({ question, answerKeyVisible }: { question: AssessmentQuestionView; answerKeyVisible: boolean }) {
    return (
        <div className="card overflow-hidden">
            <div className="border-b border-line px-4 py-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="chip chip-neutral">
                        <NotePencil size={12} aria-hidden="true" />
                        Essay
                    </span>
                    {question.concept ? <span className="chip chip-neutral">{question.concept}</span> : null}
                    {answerKeyVisible ? (
                        <span className={cn('chip', question.correct ? 'chip-live' : 'chip-danger')}>
                            {question.correct ? (
                                <CheckCircle size={12} weight="fill" aria-hidden="true" />
                            ) : (
                                <XCircle size={12} weight="fill" aria-hidden="true" />
                            )}
                            {question.correct ? 'Correct' : 'Review this'}
                        </span>
                    ) : null}
                </div>
                <p className="mt-2 text-[13.5px] font-medium leading-relaxed">{question.prompt}</p>
            </div>
            <div className="px-4 py-3">
                <p className="meta mb-1">Your answer</p>
                <p className="text-[12.5px] leading-relaxed whitespace-pre-wrap text-ink">
                    {question.chosen_text?.trim() ? question.chosen_text : 'No answer submitted.'}
                </p>
            </div>
            {answerKeyVisible ? (
                <>
                    {question.feedback ? (
                        <p className="border-t border-line bg-surface-sunken/40 px-4 py-3 text-[12px] leading-relaxed text-ink-muted">
                            {question.feedback}
                        </p>
                    ) : null}
                    {question.model_answer ? (
                        <div className="border-t border-line px-4 py-3">
                            <p className="meta mb-1">Model answer</p>
                            <p className="text-[12.5px] leading-relaxed text-ink-muted">{question.model_answer}</p>
                        </div>
                    ) : null}
                    {question.key_points && question.key_points.length > 0 ? (
                        <div className="border-t border-line px-4 py-3">
                            <p className="meta mb-1.5">Key ideas</p>
                            <div className="flex flex-wrap gap-1.5">
                                {question.key_points.map((point) => (
                                    <span key={point} className="chip chip-neutral">{point}</span>
                                ))}
                            </div>
                        </div>
                    ) : null}
                </>
            ) : (
                <p className="border-t border-line bg-surface-sunken/40 px-4 py-3 text-[12px] leading-relaxed text-ink-muted">
                    The model answer and feedback stay hidden until you pass this check.
                </p>
            )}
        </div>
    );
}

/**
 * Shows a reviewed multiple choice answer.
 *
 * @param props.question - The question and the submitted answer.
 * @param props.answerKeyVisible - Whether correct answers and explanations can be shown.
 * @returns The multiple choice review card.
 */
function ChoiceReview({ question, answerKeyVisible }: { question: AssessmentQuestionView; answerKeyVisible: boolean }) {
    const chosen = question.chosen_index ?? null;
    const correct = question.correct_index ?? 0;

    return (
        <div className="card overflow-hidden">
            <div className="border-b border-line px-4 py-3">
                <div className="flex flex-wrap items-center gap-2">
                    {answerKeyVisible ? (
                        <span className={cn('chip', question.correct ? 'chip-live' : 'chip-danger')}>
                            {question.correct ? (
                                <CheckCircle size={12} weight="fill" aria-hidden="true" />
                            ) : (
                                <XCircle size={12} weight="fill" aria-hidden="true" />
                            )}
                            {question.correct ? 'Correct' : 'Review this'}
                        </span>
                    ) : (
                        <span className="chip chip-neutral">Answer key locked</span>
                    )}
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
                                answerKeyVisible
                                    ? isCorrect
                                        ? 'bg-live-soft/70 text-ink'
                                        : isChosen
                                          ? 'bg-danger-soft/70 text-ink'
                                          : 'text-ink-muted'
                                    : isChosen
                                      ? 'bg-brand-soft/50 text-ink'
                                      : 'text-ink-muted',
                            )}
                        >
                            <span className="font-mono text-[10.5px] text-ink-soft">{String.fromCharCode(65 + index)}</span>
                            <span className="min-w-0 flex-1">{option}</span>
                            {answerKeyVisible && isCorrect ? (
                                <CheckCircle size={14} weight="fill" className="mt-0.5 shrink-0 text-live" aria-hidden="true" />
                            ) : answerKeyVisible && isChosen ? (
                                <XCircle size={14} weight="fill" className="mt-0.5 shrink-0 text-danger" aria-hidden="true" />
                            ) : !answerKeyVisible && isChosen ? (
                                <span className="mt-0.5 shrink-0 text-[10px] font-medium text-ink-soft">Your answer</span>
                            ) : null}
                        </li>
                    );
                })}
            </ul>
            {answerKeyVisible ? (
                question.explanation ? (
                    <p className="border-t border-line bg-surface-sunken/40 px-4 py-3 text-[12px] leading-relaxed text-ink-muted">
                        {question.explanation}
                    </p>
                ) : null
            ) : (
                <p className="border-t border-line bg-surface-sunken/40 px-4 py-3 text-[12px] leading-relaxed text-ink-muted">
                    Correct answers and explanations stay hidden until you pass this check.
                </p>
            )}
        </div>
    );
}

/**
 * Shows the review card for one question, essay or multiple choice.
 *
 * @param props.question - The question being reviewed.
 * @param props.answerKeyVisible - Whether correct answers and explanations can be shown.
 * @returns The review card for the question type.
 */
function ReviewQuestion({ question, answerKeyVisible }: { question: AssessmentQuestionView; answerKeyVisible: boolean }) {
    return question.type === 'essay' ? (
        <EssayReview question={question} answerKeyVisible={answerKeyVisible} />
    ) : (
        <ChoiceReview question={question} answerKeyVisible={answerKeyVisible} />
    );
}

/**
 * The student lesson check page.
 *
 * The student answers the lesson check questions. After submitting, the
 * student reviews each answer. Correct answers and explanations stay
 * hidden until the student passes the check.
 *
 * @param props.lesson - The lesson this check belongs to.
 * @param props.course - The course this check belongs to.
 * @param props.assessment - The check questions, pass mark, and attempt state.
 * @returns The lesson check page.
 */
export default function StudentAssessment({ lesson, course, assessment }: AssessmentPageProps) {
    const [reviewing, setReviewing] = useState(assessment.attempt !== null);
    const form = useForm<{ answers: Record<number, AssessmentAnswer> }>({ answers: {} });
    const total = assessment.questions.length;
    const answered = Object.values(form.data.answers).filter((value) => (
        typeof value === 'string' ? value.trim() !== '' : value !== null && value !== undefined
    )).length;
    const allAnswered = total > 0 && answered === total;

    useEffect(() => {
        if (!assessment.preparing) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['assessment'] });
        }, 3000);

        return () => window.clearInterval(timer);
    }, [assessment.preparing]);

    function choose(questionId: number, index: number): void {
        form.setData('answers', { ...form.data.answers, [questionId]: index });
    }

    function chooseEssay(questionId: number, text: string): void {
        form.setData('answers', { ...form.data.answers, [questionId]: text });
    }

    function submit(): void {
        if (!allAnswered) {
            return;
        }

        form.post(routes.student.assessment.submit(lesson.id), {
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
    const answerKeyVisible = attempt?.answer_key_visible === true;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title={`${lesson.title} check`} />

            <nav className="flex flex-wrap items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="hover:text-ink">Courses</Link>
                <span aria-hidden="true">/</span>
                <Link href={routes.student.course(course.id)} className="hover:text-ink">{course.title}</Link>
                <span aria-hidden="true">/</span>
                <Link href={routes.student.lesson(lesson.id)} className="hover:text-ink">{lesson.title}</Link>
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
                        {assessment.preparing
                            ? 'The AI is writing this check in the background. You can keep reading the lesson; this page refreshes when it is ready.'
                            : reviewing
                              ? attempt?.passed
                                  ? 'Review your answers. If you pass, the next lesson opens. If you do not pass, the missed concepts are recorded for your tutor.'
                                  : 'Your score is below the pass mark, so correct answers and explanations stay hidden. Review the lesson and try again.'
                              : `Answer all ${total} questions. You need ${assessment.pass_percent}% to pass.`}
                    </p>
                </div>
                <span className="chip chip-brand">
                    {assessment.preparing ? (
                        <>
                            <Hourglass size={12} aria-hidden="true" />
                            Preparing
                        </>
                    ) : (
                        <>
                            <Target size={12} aria-hidden="true" />
                            {total} {pluralize(total, 'question')}
                        </>
                    )}
                </span>
            </header>

            {assessment.preparing ? (
                <section className="card p-6" aria-live="polite">
                    <div className="flex items-start gap-3">
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand">
                            <Hourglass size={18} aria-hidden="true" />
                        </span>
                        <div className="min-w-0">
                            <h2 className="section-title">Writing your check</h2>
                            <p className="mt-1 max-w-[58ch] text-[13px] leading-relaxed text-ink-muted">
                                Large lessons can take longer because the check may include an essay question.
                                This page updates automatically, so you can stay here or return to the lesson.
                            </p>
                            <Link href={routes.student.lesson(lesson.id)} className="btn btn-outline mt-4">
                                <ArrowLeft size={15} aria-hidden="true" />
                                Back to the lesson
                            </Link>
                        </div>
                    </div>
                </section>
            ) : reviewing && attempt ? (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_260px]">
                    <section className="flex flex-col gap-4" aria-labelledby="review-heading">
                        <h2 id="review-heading" className="section-title">Review every question</h2>
                        <ol className="flex flex-col gap-3">
                            {assessment.questions.map((question, index) => (
                                <li key={question.id}>
                                    <p className="meta mb-1.5 font-mono">Question {index + 1}</p>
                                    <ReviewQuestion question={question} answerKeyVisible={answerKeyVisible} />
                                </li>
                            ))}
                        </ol>
                        <div className="flex flex-wrap gap-2">
                            <Link href={routes.student.lesson(lesson.id)} className="btn btn-primary">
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
                                : `You need ${assessment.pass_percent}% to continue. Correct answers stay hidden until you pass; review the lesson and try again.`}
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
                                            {question.type === 'essay' ? (
                                                <span className="chip chip-brand">
                                                    <NotePencil size={12} aria-hidden="true" />
                                                    Essay
                                                </span>
                                            ) : null}
                                            {question.concept ? <span className="chip chip-brand">{question.concept}</span> : null}
                                        </div>
                                        <p className="mt-2 text-[13.5px] font-medium leading-relaxed">{question.prompt}</p>
                                    </div>
                                    {question.type === 'essay' ? (
                                        <div className="p-4">
                                            <label htmlFor={`answer-${question.id}`} className="sr-only">
                                                Your answer to question {index + 1}
                                            </label>
                                            <textarea
                                                id={`answer-${question.id}`}
                                                value={typeof form.data.answers[question.id] === 'string' ? (form.data.answers[question.id] as string) : ''}
                                                onChange={(event) => chooseEssay(question.id, event.target.value)}
                                                rows={6}
                                                maxLength={5000}
                                                placeholder="Write your answer in your own words…"
                                                className="w-full resize-y rounded-xl border border-line bg-surface-sunken/35 px-3.5 py-3 text-[13.5px] leading-relaxed text-ink transition placeholder:text-ink-soft focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none"
                                            />
                                            <p className="meta mt-2">Your answer is graded against the lesson&apos;s key ideas.</p>
                                        </div>
                                    ) : (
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
                                        </div>
                                    )}
                                    {errors[`answers.${question.id}`] ? (
                                        <p className="px-4 pb-3 text-[12px] text-danger">{errors[`answers.${question.id}`]}</p>
                                    ) : null}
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
                            <Link href={routes.student.lesson(lesson.id)} className="btn btn-quiet">
                                <ArrowLeft size={15} aria-hidden="true" />
                                Back to lesson
                            </Link>
                        </div>
                    </section>

                    <aside className="card p-4">
                        <p className="eyebrow">Pass mark</p>
                        <p className="mt-1 text-[28px] leading-none font-semibold tabular-nums">{assessment.pass_percent}%</p>
                        <p className="mt-3 text-[12.5px] leading-relaxed text-ink-muted">
                            Each check can be retaken. Missed concepts are recorded for the AI tutor. The next attempt can then focus on those concepts.
                        </p>
                    </aside>
                </form>
            )}
        </>
    );
}
