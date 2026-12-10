import { Head } from '@inertiajs/react';

import AssistantChat from '@/components/assistant/AssistantChat';

interface AdminAssistantProps {
    chat_url: string;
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

export default function AdminAssistant({ chat_url: chatUrl, snapshot }: AdminAssistantProps) {
    return (
        <>
            <Head title="Assistant" />

            <header>
                <h1 className="page-title">Assistant</h1>
                <p className="page-sub">
                    Ask about the platform — accounts, courses, classes, payments, payouts and live
                    sessions. Answers come from a live snapshot of totals, recomputed on every question; for
                    record-level detail the answer points you to the right console screen.
                </p>
            </header>

            <AssistantChat
                url={chatUrl}
                title="System assistant"
                subtitle="Read-only · aggregates recomputed on every answer"
                welcome="Ask me about the system — for example “how many users joined this week?”, “how much have payouts moved?”. I answer from live totals and point you to the screen for anything record-level."
                starters={[
                    'Give me the platform overview',
                    'How are payments and payouts looking?',
                ]}
                sourcesLabel="Snapshot section"
            />
        </>
    );
}
