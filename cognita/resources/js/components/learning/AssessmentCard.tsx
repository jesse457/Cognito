import { ArrowRight, CheckCircle, Exam, Hourglass, Target, WarningCircle } from '@phosphor-icons/react';
import { Link } from '@inertiajs/react';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { LessonAssessmentSummary } from '@/types';

interface AssessmentCardProps {
    assessment: LessonAssessmentSummary | null;
    className?: string;
}

/**
 * Shows the status of the lesson check for a lesson.
 *
 * When the check is not ready, the card states that the questions are being
 * prepared. When it is ready, the card shows the score and pass mark, and a
 * link to take, retry, or review the check.
 *
 * @param props - Assessment summary and card classes.
 * @param props.assessment - The lesson assessment summary, or null when there is no assessment to show.
 * @param props.className - Optional extra classes for the card.
 * @returns The assessment card, or null when assessment is null.
 */
export default function AssessmentCard({ assessment, className }: AssessmentCardProps) {
    if (assessment === null) {
        return null;
    }

    if (!assessment.available) {
        return (
            <section className={cn('card overflow-hidden', className)} aria-labelledby="assessment-card-heading">
                <div className="card-head">
                    <div>
                        <p className="eyebrow flex items-center gap-1.5">
                            <Exam size={13} aria-hidden="true" />
                            Lesson check
                        </p>
                        <h2 id="assessment-card-heading" className="section-title mt-1">
                            Your check is being prepared.
                        </h2>
                    </div>
                    <span className="chip chip-neutral">
                        <Hourglass size={12} aria-hidden="true" />
                        Preparing
                    </span>
                </div>

                <div className="px-4 py-4">
                    <p className="text-[12.5px] leading-relaxed text-ink-muted">
                        The AI is writing this lesson&apos;s questions in the background. You can read the lesson
                        now; this card updates automatically when the check is ready.
                    </p>
                </div>
            </section>
        );
    }

    const passed = assessment.passed;
    const attempted = assessment.attempted;

    return (
        <section className={cn('card overflow-hidden', className)} aria-labelledby="assessment-card-heading">
            <div className="card-head">
                <div>
                    <p className="eyebrow flex items-center gap-1.5">
                        <Exam size={13} aria-hidden="true" />
                        Lesson check
                    </p>
                    <h2 id="assessment-card-heading" className="section-title mt-1">
                        {passed ? 'Passed' : attempted ? 'Try again' : 'The check is ready.'}
                    </h2>
                </div>
                <span
                    className={cn(
                        'chip',
                        passed ? 'chip-live' : attempted ? 'chip-warn' : 'chip-brand',
                    )}
                >
                    {passed ? (
                        <CheckCircle size={12} weight="fill" aria-hidden="true" />
                    ) : attempted ? (
                        <WarningCircle size={12} weight="fill" aria-hidden="true" />
                    ) : (
                        <Target size={12} aria-hidden="true" />
                    )}
                    {passed ? 'Complete' : attempted ? 'Review needed' : `${assessment.total} questions`}
                </span>
            </div>

            <div className="px-4 py-4">
                <p className="text-[12.5px] leading-relaxed text-ink-muted">
                    {passed
                        ? `You scored ${assessment.score ?? 0} of ${assessment.total}. The next lesson is open.`
                        : attempted
                          ? `You scored ${assessment.percent ?? 0}% and need ${assessment.pass_percent}% to continue. Review the lesson and try again.`
                          : `Answer ${assessment.total} short questions. You need ${assessment.pass_percent}% to open the next lesson.`}
                </p>

                <Link href={routes.student.assessment.show(assessment.lesson_id)} className="btn btn-primary mt-3 w-full justify-center">
                    {passed ? 'Review answers' : attempted ? 'Retry the check' : 'Take the check'}
                    <ArrowRight size={14} weight="bold" aria-hidden="true" />
                </Link>
            </div>
        </section>
    );
}
