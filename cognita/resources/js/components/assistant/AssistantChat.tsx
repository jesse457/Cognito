import { ArrowUp, Robot, Sparkle, User } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import Markdown from '@/components/learning/Markdown';
import { notifyError } from '@/lib/alerts';
import { streamJson } from '@/lib/http';
import type { AssistantStreamEvent } from '@/types';

interface AssistantChatProps {
    url: string;
    title: string;
    subtitle: string;
    welcome: string;
    starters: string[];
    sourcesLabel?: string;
}

/**
 * One message in the assistant conversation.
 *
 * @property id - Unique identifier for the message within the conversation.
 * @property role - The sender of the message, either the user or the assistant.
 * @property text - The message text.
 * @property source - How an assistant answer was produced. Set only on assistant messages.
 * @property resources - Material that the server reported using for an assistant answer.
 */
interface Message {
    id: number;
    role: 'user' | 'assistant';
    text: string;
    source?: 'ai' | 'local';
    resources?: string[];
}

/**
 * A chat panel used by the assistant pages for students, instructors, and administrators.
 *
 * The server controls which material is in scope for each role. This panel
 * sends the question and the recent conversation history to the given URL
 * and shows the streamed answer as it arrives.
 *
 * @param props - Chat configuration and text.
 * @param props.url - The endpoint that receives the question and streams the answer. The endpoint uses the start, delta, notice, and done event types.
 * @param props.title - The heading shown at the top of the panel.
 * @param props.subtitle - The text shown under the heading.
 * @param props.welcome - The first assistant message shown when the panel opens.
 * @param props.starters - Suggested questions shown before the first user message.
 * @param props.sourcesLabel - The label shown before the list of resources used for an answer. Defaults to "From".
 * @returns The chat panel.
 */
