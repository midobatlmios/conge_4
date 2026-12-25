import { toast } from '@/components/app-toaster';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Copy } from 'lucide-react';
import { useId, useRef } from 'react';

/** Something to copy into another program: shown in full, with a button. */
export default function CopyField({ label, value }: { label: string; value: string }) {
    const id = useId();
    const text = useRef<HTMLElement>(null);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(t('Copié.'));
        } catch {
            // Refused, or missing on an address without https (a company's own server).
            window.getSelection()?.selectAllChildren(text.current!);
            toast.error(t('Copie impossible : le texte est sélectionné, faites Ctrl + C.'));
        }
    };

    return (
        <div className="space-y-1">
            <p id={id} className="text-sm font-medium">
                {label}
            </p>
            <div className="flex flex-wrap items-start gap-2">
                <code
                    ref={text}
                    dir="ltr"
                    aria-labelledby={id}
                    role="group"
                    className="bg-background text-foreground min-w-0 flex-1 basis-60 rounded-md border px-3 py-2 text-sm break-all select-all"
                >
                    {value}
                </code>
                <Button type="button" variant="outline" className="text-foreground" onClick={copy}>
                    <Copy aria-hidden />
                    {t('Copier')}
                    <span className="sr-only"> : {label}</span>
                </Button>
            </div>
        </div>
    );
}
