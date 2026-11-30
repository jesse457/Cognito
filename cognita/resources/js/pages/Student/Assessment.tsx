import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    ArrowLeft,
    ArrowRight,
    Brain,
    CheckCircle,
    CircleNotch,
    Exam,
    ArrowClockwise,
    Target,
    Trophy,
    WarningCircle,
    XCircle,
} from "@phosphor-icons/react";
import { useState } from "react";
import ConfirmDialog from "@/components/ui/ConfirmDialog";
import type { ConfirmRequest } from "@/components/ui/ConfirmDialog";
import KnowledgeMap from "@/components/learning/KnowledgeMap";
import { routes } from "@/lib/routes";
import { cn, pluralize } from "@/lib/utils";
import type {
    AssessmentConcept,
    AssessmentQuestionView,
    AssessmentView,
    KnowledgeOverview,
} from "@/types";

interface AssessmentPageProps {
    course: {
        id: number;
        title: string;
        description: string | null;
        instructor: string | null;
        url: string;
    };
    assessment: AssessmentView;
    knowledge: KnowledgeOverview;
}

function ScoreRing({ percent }: { percent: number }) {
    return (
        <div
            className="relative flex h-24 w-24 shrink-0 items-center justify-center rounded-full"
            style={{
                background: `conic-gradient(var(--color-brand) ${percent}%, var(--color-surface-sunken) ${percent}% 100%)`,
            }}
            role="img"
            aria-label={`${percent} percent`}
        >
            <span className="flex h-[78px] w-[78px] flex-col items-center justify-center rounded-full bg-surface">
                <span className="text-[22px] leading-none font-semibold tabular-nums">
                    {percent}%
                </span>
                <span className="meta mt-1 text-[10px]">score</span>
            </span>
        </div>
    );
}