export default function AssistantChat({ url, title, subtitle, welcome, starters, sourcesLabel = 'From' }: AssistantChatProps) {
    const [messages, setMessages] = useState<Message[]>([{ id: 0, role: 'assistant', text: welcome }]);
    const [question, setQuestion] = useState('');
    const [pending, setPending] = useState(false);
    const [streamText, setStreamText] = useState('');
    const nextId = useRef(1);
    const scrollRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const node = scrollRef.current;

        if (node !== null) {
            node.scrollTo({ top: node.scrollHeight, behavior: 'smooth' });
        }
    }, [messages, pending, streamText]);

    async function ask(value: string): Promise<void> {
        const text = value.trim();

        if (text.length < 2 || pending) {
            return;
        }

        const history = messages
            .filter((message) => message.id !== 0)
            .slice(-8)
            .map(({ role, text: messageText }) => ({ role, text: messageText.slice(0, 2000) }));

        setQuestion('');
        setPending(true);
        setStreamText('');
        setMessages((current) => [...current, { id: nextId.current++, role: 'user', text }]);

        let answer = '';
        let source: 'ai' | 'local' = 'local';
        let resources: string[] = [];
        let notice: string | null = null;

        try {
            await streamJson<AssistantStreamEvent>(url, { question: text, history }, (event) => {
                if (event.type === 'delta') {
                    answer += event.text;
                    setStreamText(answer);
                } else if (event.type === 'done') {
                    source = event.source;
                    resources = event.context.resources ?? [];
                } else if (event.type === 'notice') {
                    notice = event.message;
                }
            });
        } catch (error) {
            notifyError(error);
            notice = answer === ''
                ? 'I could not answer that just now. Try asking again, or rephrase it in one sentence.'
                : 'The answer was interrupted before it finished.';
        }

        setMessages((current) => [
            ...current,
            ...(answer === '' ? [] : [{ id: nextId.current++, role: 'assistant' as const, text: answer, source, resources }]),
            ...(notice === null ? [] : [{ id: nextId.current++, role: 'assistant' as const, text: notice }]),
        ]);
        setPending(false);
        setStreamText('');
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        void ask(question);
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>): void {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            void ask(question);
        }
    }

    return (
        <section className="card flex min-h-[560px] flex-col overflow-hidden" aria-labelledby="assistant-heading">
            <div className="flex items-start gap-3 border-b border-line px-4 py-4 sm:px-5">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                    <Robot size={22} weight="fill" aria-hidden="true" />
                </span>
                <div className="min-w-0">
                    <h2 id="assistant-heading" className="section-title mt-0.5 text-[15px]">{title}</h2>
                    <p className="mt-0.5 text-[13px] text-ink-muted">{subtitle}</p>
                </div>
            </div>

            <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-5" role="log" aria-live="polite">
                {messages.map((message) => (
                    <Bubble key={message.id} message={message} sourcesLabel={sourcesLabel} />
                ))}

                {pending && streamText !== '' ? (
                    <Bubble
                        message={{ id: -1, role: 'assistant', text: streamText }}
                        sourcesLabel={sourcesLabel}
                        pending
                    />
                ) : null}

                {pending && streamText === '' ? (
                    <p className="text-[13px] text-ink-muted" role="status">The assistant is thinking.</p>
                ) : null}

                {!pending && messages.length <= 1 ? (
                    <div className="flex flex-wrap gap-2 pt-1">
                        {starters.map((starter) => (
                            <button
                                key={starter}
                                type="button"
                                className="btn btn-tonal btn-sm"
                                onClick={() => void ask(starter)}
                            >
                                <Sparkle size={14} aria-hidden="true" />
                                {starter}
                            </button>
                        ))}
                    </div>
                ) : null}
            </div>

            <form onSubmit={submit} className="border-t border-line px-4 py-3 sm:px-5">
                <label className="sr-only" htmlFor="assistant-question">Ask the assistant</label>
                <div className="flex items-end gap-2">
                    <textarea
                        id="assistant-question"
                        className="input min-h-[44px] flex-1 resize-none"
                        rows={2}
                        value={question}
                        onChange={(event) => setQuestion(event.target.value)}
                        onKeyDown={onKeyDown}
                        placeholder="Ask in one or two sentences…"
                        disabled={pending}
                    />
                    <button
                        type="submit"
                        className="btn btn-primary size-11 shrink-0 !px-0"
                        disabled={pending || question.trim().length < 2}
                        aria-label="Send"
                    >
                        <ArrowUp size={18} weight="bold" aria-hidden="true" />
                    </button>
                </div>
            </form>
        </section>
    );
}

function Bubble({ message, sourcesLabel, pending = false }: { message: Message; sourcesLabel: string; pending?: boolean }) {
    const isUser = message.role === 'user';

    const body: ReactNode = isUser
        ? <p className="whitespace-pre-wrap text-[14px] leading-relaxed">{message.text}</p>
        : <Markdown source={message.text} />;

    return (
        <div className={`flex gap-2.5 ${isUser ? 'flex-row-reverse' : ''}`}>
            <span
                className={`flex size-8 shrink-0 items-center justify-center rounded-full ${
                    isUser ? 'bg-ink text-canvas' : 'bg-brand-soft text-brand'
                }`}
                aria-hidden="true"
            >
                {isUser ? <User size={16} /> : <Robot size={16} weight="fill" />}
            </span>
            <div
                className={`max-w-[85%] rounded-2xl px-3.5 py-2.5 ${
                    isUser ? 'bg-brand text-white' : 'bg-surface-sunken text-ink'
                }`}
            >
                {body}
                {!isUser && !pending && message.source ? (
                    <p className="mt-2 text-[11px] text-ink-muted">
                        {message.source === 'local' ? 'This answer was put together locally from the material in scope.' : 'This answer was drafted by AI.'}
                        {message.resources && message.resources.length > 0
                            ? ` · ${sourcesLabel}: ${message.resources.slice(0, 3).join(', ')}`
                            : ''}
                    </p>
                ) : null}
            </div>
        </div>
    );
}
