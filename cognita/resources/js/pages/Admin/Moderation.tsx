import { Head, router } from '@inertiajs/react';
import { ArrowRight, ShieldCheck } from '@phosphor-icons/react';
import { useState, type FormEvent } from 'react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import Pagination from '@/components/ui/Pagination';
import SearchInput from '@/components/ui/SearchInput';
import Select from '@/components/ui/Select';
import Stat from '@/components/ui/Stat';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

type StatusFilter = 'pending' | 'reviewed' | 'clean' | 'all';
type FlagKind = 'question' | 'answer';
type Decision = 'allow' | 'hide';

interface FlagRow {
    id: number;
    kind: FlagKind;
    risk: number;
    decision: Decision;
    status: string;
    labels: string[];
    reasons: string[];
    engine: string;
    provider: string | null;
    snapshot: {
        title: string;
        excerpt: string;
        author: string;
        group: string | null;
        question_title: string | null;
        photos: number;
    };
    content_hidden: boolean;
    content_missing: boolean;
    created_at: string;
    reviewed_at: string | null;
    reviewer: string | null;
    review_note: string | null;
}

interface ModerationProps {
    filters: { status: StatusFilter; kind: string; q: string };
    counts: { pending: number; hidden: number; reviewed_today: number; total: number };
    flags: Paginated<FlagRow>;
}

const STATUS_OPTIONS = [
    { value: 'pending', label: 'Needs review' },
    { value: 'reviewed', label: 'Reviewed' },
    { value: 'clean', label: 'Cleared' },
    { value: 'all', label: 'Everything' },
];

const KIND_OPTIONS = [
    { value: 'all', label: 'All content' },
    { value: 'question', label: 'Posts' },
    { value: 'answer', label: 'Answers' },
];

function riskTone(decision: Decision): string {
    return decision === 'hide' ? 'chip chip-danger' : 'chip chip-neutral';
}

function kindLabel(kind: FlagKind): string {
    return kind === 'answer' ? 'Answer' : 'Post';
}

