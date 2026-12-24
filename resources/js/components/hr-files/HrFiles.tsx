import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { Paperclip, Trash2, Upload } from 'lucide-react';
import { FormEvent, useId, useRef, useState } from 'react';

export type HrFile = { id: number; title: string | null; name: string; added_on: string | null };

/** Files HR attached to a record (signed copy, certificate): open, remove, and add one when uploadUrl is given. */
export default function HrFiles({ files, uploadUrl, hint }: { files: HrFile[]; uploadUrl?: string; hint?: string }) {
    const [adding, setAdding] = useState(false);

    const remove = async (file: HrFile) => {
        const ok = await confirmAction({
            title: t('Supprimer ce fichier ?'),
            description: file.title ?? file.name,
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/fichiers-rh/${file.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <div className="space-y-2 text-sm">
            {files.length > 0 && (
                <ul className="space-y-1">
                    {files.map((file) => (
                        <li key={file.id} className="flex items-center gap-2">
                            <Paperclip className="text-muted-foreground h-4 w-4 shrink-0" aria-hidden="true" />
                            <a href={`/admin/fichiers-rh/${file.id}`} target="_blank" rel="noreferrer" className="min-w-0 truncate underline">
                                {file.title ?? file.name}
                            </a>
                            <span className="text-muted-foreground shrink-0 text-xs">{formatDate(file.added_on)}</span>
                            {uploadUrl && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7"
                                    aria-label={t('Supprimer :name', { name: file.title ?? file.name })}
                                    onClick={() => remove(file)}
                                >
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {uploadUrl &&
                (adding ? (
                    <UploadForm url={uploadUrl} onDone={() => setAdding(false)} />
                ) : (
                    <Button variant="outline" size="sm" className="h-auto min-h-8 text-start whitespace-normal" onClick={() => setAdding(true)}>
                        <Upload className="me-2 h-4 w-4" /> {hint ?? t('Joindre un fichier')}
                    </Button>
                ))}
        </div>
    );
}

function UploadForm({ url, onDone }: { url: string; onDone: () => void }) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ title: string; file: File | null }>({ title: '', file: null });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-2 rounded-md border p-3">
            <div className="flex flex-wrap gap-2">
                <Input
                    id={`${id}-file`}
                    ref={input}
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    aria-label={t('Fichier (PDF ou image)')}
                    onChange={(event) => setData('file', event.target.files?.[0] ?? null)}
                    className="min-w-56 flex-1"
                    required
                />
                <Input
                    aria-label={t('Intitulé')}
                    placeholder={t('Intitulé (exemplaire signé, certificat…)')}
                    value={data.title}
                    onChange={(event) => setData('title', event.target.value)}
                    className="min-w-56 flex-1"
                    maxLength={150}
                />
            </div>
            {(errors.file ?? errors.title) && <p className="text-red-700 dark:text-red-400">{errors.file ?? errors.title}</p>}
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={processing}>
                    {t('Ajouter')}
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
            </div>
        </form>
    );
}
