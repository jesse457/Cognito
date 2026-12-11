import { CalendarBlank, CaretLeft, CaretRight, X } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

interface DateTimePickerProps {
    value: string;
    onChange: (value: string) => void;
    mode?: 'date' | 'datetime';
    id?: string;
    invalid?: boolean;
    disabled?: boolean;
    placeholder?: string;
    ariaLabel?: string;
}

const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function toKey(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function parseValue(value: string): { date: Date | null; time: string } {
    const match = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/.exec(value);

    if (match === null) {
        return { date: null, time: '09:00' };
    }

    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));

    return { date, time: match[4] === undefined ? '09:00' : `${match[4]}:${match[5]}` };
}

function labelFor(value: string, mode: 'date' | 'datetime'): string {
    const { date, time } = parseValue(value);

    if (date === null) {
        return '';
    }

    const pretty = date.toLocaleDateString(undefined, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

    return mode === 'datetime' ? `${pretty}, ${time}` : pretty;
}

/**
 * A date and time picker.
 *
 * Native date inputs use the styling of each operating system and browser.
 * This picker uses the same string formats as a native input, so the value
 * sent by a form does not change. The value is an empty string for no value,
 * YYYY-MM-DD for a date, or YYYY-MM-DDTHH:mm when mode is datetime.
 *
 * @param props - Picker value, mode, and state.
 * @param props.value - The selected date. Use an empty string for no value, YYYY-MM-DD for a date, or YYYY-MM-DDTHH:mm when mode is datetime.
 * @param props.onChange - Called with the new value string when the user selects a date or time.
 * @param props.mode - Whether to show a date only or a date and time. Defaults to date.
 * @param props.id - The identifier for the picker button. Also used to build the time input identifier.
 * @param props.invalid - Whether the value is invalid. The invalid style is shown when true.
 * @param props.disabled - Whether the picker is disabled.
 * @param props.placeholder - The text shown when no date is selected. Defaults to text that asks the user to select a date.
 * @param props.ariaLabel - The accessible label for the picker button and calendar dialog.
 * @returns The picker button and, when open, the calendar dialog.
 */
export default function DateTimePicker({
    value,
    onChange,
    mode = 'date',
    id,
    invalid = false,
    disabled = false,
    placeholder,
    ariaLabel,
}: DateTimePickerProps) {
    const [open, setOpen] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const parsed = parseValue(value);
    const [cursor, setCursor] = useState<Date>(() => {
        const base = parsed.date ?? new Date();
        return new Date(base.getFullYear(), base.getMonth(), 1);
    });
    const [time, setTime] = useState(parsed.time);

    useEffect(() => {
        setTime(parseValue(value).time);
    }, [value]);

    useEffect(() => {
        if (!open) {
            return;
        }

        function onPointerDown(event: MouseEvent): void {
            if (rootRef.current !== null && !rootRef.current.contains(event.target as Node)) {
                setOpen(false);
            }
        }

        function onKey(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        }

        document.addEventListener('mousedown', onPointerDown);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('mousedown', onPointerDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    const first = new Date(year, month, 1);
    // The calendar week starts on Monday. JavaScript weeks start on Sunday, so offset the first day.
    const lead = (first.getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const cells: Array<Date | null> = [
        ...Array.from({ length: lead }, () => null),
        ...Array.from({ length: daysInMonth }, (_, i) => new Date(year, month, i + 1)),
    ];
    const selectedKey = parsed.date === null ? null : toKey(parsed.date);
    const todayKey = toKey(new Date());
    const label = labelFor(value, mode);

    function choose(date: Date): void {
        onChange(mode === 'datetime' ? `${toKey(date)}T${time}` : toKey(date));

        if (mode === 'date') {
            setOpen(false);
        }
    }

    function chooseTime(next: string): void {
        setTime(next);

        if (parsed.date !== null) {
            onChange(`${toKey(parsed.date)}T${next}`);
        }
    }

    return (
        <div ref={rootRef} className="relative">
            <button
                id={id}
                type="button"
                disabled={disabled}
                onClick={() => {
                    const base = parseValue(value).date ?? new Date();
                    setCursor(new Date(base.getFullYear(), base.getMonth(), 1));
                    setOpen((current) => !current);
                }}
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-label={ariaLabel}
                className={cn(
                    'input flex h-[42px] w-full items-center gap-2 text-left text-[13.5px]',
                    label === '' && 'text-ink-soft',
                    invalid && 'border-red-400',
                )}
            >
                <CalendarBlank size={16} className="shrink-0 text-ink-soft" aria-hidden="true" />
                <span className="min-w-0 flex-1 truncate">{label === '' ? (placeholder ?? 'Select a date.') : label}</span>
                {value !== '' ? (
                    <span
                        role="button"
                        tabIndex={0}
                        aria-label="Clear date"
                        className="rounded p-0.5 text-ink-soft hover:text-ink"
                        onClick={(event) => {
                            event.stopPropagation();
                            onChange('');
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.stopPropagation();
                                onChange('');
                            }
                        }}
                    >
                        <X size={13} aria-hidden="true" />
                    </span>
                ) : null}
            </button>

            {open ? (
                <div
                    role="dialog"
                    aria-label={ariaLabel ?? 'Choose a date'}
                    className="absolute left-0 top-[calc(100%+6px)] z-50 w-[280px] rounded-xl border border-line bg-surface p-3 shadow-float"
                >
                    <div className="flex items-center justify-between">
                        <button
                            type="button"
                            aria-label="Previous month"
                            onClick={() => setCursor(new Date(year, month - 1, 1))}
                            className="rounded-md p-1.5 text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
                        >
                            <CaretLeft size={15} aria-hidden="true" />
                        </button>
                        <p className="text-[13px] font-semibold text-ink">
                            {MONTHS[month]} {year}
                        </p>
                        <button
                            type="button"
                            aria-label="Next month"
                            onClick={() => setCursor(new Date(year, month + 1, 1))}
                            className="rounded-md p-1.5 text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
                        >
                            <CaretRight size={15} aria-hidden="true" />
                        </button>
                    </div>

                    <div className="mt-2 grid grid-cols-7 gap-0.5 text-center">
                        {WEEKDAYS.map((day) => (
                            <span key={day} className="py-1 text-[10.5px] font-medium tracking-wide text-ink-soft uppercase">
                                {day}
                            </span>
                        ))}
                        {cells.map((date, index) =>
                            date === null ? (
                                <span key={`blank-${index}`} />
                            ) : (
                                <button
                                    key={toKey(date)}
                                    type="button"
                                    onClick={() => choose(date)}
                                    aria-pressed={selectedKey === toKey(date)}
                                    className={cn(
                                        'flex aspect-square items-center justify-center rounded-lg text-[12.5px] tabular-nums transition',
                                        selectedKey === toKey(date)
                                            ? 'bg-brand font-semibold text-white'
                                            : 'text-ink hover:bg-surface-sunken',
                                        toKey(date) === todayKey && selectedKey !== toKey(date) && 'font-semibold text-brand ring-1 ring-brand/40',
                                    )}
                                >
                                    {date.getDate()}
                                </button>
                            ),
                        )}
                    </div>

                    {mode === 'datetime' ? (
                        <div className="mt-3 flex items-center gap-2 border-t border-line pt-3">
                            <label className="text-[12px] font-medium text-ink-muted" htmlFor={`${id ?? 'picker'}-time`}>
                                Time
                            </label>
                            <input
                                id={`${id ?? 'picker'}-time`}
                                type="time"
                                value={time}
                                onChange={(event) => chooseTime(event.target.value)}
                                className="input h-8 flex-1 text-[13px] tabular-nums"
                            />
                        </div>
                    ) : null}

                    <div className="mt-3 flex items-center justify-between border-t border-line pt-2.5">
                        <button
                            type="button"
                            className="text-[12.5px] font-medium text-brand hover:underline"
                            onClick={() => choose(new Date())}
                        >
                            Today
                        </button>
                        <button
                            type="button"
                            className="text-[12.5px] font-medium text-ink-muted hover:text-ink"
                            onClick={() => setOpen(false)}
                        >
                            Done
                        </button>
                    </div>
                </div>
            ) : null}
        </div>
    );
}
