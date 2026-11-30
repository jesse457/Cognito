import { ArrowRight, Brain, CheckCircle, Circle, WarningCircle } from "@phosphor-icons/react";
import { Link } from "@inertiajs/react";
import { cn } from "@/lib/utils";
import type {
    KnowledgeNodeView,
    KnowledgeOverview,
    KnowledgeStatus,
} from "@/types";

interface KnowledgeMapProps {
    overview: KnowledgeOverview | null;
    className?: string;
    compact?: boolean;
}

const STATUS_STYLE: Record<
    KnowledgeStatus,
    { chip: string; bar: string; icon: typeof Circle }
> = {
    mastered: {
        chip: "bg-live-soft text-live",
        bar: "bg-live",
        icon: CheckCircle,
    },
    learning: {
        chip: "bg-brand-soft text-brand",
        bar: "bg-brand",
        icon: Circle,
    },
    weak: {
        chip: "bg-warn-soft text-warn",
        bar: "bg-warn",
        icon: WarningCircle,
    },
    unseen: {
        chip: "bg-surface-sunken text-ink-soft",
        bar: "bg-line-strong",
        icon: Circle,
    },
};

function MasteryBar({
    value,
    status,
}: {
    value: number;
    status: KnowledgeStatus;
}) {
    return (
        <div
            className="h-1 overflow-hidden rounded-full bg-surface-sunken"
            role="progressbar"
            aria-valuenow={value}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div
                className={cn(
                    "h-full rounded-full transition-[width] duration-500",
                    STATUS_STYLE[status].bar,
                )}
                style={{ width: `${Math.max(2, value)}%` }}
            />
        </div>
    );
}

function NodeRow({ node }: { node: KnowledgeNodeView }) {
    const style = STATUS_STYLE[node.status];
    const Icon = style.icon;

    return (
        <li className="py-2.5">
            <div className="flex items-start justify-between gap-2">
                <div className="flex min-w-0 items-start gap-2">
                    <Icon
                        size={14}
                        weight={
                            node.status === "mastered" ? "fill" : "regular"
                        }
                        className="mt-0.5 shrink-0 text-ink-soft"
                        aria-hidden="true"
                    />
                    <div className="min-w-0">
                        <p className="truncate text-[12.5px] font-medium text-ink">
                            {node.title}
                        </p>
                        <p className="meta mt-0.5">
                            {node.status_label} · {node.mastery}%
                        </p>
                    </div>
                </div>
                {node.url ? (
                    <Link
                        href={node.url}
                        className="mt-0.5 shrink-0 rounded-md p-1 text-ink-soft transition hover:bg-surface-sunken hover:text-ink"
                        aria-label={`Open ${node.title}`}
                    >
                        <ArrowRight size={13} aria-hidden="true" />
                    </Link>
                ) : null}
            </div>
            <div className="mt-2 pl-[22px]">
                <MasteryBar value={node.mastery} status={node.status} />
            </div>
        </li>
    );
}

export default function KnowledgeMap({
    overview,
    className,
    compact = false,
}: KnowledgeMapProps) {
    if (overview === null || overview.counts.total === 0) {
        return null;
    }

    const { counts, current } = overview;
    const review = [...overview.weak, ...overview.learning].slice(
        0,
        compact ? 4 : 6,
    );

    return (
        <section
            className={cn("card overflow-hidden", className)}
            aria-labelledby="knowledge-map-heading"
        >
            <div className="card-head">
                <div>
                    <p className="eyebrow flex items-center gap-1.5">
                        <Brain size={13} aria-hidden="true" />
                        Your learning map
                    </p>
                    <h2
                        id="knowledge-map-heading"
                        className="section-title mt-1"
                    >
                        What you know so far
                    </h2>
                </div>
                <span className="chip chip-neutral">
                    {counts.mastered}/{counts.total} mastered
                </span>
            </div>

            <div className="grid grid-cols-4 gap-px border-b border-line bg-line">
                {(
                    [
                        ["mastered", counts.mastered, "Mastered"],
                        ["learning", counts.learning, "Building"],
                        ["weak", counts.weak, "Review"],
                        ["unseen", counts.unseen, "New"],
                    ] as const
                ).map(([status, value, label]) => (
                    <div key={status} className="bg-surface px-3 py-2.5">
                        <p className="text-[17px] leading-none font-semibold tabular-nums text-ink">
                            {value}
                        </p>
                        <p className="meta mt-1 text-[10.5px]">{label}</p>
                    </div>
                ))}
            </div>

            {current ? (
                <div className="border-b border-line px-4 py-3.5">
                    <div className="flex items-center justify-between gap-2">
                        <p className="eyebrow">This lesson</p>
                        <span
                            className={cn(
                                "chip",
                                STATUS_STYLE[current.status].chip,
                            )}
                        >
                            {current.status_label}
                        </span>
                    </div>
                    <p className="mt-1.5 text-[13px] font-semibold">
                        {current.title}
                    </p>
                    <p className="mt-1 line-clamp-2 text-[12px] leading-relaxed text-ink-muted">
                        {current.summary}
                    </p>
                    <div className="mt-2.5 flex items-center gap-2">
                        <div className="flex-1">
                            <MasteryBar
                                value={current.mastery}
                                status={current.status}
                            />
                        </div>
                        <span className="font-mono text-[11px] tabular-nums text-ink-muted">
                            {current.mastery}%
                        </span>
                    </div>
                </div>
            ) : null}

            {review.length > 0 ? (
                <div className="px-4 py-2">
                    <p className="eyebrow pt-1.5">Concepts to strengthen</p>
                    <ul className="divide-y divide-line">
                        {review.map((node) => (
                            <NodeRow key={node.id} node={node} />
                        ))}
                    </ul>
                </div>
            ) : (
                <div className="px-4 py-4">
                    <p className="text-[12.5px] leading-relaxed text-ink-muted">
                        Finish a lesson and its concept will appear here with
                        your first mastery score.
                    </p>
                </div>
            )}

            {!compact && overview.mastered.length > 0 ? (
                <div className="border-t border-line px-4 py-2">
                    <p className="eyebrow pt-1.5">Mastered</p>
                    <ul className="divide-y divide-line">
                        {overview.mastered.slice(0, 4).map((node) => (
                            <NodeRow key={node.id} node={node} />
                        ))}
                    </ul>
                </div>
            ) : null}
        </section>
    );
}
