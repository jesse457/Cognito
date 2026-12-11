import {
    ArrowsOut,
    ArrowUp,
    BookOpenText,
    ChatsCircle,
    Lightbulb,
    MonitorPlay,
    Robot,
    Sparkle,
    User,
    X,
} from "@phosphor-icons/react";
import type { Icon } from "@phosphor-icons/react";
import { useEffect, useRef, useState } from "react";
import type { FormEvent, KeyboardEvent } from "react";
import { createPortal } from "react-dom";
import { streamJson } from "@/lib/http";
import { cn, focusableWithin } from "@/lib/utils";
import { notifyError } from '@/lib/alerts';
import Markdown from "@/components/learning/Markdown";
import type { TutorAnswerView, TutorStreamEvent } from "@/types";

interface TutorPanelProps {
    url: string;
    lessonTitle: string;
    className?: string;
}

/**
 * One message in the tutor conversation.
 *
 * @property id - Unique identifier for the message within the conversation.
 * @property role - The sender of the message, either the student or the tutor.
 * @property text - The message text.
 * @property source - How a tutor answer was produced. Set only on tutor messages.
 * @property context - The lesson context used for a tutor answer, including counts and resources. Set only on tutor messages.
 */
interface Message {
    id: number;
    role: "student" | "tutor";
    text: string;
    source?: "ai" | "local";
    context?: TutorAnswerView["context"];
}

/**
 * One suggested question shown before the first student message.
 *
 * @property label - The button label shown to the student.
 * @property prompt - The question sent to the tutor when the button is clicked.
 * @property hint - The short description shown under the label.
 * @property icon - The icon shown on the button.
 * @property featured - Whether the suggestion is highlighted. Optional.
 */
interface StarterPrompt {
    label: string;
    prompt: string;
    hint: string;
    icon: Icon;
    featured?: boolean;
}

const STARTERS: StarterPrompt[] = [
    {
        label: "Explain this lesson",
        prompt: "Explain this lesson in simple terms.",
        hint: "Shows a plain-language walkthrough of this lesson.",
        icon: BookOpenText,
    },
    {
        label: "Show a live demo",
        prompt: "Show me a working demo",
        hint: "Shows an interactive example that you can use.",
        icon: MonitorPlay,
        featured: true,
    },
    {
        label: "Give an example",
        prompt: "Give me a concrete example",
        hint: "Gives a worked example from real life.",
        icon: Lightbulb,
    },
    {
        label: "Quiz me",
        prompt: "Quiz me on this lesson",
        hint: "Checks what you know about this lesson quickly.",
        icon: ChatsCircle,
    },
];

const FOLLOW_UPS = [
    "What should I review first?",
    "Give me another example.",
    "Explain it in simpler terms.",
    "Show me a demo",
];

/**
 * The AI tutor panel for a lesson.
 *
 * The tutor answers questions using the lesson material and the student's
 * assessment history. Answers are streamed from the given URL. Suggested
 * questions are shown at the start of the conversation, and the panel can
 * be expanded to full screen.
 *
 * @param props - Tutor endpoint, lesson, and panel classes.
 * @param props.url - The endpoint that receives the question and streams the answer.
 * @param props.lessonTitle - The title of the current lesson, used in the welcome message.
 * @param props.className - Optional extra classes for the panel when it is not expanded.
 * @returns The tutor panel, shown in a portal when expanded.
 */
