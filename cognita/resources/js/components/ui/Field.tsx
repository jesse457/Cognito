import { useId } from 'react';
import type { InputHTMLAttributes, ReactNode, TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

const controlClass = 'input';

/**
 * A labelled form control.
 *
 * The label is shown above the control. A hint is shown below the control
 * when there is no error. An error replaces the hint when one is present.
 *
 * @param props - Label, error, hint, and control.
 * @param props.label - The text of the form label.
 * @param props.error - The validation error to show below the control, or null.
 * @param props.hint - Optional hint text shown below the control when there is no error.
 * @param props.children - A function that renders the control. It receives the identifier to use for the control.
 * @param props.htmlFor - The identifier for the control. Generated when omitted.
 * @returns The labelled control block.
 */
export function Field({
    label,
    error,
    hint,
    children,
    htmlFor,
}: {
    label: string;
    error?: string | null;
    hint?: ReactNode;
    children: (id: string) => ReactNode;
    htmlFor?: string;
}) {
    const generated = useId();
    const id = htmlFor ?? generated;

    return (
        <div className="w-full">
            <label className="label" htmlFor={id}>
                {label}
            </label>
            {children(id)}
            {error ? (
                <p className="error" role="alert">
                    {error}
                </p>
            ) : hint ? (
                <p className="hint">{hint}</p>
            ) : null}
        </div>
    );
}

/**
 * Props for TextInput.
 *
 * @property invalid - When true, the invalid style and red border are shown.
 */
type InputProps = InputHTMLAttributes<HTMLInputElement> & { invalid?: boolean };

/**
 * A text input with the standard input styling.
 *
 * @param props - Standard input attributes, plus the invalid flag.
 * @param props.invalid - When true, the invalid style and red border are shown.
 * @returns The input element.
 */
export function TextInput({ invalid, className, ...props }: InputProps) {
    return <input {...props} className={cn(controlClass, invalid && 'border-danger focus:border-danger', className)} />;
}

/**
 * Props for TextArea.
 *
 * @property invalid - When true, the invalid style and red border are shown.
 */
type TextareaProps = TextareaHTMLAttributes<HTMLTextAreaElement> & { invalid?: boolean };

/**
 * A textarea with the standard input styling.
 *
 * @param props - Standard textarea attributes, plus the invalid flag.
 * @param props.invalid - When true, the invalid style and red border are shown.
 * @returns The textarea element.
 */
export function TextArea({ invalid, className, ...props }: TextareaProps) {
    return (
        <textarea
            {...props}
            className={cn(controlClass, 'min-h-24 resize-y', invalid && 'border-danger focus:border-danger', className)}
        />
    );
}
