import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { ComponentProps, ReactNode } from 'react';

export const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

type FieldProps = { id: string; label: string; error?: string; hint?: ReactNode; className?: string };

/** A labelled control with its hint and server error under it. */
export function Field({ id, label, error, hint, className = '', children }: FieldProps & { children: ReactNode }) {
    return (
        <div className={`space-y-1 ${className}`}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}
        </div>
    );
}

type TextProps = FieldProps & { value: string; onValue: (value: string) => void };

export function TextField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValue,
    ...input
}: TextProps & Omit<ComponentProps<typeof Input>, keyof TextProps>) {
    return (
        <Field {...{ id, label, error, hint, className }}>
            <Input id={id} value={value} onChange={(event) => onValue(event.target.value)} {...input} />
        </Field>
    );
}

export function TextAreaField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValue,
    ...input
}: TextProps & Omit<ComponentProps<typeof Textarea>, keyof TextProps>) {
    return (
        <Field {...{ id, label, error, hint, className }}>
            <Textarea id={id} rows={4} value={value} onChange={(event) => onValue(event.target.value)} {...input} />
        </Field>
    );
}

export function SelectField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValue,
    options,
    placeholder,
    ...input
}: TextProps & {
    options: { value: string | number; label: string }[];
    placeholder?: string;
} & Omit<ComponentProps<'select'>, keyof TextProps>) {
    return (
        <Field {...{ id, label, error, hint, className }}>
            <select id={id} className={selectClass} value={value} onChange={(event) => onValue(event.target.value)} {...input}>
                {placeholder !== undefined && <option value="">{placeholder}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}
