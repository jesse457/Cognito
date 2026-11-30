import {
    ArrowRight,
    CheckCircle,
    CircleNotch,
    Exam,
    LockKey,
    Target,
    WarningCircle,
} from "@phosphor-icons/react";
import { Link } from "@inertiajs/react";
import { cn } from "@/lib/utils";
import type { CourseAssessmentSummary } from "@/types";

interface AssessmentCardProps {
    assessment: CourseAssessmentSummary | null;
    courseCompleted: boolean;
    className?: string;
}

function ScoreDial({ percent }: { percent: number }) {
    return (
        <div
            className="relative flex h-16 w-16 shrink-0 items-center justify-center rounded-full"
            style={{
                background: `conic-gradient(var(--color-brand) ${percent}%, var(--color-surface-sunken) ${percent}% 100%)`,
            }}
            role="img"
            aria-label={`${percent} percent`}
        >
            <span className="flex h-[52px] w-[52px] items-center justify-center rounded-full bg-surface text-[15px] font-semibold tabular-nums">
                {percent}%
            </span>
        </div>
    );
}

export default function AssessmentCard({
    assessment,
    courseCompleted,
    className,
}: AssessmentCardProps) {
    if (assessment === null) {
        return (
            <section
                className={cn("card overflow-hidden", className)}
                aria-labelledby="assessment-card-heading"
            >
                <div className="card-head">
                    <div>
                        <p className="eyebrow flex items-center gap-1.5">
                            <Exam size={13} aria-hidden="true" />
                            Final assessment
                        </p>
                        <h2
                            id="assessment-card-heading"
                            className="section-title mt-1"
                        >
                            Prove what you learned
                        </h2>
                    </div>
                    <span className="chip chip-neutral">
                        <LockKey size={12} aria-hidden="true" />
                        Locked
                    </span>
                </div>
                <div className="px-4 py-4">
                    <p className="text-[12.5px] leading-relaxed text-ink-muted">
                        {courseCompleted
                            ? "Your assessment is being prepared. Refresh in a moment."
                            : "Finish every lesson to unlock an AI-written test. Your answers update the concepts in your learning map."}
                    </p>
                </div>
            </section>
        );
    }

    const generating = assessment.status === "generating";
    const failed = assessment.status === "failed";

    return (
        <section
            className={cn("card overflow-hidden", className)}
            aria-labelledby="assessment-card-heading"
        >
            <div className="card-head">
                <div>
                    <p className="eyebrow flex items-center gap-1.5">
                        <Exam size={13} aria-hidden="true" />
                        Final assessment
                    </p>
                    <h2
                        id="assessment-card-heading"
                        className="section-title mt-1"
                    >
                        {assessment.completed
                            ? assessment.passed
                                ? "Course passed"
                                : "Ready for another attempt"
                            : generating
                              ? "Writing your test"
                              : failed
                                ? "The test could not be written"
                                : "Your test is ready"}
                    </h2>
                </div>
                <span
                    className={cn(
                        "chip",
                        assessment.completed
                            ? assessment.passed
                                ? "chip-live"
                                : "chip-warn"
                            : failed
                              ? "chip-danger"
                              : generating
                                ? "chip-neutral"
                                : "chip-brand",
                    )}
                >
                    {generating ? (
                        <CircleNotch
                            size={12}
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    ) : assessment.completed ? (
                        assessment.passed ? (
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
                        )
                    ) : (
                        <Target size={12} aria-hidden="true" />
                    )}
                    {assessment.status_label}
                </span>
            </div>

            <div className="px-4 py-4">
                {assessment.completed && assessment.percent !== null ? (
                    <div className="flex items-center gap-3">
                        <ScoreDial percent={assessment.percent} />
                        <div className="min-w-0">
                            <p className="text-[13px] font-semibold text-ink">
                                {assessment.score ?? 0} of {assessment.total}{" "}
                                correct
                            </p>
                            <p className="meta mt-0.5">
                                {assessment.weaknesses_count > 0
                                    ? `${assessment.weaknesses_count} concept${assessment.weaknesses_count === 1 ? "" : "s"} to review`
                                    : "No weak concepts found"}
                            </p>
                            {assessment.summary ? (
                                <p className="mt-1.5 line-clamp-2 text-[12px] leading-relaxed text-ink-muted">
                                    {assessment.summary}
                                </p>
                            ) : null}
                        </div>
                    </div>
                ) : (
                    <p className="text-[12.5px] leading-relaxed text-ink-muted">
                        {generating
                            ? "The course AI is reading your lessons and writing questions that map back to your learning graph."
                            : failed
                              ? "Something interrupted the generation. Open the assessment page to try again."
                              : `${assessment.total} questions across the course. Correct answers strengthen concepts; misses move them into review.`}
                    </p>
                )}

                {assessment.available ? (
                    <Link
                        href={assessment.url}
                        className="btn btn-primary mt-3 w-full justify-center"
                    >
                        {assessment.completed
                            ? "Review results"
                            : "Take the assessment"}
                        <ArrowRight
                            size={15}
                            weight="bold"
                            aria-hidden="true"
                        />
                    </Link>
                ) : null}
            </div>
        </section>
    );
}