export default function AdminModeration({ filters, counts, flags }: ModerationProps) {
    const [term, setTerm] = useState(filters.q);
    const [confirming, setConfirming] = useState<number | null>(null);

    function filter(event: FormEvent): void {
        event.preventDefault();
        router.get(
            routes.admin.moderation.index,
            { q: term, status: filters.status, kind: filters.kind },
            { preserveState: true, preserveScroll: true },
        );
    }

    function changeFilter(key: 'status' | 'kind', value: string): void {
        router.get(
            routes.admin.moderation.index,
            { q: filters.q, status: key === 'status' ? value : filters.status, kind: key === 'kind' ? value : filters.kind },
            { preserveState: true, preserveScroll: true },
        );
    }

    function act(flag: FlagRow, action: 'dismiss' | 'confirm' | 'restore'): void {
        router.patch(routes.admin.moderation.update(flag.id), { action }, { preserveScroll: true });
    }

    function remove(flag: FlagRow): void {
        router.delete(routes.admin.moderation.destroy(flag.id), {
            preserveScroll: true,
            onFinish: () => setConfirming(null),
        });
    }

    return (
        <>
            <Head title="Moderation" />

            <header>
                <h1 className="page-title">Community moderation</h1>
                <p className="page-sub">
                    Every post and answer is screened by AI as it arrives. High-risk content is hidden immediately;
                    these are the decisions waiting for a person to confirm them.
                </p>
            </header>

            <section className="kpi-row grid-cols-2 xl:grid-cols-4" aria-label="Moderation counts">
                <Stat label="Needs review" value={counts.pending} hint={pluralize(counts.pending, 'flag') + ' waiting'} />
                <Stat label="Hidden" value={counts.hidden} hint="Content kept out of the feed" />
                <Stat label="Reviewed today" value={counts.reviewed_today} hint="Decisions made by an administrator" />
                <Stat label="Assessments" value={counts.total} hint="Every scan, including cleared content" />
            </section>

            <section className="card">
                <div className="card-head flex-wrap gap-3">
                    <div>
                        <h2 className="section-title">Review queue</h2>
                        <p className="meta mt-0.5">Newest assessments first. The snapshot shows what was judged.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <form onSubmit={filter} className="flex items-center gap-2">
                            <SearchInput
                                value={term}
                                onChange={setTerm}
                                placeholder="Search snapshots"
                                ariaLabel="Search moderation snapshots"
                            />
                            <Button type="submit" variant="outline">
                                Search
                            </Button>
                        </form>
                        <Select
                            value={filters.status}
                            options={STATUS_OPTIONS}
                            onChange={(value) => changeFilter('status', value)}
                            size="sm"
                            ariaLabel="Filter by review status"
                        />
                        <Select
                            value={filters.kind}
                            options={KIND_OPTIONS}
                            onChange={(value) => changeFilter('kind', value)}
                            size="sm"
                            ariaLabel="Filter by content type"
                        />
                    </div>
                </div>

                {flags.data.length === 0 ? (
                    <EmptyState
                        title="Nothing here"
                        body="No assessments match these filters. Cleared content is kept for the audit trail, so try “Everything”."
                    />
                ) : (
                    <ul className="divide-y divide-line">
                        {flags.data.map((flag) => (
                            <li key={flag.id} className="flex flex-wrap items-start gap-4 px-4 py-4">
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className={riskTone(flag.decision)}>risk {flag.risk}</span>
                                        <span className="chip chip-neutral">{kindLabel(flag.kind)}</span>
                                        <span className="meta">
                                            {flag.created_at} · {flag.engine}
                                            {flag.provider ? ` + ${flag.provider}` : ''}
                                        </span>
                                        {flag.content_hidden ? <span className="chip chip-danger">Hidden</span> : null}
                                        {flag.status !== 'pending' ? (
                                            <span className="chip chip-brand">{flag.status}</span>
                                        ) : null}
                                    </div>

                                    <p className="mt-2 text-[14px] font-medium text-ink">{flag.snapshot.title}</p>
                                    <p className="mt-1 line-clamp-2 text-[13px] leading-relaxed text-ink-muted">
                                        {flag.snapshot.excerpt}
                                    </p>
                                    <p className="meta mt-1.5">
                                        By {flag.snapshot.author}
                                        {flag.snapshot.group ? ` · ${flag.snapshot.group}` : ''}
                                        {flag.snapshot.question_title ? ` · on “${flag.snapshot.question_title}”` : ''}
                                    </p>

                                    {flag.labels.length > 0 ? (
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            {flag.labels.map((label) => (
                                                <span key={label} className="tag">
                                                    {label}
                                                </span>
                                            ))}
                                        </div>
                                    ) : null}

                                    {flag.reasons.length > 0 ? (
                                        <p className="mt-2 text-[12px] leading-relaxed text-ink-soft">
                                            {flag.reasons.join(' ')}
                                        </p>
                                    ) : null}

                                    {flag.reviewer ? (
                                        <p className="meta mt-2">
                                            {flag.status} by {flag.reviewer}
                                            {flag.reviewed_at ? ` · ${flag.reviewed_at}` : ''}
                                            {flag.review_note ? ` — ${flag.review_note}` : ''}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="flex w-full shrink-0 flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                                    {flag.content_missing ? (
                                        <span className="meta">Content removed</span>
                                    ) : (
                                        <>
                                            <Button
                                                size="sm"
                                                variant="quiet"
                                                onClick={() => act(flag, 'dismiss')}
                                                disabled={flag.status === 'dismissed'}
                                            >
                                                Dismiss
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => act(flag, 'confirm')}
                                                disabled={flag.status === 'hidden'}
                                            >
                                                Keep hidden
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="tonal"
                                                onClick={() => act(flag, 'restore')}
                                                disabled={flag.status === 'restored' || !flag.content_hidden}
                                            >
                                                Restore
                                            </Button>
                                            {confirming === flag.id ? (
                                                <span className="flex items-center gap-1.5">
                                                    <span className="text-[12px] text-ink-muted">Delete?</span>
                                                    <Button size="sm" variant="quiet" onClick={() => setConfirming(null)}>
                                                        No
                                                    </Button>
                                                    <Button size="sm" variant="danger" onClick={() => remove(flag)}>
                                                        Yes
                                                    </Button>
                                                </span>
                                            ) : (
                                                <Button size="sm" variant="quiet" onClick={() => setConfirming(flag.id)}>
                                                    Delete
                                                </Button>
                                            )}
                                        </>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <div className="border-t border-line px-4 py-3">
                    <Pagination paginator={flags} />
                </div>

                <div className="flex items-center gap-2 border-t border-line bg-surface-sunken/40 px-4 py-3">
                    <ShieldCheck size={15} className="text-brand" aria-hidden="true" />
                    <p className="text-[12px] leading-relaxed text-ink-muted">
                        The configured AI model judges the text and every attached photo in one call. A post at or above
                        the threshold is hidden before anyone in the community sees it.
                    </p>
                    <ArrowRight size={14} className="ml-auto shrink-0 text-ink-soft" aria-hidden="true" />
                </div>
            </section>
        </>
    );
}