export default function TutorPanel({ url, lessonTitle, className }: TutorPanelProps) {
    const [messages, setMessages] = useState<Message[]>([
        {
            id: 0,
            role: "tutor",
            text: `Ask me anything about “${lessonTitle}”. I use this lesson's material and your assessment history, so I will start from what you already know and point out what is worth reviewing.`,
            source: "local",
        },
    ]);
    const [question, setQuestion] = useState("");
    const [pending, setPending] = useState(false);
    const [streamText, setStreamText] = useState("");
    const [expanded, setExpanded] = useState(false);
    const nextId = useRef(1);
    const scrollRef = useRef<HTMLDivElement | null>(null);
    const panelRef = useRef<HTMLElement | null>(null);
    const toggleRef = useRef<HTMLButtonElement | null>(null);

    useEffect(() => {
        const node = scrollRef.current;

        if (node !== null) {
            node.scrollTo({ top: node.scrollHeight, behavior: "smooth" });
        }
    }, [messages, pending, streamText]);

    useEffect(() => {
        if (!expanded) {
            return;
        }

        function onKey(event: globalThis.KeyboardEvent): void {
            if (event.key === "Escape") {
                setExpanded(false);

                return;
            }

            if (event.key !== "Tab") {
                return;
            }

            const items = focusableWithin(panelRef.current);
            const first = items[0];
            const last = items[items.length - 1];

            if (first === undefined || last === undefined) {
                return;
            }

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        const previousOverflow = document.body.style.overflow;

        document.body.style.overflow = "hidden";
        document.addEventListener("keydown", onKey);

        const frame = window.requestAnimationFrame(() => {
            focusableWithin(panelRef.current)[0]?.focus();
        });

        return () => {
            window.cancelAnimationFrame(frame);
            document.body.style.overflow = previousOverflow;
            document.removeEventListener("keydown", onKey);
            window.requestAnimationFrame(() => toggleRef.current?.focus());
        };
    }, [expanded]);

    async function ask(value: string): Promise<void> {
        const text = value.trim();

        if (text.length < 2 || pending) {
            return;
        }

        const history = messages
            .filter((message) => message.id !== 0)
            .slice(-8)
            .map(({ role, text: messageText }) => ({
                role,
                text: messageText.slice(0, 2000),
            }));

        setQuestion("");
        setPending(true);
        setStreamText("");
        setMessages((currentMessages) => [
            ...currentMessages,
            { id: nextId.current++, role: "student", text },
        ]);

        let answer = "";
        let source: "ai" | "local" = "ai";
        let context: TutorAnswerView["context"] | undefined;
        let notice: string | null = null;

        try {
            await streamJson<TutorStreamEvent>(url, { question: text, history }, (event) => {
                if (event.type === "delta") {
                    answer += event.text;
                    setStreamText(answer);
                } else if (event.type === "done") {
                    source = event.source;
                    context = event.context;
                } else if (event.type === "notice") {
                    notice = event.message;
                }
            });
        } catch (error) {
            notifyError(error);

            notice =
                answer === ""
                    ? "I could not answer that just now. Try asking again, or rephrase it in one sentence."
                    : "The answer was interrupted before it finished.";
        }

        if (answer === "" && notice === null) {
            notice = "I could not answer that just now. Try asking again, or rephrase it in one sentence.";
        }

        setMessages((currentMessages) => [
            ...currentMessages,
            ...(answer === ""
                ? []
                : [
                      {
                          id: nextId.current++,
                          role: "tutor" as const,
                          text: answer,
                          source,
                          context,
                      },
                  ]),
            ...(notice === null
                ? []
                : [{ id: nextId.current++, role: "tutor" as const, text: notice }]),
        ]);
        setPending(false);
        setStreamText("");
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

    const panel = (
        <section
            ref={panelRef}
            className={cn(
                "card flex flex-col overflow-hidden",
                expanded
                    ? "fixed inset-2 z-[85] min-h-0 rounded-xl shadow-float sm:inset-4"
                    : cn("min-h-[560px]", className),
            )}
            role={expanded ? "dialog" : undefined}
            aria-modal={expanded ? true : undefined}
            aria-labelledby="tutor-heading"
            tabIndex={expanded ? -1 : undefined}
        >
            <div className="relative overflow-hidden border-b border-line">
                <div
                    className="pointer-events-none absolute inset-0 bg-[radial-gradient(120%_120%_at_0%_0%,var(--color-brand-soft),transparent_58%)]"
                    aria-hidden="true"
                />
                <div className="relative flex items-start justify-between gap-3 px-4 py-4 sm:px-5">
                    <div className="flex min-w-0 items-start gap-3">
                        <span className="flex h-11 w-11 shrink-0 overflow-hidden rounded-xl border border-line bg-surface-sunken shadow-brand">
                            <img
                                src="/images/tutor/avatar.jpg"
                                alt=""
                                className="h-full w-full object-cover"
                            />
                        </span>
                        <div className="min-w-0">
                            <p className="eyebrow flex items-center gap-1.5">
                                AI study tutor
                            </p>
                            <h2 id="tutor-heading" className="section-title mt-0.5 text-[15px]">
                                Work through this lesson with the tutor.
                            </h2>
                            <p className="mt-1 text-[12px] leading-snug text-ink-muted">
                                Answers are based on this lesson and your past attempts.
                            </p>
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-1.5">
                        <span className="chip chip-brand hidden sm:inline-flex">
                            <Robot size={12} aria-hidden="true" />
                            Uses your assessment history.
                        </span>
                        <button
                            ref={toggleRef}
                            type="button"
                            onClick={() => setExpanded((current) => !current)}
                            className="btn btn-quiet btn-icon btn-sm"
                            title={expanded ? "Close the tutor" : "Expand the tutor"}
                            aria-label={expanded ? "Close the tutor" : "Expand the tutor"}
                            aria-expanded={expanded}
                        >
                            {expanded ? (
                                <X size={16} aria-hidden="true" />
                            ) : (
                                <ArrowsOut size={16} aria-hidden="true" />
                            )}
                        </button>
                    </div>
                </div>
            </div>

            <div
                ref={scrollRef}
                className={cn(
                    "flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-4 py-5 sm:px-5",
                    expanded ? "max-h-none" : "max-h-[62dvh] xl:max-h-none",
                )}
                aria-live="polite"
            >
                {messages.map((message) => {
                    const mine = message.role === "student";
                    const context = message.context;

                    return (
                        <div
                            key={message.id}
                            className={cn(
                                "comment-in flex items-start gap-3",
                                mine && "flex-row-reverse",
                            )}
                        >
                            <span
                                className={cn(
                                    "mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg",
                                    mine
                                        ? "bg-ink text-canvas"
                                        : "border border-line bg-surface-sunken",
                                )}
                                aria-hidden="true"
                            >
                                {mine ? (
                                    <User size={15} weight="fill" />
                                ) : (
                                    <img
                                        src="/images/tutor/avatar.jpg"
                                        alt=""
                                        className="h-full w-full object-cover"
                                    />
                                )}
                            </span>
                            <div className={cn("min-w-0", mine ? "max-w-[85%]" : "flex-1")}>
                                <div
                                    className={cn(
                                        "px-4 py-3",
                                        mine
                                            ? "rounded-2xl rounded-tr-md bg-ink text-canvas"
                                            : "rounded-2xl rounded-tl-md border border-line bg-surface-sunken/70 text-ink",
                                    )}
                                >
                                    {mine ? (
                                        <p className="text-[13.5px] leading-relaxed whitespace-pre-wrap">
                                            {message.text}
                                        </p>
                                    ) : (
                                        <Markdown source={message.text} />
                                    )}
                                </div>
                                {!mine && message.source ? (
                                    <div className="mt-2 flex flex-wrap items-center gap-1.5 px-1">
                                        <span className="flex items-center gap-1 text-[11px] font-medium text-ink-soft">
                                            <Sparkle
                                                size={11}
                                                weight="fill"
                                                className="text-brand"
                                                aria-hidden="true"
                                            />
                                            {message.source === "ai"
                                                ? "Course AI"
                                                : "Study note"}
                                        </span>
                                        {context && context.counts.weak > 0 ? (
                                            <span className="chip chip-warn">
                                                {context.counts.weak} to review
                                            </span>
                                        ) : null}
                                        {context && context.counts.mastered > 0 ? (
                                            <span className="chip chip-live">
                                                {context.counts.mastered} mastered
                                            </span>
                                        ) : null}
                                        {context && context.resources.length > 0 ? (
                                            <span
                                                className="chip"
                                                title={context.resources.join(", ")}
                                            >
                                                <BookOpenText size={11} aria-hidden="true" />
                                                {context.resources.length} source
                                                {context.resources.length === 1 ? "" : "s"}
                                            </span>
                                        ) : null}
                                    </div>
                                ) : null}
                            </div>
                        </div>
                    );
                })}

                {pending && streamText !== "" ? (
                    <div className="comment-in flex items-start gap-3">
                        <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-sunken">
                            <img
                                src="/images/tutor/avatar.jpg"
                                alt=""
                                className="h-full w-full object-cover"
                            />
                        </span>
                        <div className="min-w-0 flex-1">
                            <div className="rounded-2xl rounded-tl-md border border-line bg-surface-sunken/70 px-4 py-3 text-ink">
                                <Markdown source={streamText} />
                            </div>
                            <p className="mt-2 flex items-center gap-1.5 px-1 text-[11px] font-medium text-ink-soft">
                                <Sparkle
                                    size={11}
                                    weight="fill"
                                    className="text-brand"
                                    aria-hidden="true"
                                />
                                Course AI is writing its answer.
                                <span className="flex items-center gap-1" aria-hidden="true">
                                    {[0, 150, 300].map((delay) => (
                                        <span
                                            key={delay}
                                            className="h-1 w-1 animate-pulse rounded-full bg-ink-soft"
                                            style={{ animationDelay: `${delay}ms` }}
                                        />
                                    ))}
                                </span>
                            </p>
                        </div>
                    </div>
                ) : null}

                {messages.length === 1 && !pending ? (
                    <div className="grid gap-2 sm:grid-cols-2">
                        {STARTERS.map(({ label, prompt, hint, icon: Glyph, featured }) => (
                            <button
                                key={prompt}
                                type="button"
                                onClick={() => void ask(prompt)}
                                disabled={pending}
                                className={cn(
                                    "group flex items-start gap-3 rounded-xl border p-3.5 text-left transition duration-150 disabled:opacity-50",
                                    featured
                                        ? "border-brand/35 bg-brand-soft/60 hover:border-brand hover:bg-brand-soft"
                                        : "border-line bg-surface hover:border-line-strong hover:bg-surface-sunken",
                                )}
                            >
                                <span
                                    className={cn(
                                        "mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg",
                                        featured
                                            ? "bg-brand text-brand-ink"
                                            : "bg-surface-sunken text-ink-muted group-hover:text-ink",
                                    )}
                                    aria-hidden="true"
                                >
                                    <Glyph size={15} weight={featured ? "fill" : "regular"} />
                                </span>
                                <span className="min-w-0">
                                    <span className="flex items-center gap-1.5 text-[13px] font-semibold text-ink">
                                        {label}
                                        {featured ? (
                                            <span className="rounded bg-brand/15 px-1 py-px text-[10px] font-semibold tracking-wide text-brand uppercase">
                                                Live
                                            </span>
                                        ) : null}
                                    </span>
                                    <span className="mt-1 block text-[11.5px] leading-snug text-ink-muted">
                                        {hint}
                                    </span>
                                </span>
                            </button>
                        ))}
                    </div>
                ) : null}

                {pending && streamText === "" ? (
                    <div className="flex items-start gap-3">
                        <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-sunken">
                            <img
                                src="/images/tutor/avatar.jpg"
                                alt=""
                                className="h-full w-full object-cover"
                            />
                        </span>
                        <div className="flex items-center gap-2 rounded-2xl rounded-tl-md border border-line bg-surface-sunken/70 px-4 py-3 text-[12.5px] text-ink-muted">
                            The tutor is thinking about this lesson.
                            <span className="flex items-center gap-1" aria-hidden="true">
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

            <div className="border-t border-line bg-surface p-3 sm:p-4">
                {messages.length > 1 ? (
                    <div className="mb-2.5 flex flex-wrap gap-1.5">
                        {FOLLOW_UPS.map((suggestion) => (
                            <button
                                key={suggestion}
                                type="button"
                                onClick={() => void ask(suggestion)}
                                disabled={pending}
                                className="rounded-full border border-line bg-surface px-3 py-1.5 text-[12px] font-medium text-ink-muted transition hover:border-line-strong hover:text-ink disabled:opacity-50"
                            >
                                {suggestion}
                            </button>
                        ))}
                    </div>
                ) : null}

                <form
                    onSubmit={submit}
                    className="rounded-xl border border-line bg-surface-sunken/60 p-2.5 transition focus-within:border-brand focus-within:ring-2 focus-within:ring-brand/15"
                >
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
                        className="w-full resize-none bg-transparent px-1.5 py-1.5 text-[16px] leading-relaxed text-ink outline-none placeholder:text-ink-soft sm:text-[14px]"
                    />
                    <div className="flex items-center justify-between gap-2 px-1">
                        <span className="hidden text-[11px] text-ink-soft sm:block">
                            Press Enter to send. Press Shift+Enter for a new line.
                        </span>
                        <button
                            type="submit"
                            disabled={pending || question.trim().length < 2}
                            className="btn btn-primary ml-auto h-9 w-9 shrink-0 px-0"
                            aria-label="Send question"
                        >
                            <ArrowUp size={16} weight="bold" aria-hidden="true" />
                        </button>
                    </div>
                </form>
            </div>
        </section>
    );

    if (!expanded) {
        return panel;
    }

    return createPortal(
        <>
            <div
                className="fixed inset-0 z-[84] bg-ink/40 backdrop-blur-sm"
                aria-hidden="true"
                onClick={() => setExpanded(false)}
            />
            {panel}
        </>,
        document.body,
    );
}