function ConceptRow({
    concept,
    tone,
}: {
    concept: AssessmentConcept;
    tone: "weak" | "strong";
}) {
    const weak = tone === "weak";

    return (
        <li className="flex items-start gap-2.5 py-2.5">
            <span
                className={cn(
                    "mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md",
                    weak
                        ? "bg-warn-soft text-warn"
                        : "bg-live-soft text-live",
                )}
                aria-hidden="true"
            >
                {weak ? (
                    <WarningCircle size={14} weight="fill" />
                ) : (
                    <CheckCircle size={14} weight="fill" />
                )}
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <p className="text-[12.5px] font-medium text-ink">
                        {concept.concept}
                    </p>
                    {concept.lesson_id ? (
                        <Link
                            href={routes.community.lesson(concept.lesson_id)}
                            className="text-[11.5px] font-medium text-brand hover:underline"
                        >
                            Revisit lesson
                        </Link>
                    ) : null}
                </div>
                {concept.lesson_title ? (
                    <p className="meta mt-0.5">{concept.lesson_title}</p>
                ) : null}
                {weak && concept.advice ? (
                    <p className="mt-1 text-[12px] leading-relaxed text-ink-muted">
                        {concept.advice}
                    </p>
                ) : null}
            </div>
        </li>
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
                "flex cursor-pointer items-start gap-3 rounded-lg border px-3.5 py-3 transition",
                selected
                    ? "border-brand bg-brand-soft/60"
                    : "border-line bg-surface hover:border-line-strong hover:bg-surface-sunken/40",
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
                <span className="font-mono text-[10.5px] font-medium text-ink-soft">
                    {String.fromCharCode(65 + index)}
                </span>
                <span className="ml-1.5 text-[13px] leading-relaxed text-ink">
                    {question.options[index]}
                </span>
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
                    <span
                        className={cn(
                            "chip",
                            question.correct ? "chip-live" : "chip-danger",
                        )}
                    >
                        {question.correct ? (
                            <CheckCircle
                                size={12}
                                weight="fill"
                                aria-hidden="true"
                            />
                        ) : (
                            <XCircle size={12} weight="fill" aria-hidden="true" />
                        )}
                        {question.correct ? "Correct" : "Review this"}
                    </span>
                    {question.concept ? (
                        <span className="chip chip-neutral">
                            {question.concept}
                        </span>
                    ) : null}
                </div>
                <p className="mt-2 text-[13.5px] font-medium leading-relaxed">
                    {question.prompt}
                </p>
            </div>
            <ul className="flex flex-col gap-1.5 px-4 py-3">
                {question.options.map((option, index) => {
                    const isCorrect = index === correct;
                    const isChosen = index === chosen;

                    return (
                        <li
                            key={index}
                            className={cn(
                                "flex items-start gap-2 rounded-md px-2.5 py-2 text-[12.5px] leading-relaxed",
                                isCorrect
                                    ? "bg-live-soft/70 text-ink"
                                    : isChosen
                                      ? "bg-danger-soft/70 text-ink"
                                      : "text-ink-muted",
                            )}
                        >
                            <span className="font-mono text-[10.5px] text-ink-soft">
                                {String.fromCharCode(65 + index)}
                            </span>
                            <span className="min-w-0 flex-1">{option}</span>
                            {isCorrect ? (
                                <CheckCircle
                                    size={14}
                                    weight="fill"
                                    className="mt-0.5 shrink-0 text-live"
                                    aria-hidden="true"
                                />
                            ) : isChosen ? (
                                <XCircle
                                    size={14}
                                    weight="fill"
                                    className="mt-0.5 shrink-0 text-danger"
                                    aria-hidden="true"
                                />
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

export default function StudentAssessment({
    course,
    assessment,
    knowledge,
}: AssessmentPageProps) {
    const [confirm, setConfirm] = useState<ConfirmRequest | null>(null);
    const form = useForm<{ answers: Record<string, number | null> }>({
        answers: {},
    });

    const answered = Object.values(form.data.answers).filter(
        (value) => value !== null && value !== undefined,
    ).length;
    const total = assessment.questions.length;
    const allAnswered = total > 0 && answered === total;

    function choose(questionId: string, index: number): void {
        form.setData("answers", {
            ...form.data.answers,
            [questionId]: index,
        });
    }

    function submit(): void {
        if (!allAnswered) {
            return;
        }

        form.post(assessment.submit_url, { preserveScroll: true });
    }

    function retake(): void {
        setConfirm({
            title: "Retake the final assessment?",
            description:
                "A fresh test is written from the course. Your previous result is replaced, but your learning map keeps the evidence it has already gathered.",
            confirmLabel: "Write a new test",
            onConfirm: () => router.post(assessment.retake_url),
        });
    }

    return (
        <>
            <Head title={`Final assessment · ${course.title}`} />

            <nav
                className="flex flex-wrap items-center gap-1.5 text-xs text-ink-muted"
                aria-label="Breadcrumb"
            >
                <Link href={routes.student.courses} className="hover:text-ink">
                    Courses
                </Link>
                <span aria-hidden="true">/</span>
                <Link href={course.url} className="hover:text-ink">
                    {course.title}
                </Link>
                <span aria-hidden="true">/</span>
                <span className="text-ink">Final assessment</span>
            </nav>

            {assessment.completed ? (
                <>
                    <header className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <div className="min-w-0">
                            <p className="eyebrow flex items-center gap-1.5">
                                <Trophy size={13} aria-hidden="true" />
                                Final assessment · {course.title}
                            </p>
                            <h1 className="page-title mt-1.5">
                                {assessment.passed
                                    ? "You passed the course"
                                    : "Here is where you stand"}
                            </h1>
                            <p className="page-sub max-w-[70ch]">
                                {assessment.summary ??
                                    "Your answers have been mapped back to the course concepts."}
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <span
                                    className={cn(
                                        "chip",
                                        assessment.passed
                                            ? "chip-live"
                                            : "chip-warn",
                                    )}
                                >
                                    {assessment.passed ? (
                                        <CheckCircle
                                            size={12}
                                            weight="fill"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <WarningCircle
                                            size={12}
                                            weight="fill"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {assessment.passed ? "Passed" : "Needs review"}
                                </span>
                                <span className="chip chip-neutral">
                                    {assessment.score ?? 0} of {assessment.total}{" "}
                                    correct
                                </span>
                                <span className="chip chip-neutral">
                                    {pluralize(
                                        assessment.weaknesses.length,
                                        "concept",
                                    )}{" "}
                                    to revisit
                                </span>
                            </div>
                        </div>

                        <div className="card flex items-center gap-4 p-4">
                            <ScoreRing percent={assessment.percent ?? 0} />
                            <div>
                                <p className="text-[12.5px] font-medium">
                                    {assessment.passed
                                        ? "Strong result"
                                        : "A useful map"}
                                </p>
                                <p className="meta mt-1 leading-relaxed">
                                    {assessment.passed
                                        ? "The course AI has marked the concepts you answered well as mastered."
                                        : "The concepts you missed are now marked for review in your learning map."}
                                </p>
                            </div>
                        </div>
                    </header>

                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <section
                            className="flex flex-col gap-4"
                            aria-labelledby="result-breakdown-heading"
                        >
                            <div className="card overflow-hidden">
                                <div className="card-head">
                                    <div>
                                        <p className="eyebrow">Result</p>
                                        <h2
                                            id="result-breakdown-heading"
                                            className="section-title mt-1"
                                        >
                                            Concepts to strengthen
                                        </h2>
                                    </div>
                                    <span className="chip chip-neutral">
                                        {assessment.weaknesses.length} found
                                    </span>
                                </div>
                                {assessment.weaknesses.length === 0 ? (
                                    <p className="flex items-start gap-2 px-4 py-4 text-[13px] leading-relaxed text-ink-muted">
                                        <CheckCircle
                                            size={16}
                                            weight="fill"
                                            className="mt-0.5 shrink-0 text-live"
                                            aria-hidden="true"
                                        />
                                        No weak concepts were found. Keep
                                        connecting these ideas to new lessons.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-line px-4">
                                        {assessment.weaknesses.map(
                                            (concept, index) => (
                                                <ConceptRow
                                                    key={`${concept.concept}-${index}`}
                                                    concept={concept}
                                                    tone="weak"
                                                />
                                            ),
                                        )}
                                    </ul>
                                )}
                            </div>

                            {assessment.strengths.length > 0 ? (
                                <div className="card overflow-hidden">
                                    <div className="card-head">
                                        <div>
                                            <p className="eyebrow">Strengths</p>
                                            <h2 className="section-title mt-1">
                                                Concepts you answered well
                                            </h2>
                                        </div>
                                    </div>
                                    <ul className="divide-y divide-line px-4">
                                        {assessment.strengths.map(
                                            (concept, index) => (
                                                <ConceptRow
                                                    key={`${concept.concept}-${index}`}
                                                    concept={concept}
                                                    tone="strong"
                                                />
                                            ),
                                        )}
                                    </ul>
                                </div>
                            ) : null}

                            <section
                                className="flex flex-col gap-3"
                                aria-labelledby="review-heading"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2
                                        id="review-heading"
                                        className="section-title"
                                    >
                                        Review every question
                                    </h2>
                                    <span className="meta">
                                        Correct answers and explanations are
                                        now visible.
                                    </span>
                                </div>
                                <ol className="flex flex-col gap-3">
                                    {assessment.questions.map(
                                        (question, index) => (
                                            <li key={question.id}>
                                                <p className="meta mb-1.5 font-mono">
                                                    Question {index + 1}
                                                </p>
                                                <ReviewQuestion
                                                    question={question}
                                                />
                                            </li>
                                        ),
                                    )}
                                </ol>
                            </section>

                            <div className="flex flex-wrap gap-2">
                                <Link
                                    href={course.url}
                                    className="btn btn-primary"
                                >
                                    Back to the course
                                    <ArrowRight
                                        size={15}
                                        weight="bold"
                                        aria-hidden="true"
                                    />
                                </Link>
                                <button
                                    type="button"
                                    onClick={retake}
                                    className="btn btn-outline"
                                >
                                    <ArrowClockwise
                                        size={15}
                                        aria-hidden="true"
                                    />
                                    Retake the assessment
                                </button>
                            </div>
                        </section>

                        <aside className="flex flex-col gap-4">
                            <KnowledgeMap overview={knowledge} compact />
                            <Link
                                href={course.url}
                                className="btn btn-quiet justify-start"
                            >
                                <ArrowLeft size={15} aria-hidden="true" />
                                Back to {course.title}
                            </Link>
                        </aside>
                    </div>
                </>
            ) : assessment.ready ? (
                <>
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0">
                            <p className="eyebrow flex items-center gap-1.5">
                                <Exam size={13} aria-hidden="true" />
                                Final assessment · {course.title}
                            </p>
                            <h1 className="page-title mt-1.5">
                                Show what you learned
                            </h1>
                            <p className="page-sub max-w-[70ch]">
                                Answer all {total} questions. Your result is
                                mapped back to the concepts in your learning
                                map, so a wrong answer becomes a useful next
                                step rather than just a score.
                            </p>
                        </div>
                        <span className="chip chip-brand">
                            <Target size={12} aria-hidden="true" />
                            {total} questions
                        </span>
                    </header>

                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <section
                            className="flex flex-col gap-4"
                            aria-labelledby="questions-heading"
                        >
                            <h2 id="questions-heading" className="sr-only">
                                Assessment questions
                            </h2>
                            <ol className="flex flex-col gap-4">
                                {assessment.questions.map(
                                    (question, index) => {
                                        const selected =
                                            form.data.answers[question.id];

                                        return (
                                            <li
                                                key={question.id}
                                                className="card overflow-hidden"
                                            >
                                                <div className="border-b border-line px-4 py-3.5">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="chip chip-neutral">
                                                            Question{" "}
                                                            {index + 1}
                                                        </span>
                                                        {question.concept ? (
                                                            <span className="chip chip-brand">
                                                                {
                                                                    question.concept
                                                                }
                                                            </span>
                                                        ) : null}
                                                    </div>
                                                    <p className="mt-2 text-[14px] font-medium leading-relaxed">
                                                        {question.prompt}
                                                    </p>
                                                </div>
                                                <div className="flex flex-col gap-2 px-4 py-3.5">
                                                    {question.options.map(
                                                        (_, optionIndex) => (
                                                            <OptionRow
                                                                key={
                                                                    optionIndex
                                                                }
                                                                question={
                                                                    question
                                                                }
                                                                index={
                                                                    optionIndex
                                                                }
                                                                selected={
                                                                    selected ===
                                                                    optionIndex
                                                                }
                                                                onSelect={() =>
                                                                    choose(
                                                                        question.id,
                                                                        optionIndex,
                                                                    )
                                                                }
                                                            />
                                                        ),
                                                    )}
                                                </div>
                                            </li>
                                        );
                                    },
                                )}
                            </ol>
                        </section>

                        <aside className="flex flex-col gap-4 lg:sticky lg:top-20">
                            <section className="card overflow-hidden">
                                <div className="card-head">
                                    <div>
                                        <p className="eyebrow">Your paper</p>
                                        <h2 className="section-title mt-1">
                                            {answered} of {total} answered
                                        </h2>
                                    </div>
                                    <span
                                        className={cn(
                                            "chip",
                                            allAnswered
                                                ? "chip-live"
                                                : "chip-neutral",
                                        )}
                                    >
                                        {allAnswered ? (
                                            <CheckCircle
                                                size={12}
                                                weight="fill"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <CircleNotch
                                                size={12}
                                                aria-hidden="true"
                                            />
                                        )}
                                        {allAnswered
                                            ? "Ready"
                                            : "In progress"}
                                    </span>
                                </div>
                                <div className="px-4 py-4">
                                    <div
                                        className="h-2 overflow-hidden rounded-full bg-surface-sunken"
                                        role="progressbar"
                                        aria-valuenow={answered}
                                        aria-valuemin={0}
                                        aria-valuemax={total}
                                        aria-label="Questions answered"
                                    >
                                        <div
                                            className="h-full rounded-full bg-brand transition-[width]"
                                            style={{
                                                width: `${total > 0 ? Math.round((answered / total) * 100) : 0}%`,
                                            }}
                                        />
                                    </div>
                                    <p className="meta mt-2">
                                        {allAnswered
                                            ? "Everything is answered. Submit when you are ready."
                                            : `${total - answered} question${total - answered === 1 ? "" : "s"} still need an answer.`}
                                    </p>
                                    <button
                                        type="button"
                                        onClick={submit}
                                        disabled={!allAnswered || form.processing}
                                        className="btn btn-primary mt-3 w-full justify-center"
                                    >
                                        {form.processing ? (
                                            <CircleNotch
                                                size={15}
                                                className="animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <CheckCircle
                                                size={15}
                                                aria-hidden="true"
                                            />
                                        )}
                                        Submit assessment
                                    </button>
                                    {form.errors.answers ? (
                                        <p className="error">{form.errors.answers}</p>
                                    ) : null}
                                </div>
                            </section>

                            <KnowledgeMap overview={knowledge} compact />

                            <Link
                                href={course.url}
                                className="btn btn-quiet justify-start"
                            >
                                <ArrowLeft size={15} aria-hidden="true" />
                                Back to {course.title}
                            </Link>
                        </aside>
                    </div>
                </>
            ) : (
                <div className="card flex flex-col items-start gap-3 p-5">
                    <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-warn-soft text-warn">
                        <Brain size={19} aria-hidden="true" />
                    </span>
                    <div>
                        <h1 className="text-[18px] font-semibold">
                            The assessment is not ready
                        </h1>
                        <p className="mt-1 max-w-[65ch] text-[13px] leading-relaxed text-ink-muted">
                            {assessment.status === "failed"
                                ? "The course AI could not write the test. Return to the course and try again."
                                : "The course AI is still writing your questions. Return to the course and refresh in a moment."}
                        </p>
                    </div>
                    <Link href={course.url} className="btn btn-primary">
                        <ArrowLeft size={15} aria-hidden="true" />
                        Back to {course.title}
                    </Link>
                </div>
            )}

            <ConfirmDialog request={confirm} onClose={() => setConfirm(null)} />
        </>
    );
}
