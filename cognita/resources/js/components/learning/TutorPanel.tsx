import {
    ArrowUp,
    Lightbulb,
    Robot,
    Sparkle,
    User,
} from "@phosphor-icons/react";
import { useEffect, useRef, useState } from "react";
import type { FormEvent, KeyboardEvent } from "react";
import { postJson } from "@/lib/http";
import { cn } from "@/lib/utils";
import { reportError, useToast } from "@/components/ui/Toast";
import type { KnowledgeNodeView, TutorAnswerView } from "@/types";

interface TutorPanelProps {
    url: string;
    lessonTitle: string;
    current: KnowledgeNodeView | null;
    className?: string;
}

interface Message {
    id: number;
    role: "student" | "tutor";
    text: string;
    source?: "ai" | "local";
}

const SUGGESTIONS = [
    "Explain this lesson simply",
    "Give me a concrete example",
    "What should I review first?",
    "Quiz me on this lesson",
];

export default function TutorPanel({
    url,
    lessonTitle,
    current,
    className,
}: TutorPanelProps) {
    const toast = useToast();
    const [messages, setMessages] = useState<Message[]>([
        {
            id: 0,
            role: "tutor",
            text: `Ask me anything about “${lessonTitle}”. I can see your learning map, so I will start from what you already know and point out what is worth reviewing.`,
            source: "local",
        },
    ]);
    const [question, setQuestion] = useState("");
    const [pending, setPending] = useState(false);
    const nextId = useRef(1);
    const scrollRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const node = scrollRef.current;

        if (node !== null) {
            node.scrollTo({ top: node.scrollHeight, behavior: "smooth" });
        }
    }, [messages, pending]);

    async function ask(value: string): Promise<void> {
        const text = value.trim();

        if (text.length < 2 || pending) {
            return;
        }

        setQuestion("");
        setPending(true);
        setMessages((currentMessages) => [
            ...currentMessages,
            { id: nextId.current++, role: "student", text },
        ]);

        try {
            const answer = await postJson<TutorAnswerView>(url, {
                question: text,
            });

            setMessages((currentMessages) => [
                ...currentMessages,
                {
                    id: nextId.current++,
                    role: "tutor",
                    text: answer.answer,
                    source: answer.source,
                },
            ]);
        } catch (error) {
            reportError(toast.push, error);
            setMessages((currentMessages) => [
                ...currentMessages,
                {
                    id: nextId.current++,
                    role: "tutor",
                    text: "I could not answer that just now. Try asking again, or rephrase it in one sentence.",
                },
            ]);
        } finally {
            setPending(false);
        }
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        void ask(question);
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>): void {
        if (event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            void ask(question);
        }
    }

    return (
        <section
            className={cn(
                "card flex min-h-[420px] flex-col overflow-hidden",
                className,
            )}
            aria-labelledby="tutor-heading"
        >
            <div className="card-head">
                <div>
                    <p className="eyebrow flex items-center gap-1.5">
                        <Sparkle
                            size={13}
                            weight="fill"
                            className="text-brand"
                            aria-hidden="true"
                        />
                        AI study tutor
                    </p>
                    <h2 id="tutor-heading" className="section-title mt-1">
                        Work through it with me
                    </h2>
                </div>
                <span className="chip chip-brand">
                    <Robot size={12} aria-hidden="true" />
                    Graph-aware
                </span>
            </div>

            <div
                ref={scrollRef}
                className="flex max-h-[430px] flex-1 flex-col gap-3 overflow-y-auto px-4 py-4"
                aria-live="polite"
            >
                {messages.map((message) => {
                    const mine = message.role === "student";

                    return (
                        <div
                            key={message.id}
                            className={cn(
                                "flex items-start gap-2.5",
                                mine && "flex-row-reverse",
                            )}
                        >
                            <span
                                className={cn(
                                    "mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg",
                                    mine
                                        ? "bg-ink text-canvas"
                                        : "bg-brand-soft text-brand",
                                )}
                                aria-hidden="true"
                            >
                                {mine ? (
                                    <User size={14} weight="fill" />
                                ) : (
                                    <Robot size={14} weight="fill" />
                                )}
                            </span>
                            <div
                                className={cn(
                                    "max-w-[88%] rounded-xl px-3.5 py-2.5",
                                    mine
                                        ? "bg-ink text-canvas"
                                        : "bg-surface-sunken text-ink",
                                )}
                            >
                                <p className="text-[12.5px] leading-relaxed whitespace-pre-wrap">
                                    {message.text}
                                </p>
                                {!mine && message.source ? (
                                    <p
                                        className={cn(
                                            "mt-1.5 text-[10.5px] font-medium",
                                            mine
                                                ? "text-canvas/70"
                                                : "text-ink-soft",
                                        )}
                                    >
                                        {message.source === "ai"
                                            ? "Course AI"
                                            : "Study note"}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    );
                })}

                {pending ? (
                    <div className="flex items-start gap-2.5">
                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand">
                            <Robot size={14} weight="fill" aria-hidden="true" />
                        </span>
                        <div className="rounded-xl bg-surface-sunken px-3.5 py-3">
                            <span className="flex items-center gap-1">
                                {[0, 150, 300].map((delay) => (
                                    <span
                                        key={delay}
                                        className="h-1.5 w-1.5 animate-pulse rounded-full bg-ink-soft"
                                        style={{ animationDelay: `${delay}ms` }}
                                    />
                                ))}
                            </span>
                        </div>
                    </div>
                ) : null}
            </div>

            {current ? (
                <div className="border-t border-line bg-surface-sunken/40 px-4 py-2.5">
                    <p className="flex items-center gap-1.5 text-[11.5px] text-ink-muted">
                        <Lightbulb
                            size={13}
                            className="text-warn"
                            aria-hidden="true"
                        />
                        This lesson is{" "}
                        <span className="font-medium text-ink">
                            {current.status_label.toLowerCase()}
                        </span>{" "}
                        at {current.mastery}% mastery.
                    </p>
                </div>
            ) : null}

            <div className="border-t border-line px-3 py-3">
                <div className="mb-2 flex flex-wrap gap-1.5">
                    {SUGGESTIONS.slice(0, 3).map((suggestion) => (
                        <button
                            key={suggestion}
                            type="button"
                            onClick={() => void ask(suggestion)}
                            disabled={pending}
                            className="rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-ink-muted transition hover:border-line-strong hover:text-ink disabled:opacity-50"
                        >
                            {suggestion}
                        </button>
                    ))}
                </div>
                <form onSubmit={submit} className="flex items-end gap-2">
                    <label className="sr-only" htmlFor="tutor-question">
                        Ask the tutor a question
                    </label>
                    <textarea
                        id="tutor-question"
                        value={question}
                        onChange={(event) => setQuestion(event.target.value)}
                        onKeyDown={onKeyDown}
                        rows={2}
                        maxLength={1000}
                        placeholder="Ask about this lesson…"
                        className="input min-h-[42px] flex-1 resize-none py-2.5"
                    />
                    <button
                        type="submit"
                        disabled={pending || question.trim().length < 2}
                        className="btn btn-primary h-[42px] w-[42px] shrink-0 px-0"
                        aria-label="Send question"
                    >
                        <ArrowUp
                            size={17}
                            weight="bold"
                            aria-hidden="true"
                        />
                    </button>
                </form>
            </div>
        </section>
    );
}
