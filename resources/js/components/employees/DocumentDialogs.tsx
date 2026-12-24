import { type CategoryOption, type FolderDocument } from '@/components/employees/DocumentFolder';
import TagInput from '@/components/employees/TagInput';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

type Errors = Partial<Record<string, string>>;

/** Laravel names the wrong tag ("tags.2"): any of them is shown under the field. */
const tagError = (errors: Errors) => Object.entries(errors).find(([key]) => key.startsWith('tags'))?.[1];

export type DetailValues = {
    category: string;
    title: string;
    document_date: string;
    expires_on: string;
    tags: string[];
};

interface DetailFieldsProps {
    id: string;
    data: DetailValues;
    set: <K extends keyof DetailValues>(key: K, value: DetailValues[K]) => void;
    errors: Errors;
    categories: CategoryOption[];
    tags: string[];
}

function Dates({
    id,
    data,
    set,
    errors,
}: Pick<DetailFieldsProps, 'id' | 'errors'> & {
    data: Pick<DetailValues, 'document_date' | 'expires_on'>;
    set: (key: 'document_date' | 'expires_on', value: string) => void;
}) {
    return (
        <>
            <div className="space-y-1">
                <Label htmlFor={`${id}-date`}>{t('Date du document (facultatif)')}</Label>
                <Input id={`${id}-date`} type="date" value={data.document_date} onChange={(e) => set('document_date', e.target.value)} />
                <p className="text-muted-foreground text-xs">{t('Signature ou délivrance.')}</p>
                <InputError message={errors.document_date} />
            </div>
            <div className="space-y-1">
                <Label htmlFor={`${id}-expires`}>{t("Date d'expiration (facultatif)")}</Label>
                <Input id={`${id}-expires`} type="date" value={data.expires_on} onChange={(e) => set('expires_on', e.target.value)} />
                <p className="text-muted-foreground text-xs">{t('CIN, carte de séjour, aptitude médicale… : alerte 30 jours avant.')}</p>
                <InputError message={errors.expires_on} />
            </div>
        </>
    );
}

/** What describes a document, when adding and when editing it. */
export function DetailFields({ id, data, set, errors, categories, tags }: DetailFieldsProps) {
    return (
        <>
            <div className="space-y-1">
                <Label htmlFor={`${id}-category`}>{t('Type de document')}</Label>
                <select id={`${id}-category`} className={selectClass} value={data.category} onChange={(e) => set('category', e.target.value)}>
                    {categories.map((category) => (
                        <option key={category.value} value={category.value}>
                            {t(category.label)}
                        </option>
                    ))}
                </select>
                <InputError message={errors.category} />
            </div>
            <div className="space-y-1">
                <Label htmlFor={`${id}-title`}>{t('Intitulé (facultatif)')}</Label>
                <Input
                    id={`${id}-title`}
                    maxLength={150}
                    value={data.title}
                    onChange={(e) => set('title', e.target.value)}
                    placeholder={t('Ex. : Master en finance')}
                />
                <InputError message={errors.title} />
            </div>
            <Dates id={id} data={data} set={set} errors={errors} />
            <div className="space-y-1 sm:col-span-2">
                <Label htmlFor={`${id}-tags`}>{t('Étiquettes (facultatif)')}</Label>
                <TagInput id={`${id}-tags`} value={data.tags} onChange={(value) => set('tags', value)} known={tags} />
                <InputError message={tagError(errors)} />
            </div>
        </>
    );
}

export function FileField({ id, maxKb, error, onChange }: { id: string; maxKb: number; error?: string; onChange: (file: File | null) => void }) {
    return (
        <div className="space-y-1">
            <Label htmlFor={`${id}-file`}>{t('Fichier')}</Label>
            <Input id={`${id}-file`} type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => onChange(e.target.files?.[0] ?? null)} required />
            <p className="text-muted-foreground text-xs">
                {t('PDF, JPG ou PNG,')} {maxKb / 1024} {t('Mo maximum.')}
            </p>
            <InputError message={error} />
        </div>
    );
}

function Actions({ processing, onClose }: { processing: boolean; onClose: () => void }) {
    return (
        <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={onClose}>
                {t('Annuler')}
            </Button>
            <Button disabled={processing}>{t('Enregistrer')}</Button>
        </div>
    );
}

/** Title, type, dates and tags of a document; its file stays. */
export function EditDocumentDialog(props: { document: FolderDocument; categories: CategoryOption[]; tags: string[]; onClose: () => void }) {
    const { document, categories, tags, onClose } = props;
    const { data, setData, put, processing, errors } = useForm<DetailValues>({
        category: document.category,
        title: document.title ?? '',
        document_date: document.document_date ?? '',
        expires_on: document.expires_on ?? '',
        tags: document.tags,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        put(`/admin/employee-documents/${document.id}`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Modifier les informations')}</DialogTitle>
                    <DialogDescription>{t('Le fichier ne change pas. Pour un nouveau fichier, utilisez « Remplacer ».')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <DetailFields
                            id="edit-doc"
                            data={data}
                            set={(key, value) => setData((current) => ({ ...current, [key]: value }))}
                            errors={errors}
                            categories={categories}
                            tags={tags}
                        />
                    </div>
                    <Actions processing={processing} onClose={onClose} />
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** A newer file takes the place of the current one, which is kept. */
export function ReplaceDocumentDialog({ document, maxKb, onClose }: { document: FolderDocument; maxKb: number; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm<{ file: File | null; document_date: string; expires_on: string }>({
        file: null,
        document_date: '',
        expires_on: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(`/admin/employee-documents/${document.id}/versions`, { preserveScroll: true, forceFormData: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Remplacer « :name »', { name: document.title || t(document.category_label) })}</DialogTitle>
                    <DialogDescription>{t('L’ancien fichier reste dans le dossier, avec ses dates. Indiquez celles du nouveau.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <FileField id="replace-doc" maxKb={maxKb} error={errors.file} onChange={(file) => setData('file', file)} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Dates
                            id="replace-doc"
                            data={data}
                            set={(key, value) => setData((current) => ({ ...current, [key]: value }))}
                            errors={errors}
                        />
                    </div>
                    <Actions processing={processing} onClose={onClose} />
                </form>
            </DialogContent>
        </Dialog>
    );
}
