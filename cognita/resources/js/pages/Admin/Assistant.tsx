import { Head } from '@inertiajs/react';
import { routes } from '@/lib/routes';

import AssistantChat from '@/components/assistant/AssistantChat';

/**
 * Props for the admin assistant page.
 *
 * @property snapshot - Current totals for users, courses, classes, enrollments, payments, payouts, and sessions.
 */
interface AdminAssistantProps {
    snapshot: {
        users: { total: number; students: number; instructors: number; admins: number; suspended: number; new_last_7_days: number };
        courses: { total: number; published: number; draft: number; archived: number; paid: number };
        classrooms: number;
        enrollments: { total: number; active: number; completed: number; awaiting_payment_confirmation: number };
        payments: { succeeded_cents: number; pending: number; failed: number };
        payouts: { pending: number; in_transit: number; paid: number; failed: number };
        sessions: { total: number; live_now: number; scheduled: number };
    };
}

/**
 * The admin assistant page.
 *
 * The assistant answers questions about platform totals. It does not
 * edit records. For record-level detail, it directs the user to the
 * relevant admin page.
 *
 * @param props.snapshot - Current platform totals used by the assistant.
 * @returns The assistant chat page.
 */
export default function AdminAssistant({ snapshot }: AdminAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    Ask about the platform. Topics include accounts, courses, classes, payments, payouts and live
                    sessions. Answers come from a current snapshot of totals that is recomputed for every question. For
                    record-level detail, the answer points you to the relevant admin page.
                </p>
            </header>

            <AssistantChat
                url={routes.admin.assistantChat}
                title="System assistant"
                subtitle="Read-only · aggregates recomputed on every answer"
                welcome="Ask me about the system. For example, you can ask how many users joined this week or how much have payouts moved. I answer from current totals. For record-level detail, I point you to the relevant admin page."
                starters={[
                    'Give me the platform overview',
                    'How are payments and payouts looking?',
                ]}
                sourcesLabel="Snapshot section"
            />
        </>
    );
}
