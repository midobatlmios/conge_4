import { Button } from '@/components/ui/button';
import { Check, Copy } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

/** Something to copy: a call, an answer, a program. Long lines scroll inside it. */
export function CodeBlock({ label, code }: { label: string; code: string }) {
    const id = useId();
    const text = useRef<HTMLPreElement>(null);
    const [done, setDone] = useState<string | null>(null);

    useEffect(() => {
        if (done === null) return;
        const timer = setTimeout(() => setDone(null), 3000);
        return () => clearTimeout(timer);
    }, [done]);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(code);
            setDone('Copié');
        } catch {
            // The clipboard is refused, or missing on an address without https (a company's own server).
            window.getSelection()?.selectAllChildren(text.current!);
            setDone('Sélectionné : Ctrl + C');
        }
    };

    return (
        <figure className="rounded-lg border print:break-inside-avoid">
            <figcaption className="flex items-center justify-between gap-4 border-b py-1 ps-4 pe-1 text-sm">
                <span id={id} className="text-muted-foreground">
                    {label}
                </span>
                <Button type="button" variant="ghost" size="sm" onClick={copy} className="print:hidden">
                    {done === 'Copié' ? <Check aria-hidden /> : <Copy aria-hidden />}
                    {done ?? 'Copier'}
                    <span className="sr-only"> : {label}</span>
                </Button>
                {/* Said by screen readers. Not in the button: its text would be left out of the button's name. */}
                <span role="status" className="sr-only">
                    {done}
                </span>
            </figcaption>
            <pre
                ref={text}
                tabIndex={0}
                role="group"
                aria-labelledby={id}
                className="focus-visible:ring-ring overflow-x-auto rounded-b-lg p-4 text-[13px] leading-relaxed focus-visible:ring-2 focus-visible:outline-none print:whitespace-pre-wrap"
            >
                <code>{code}</code>
            </pre>
        </figure>
    );
}
