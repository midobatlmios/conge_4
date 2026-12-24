import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { DetailFields, EditDocumentDialog, FileField, ReplaceDocumentDialog } from '@/components/employees/DocumentDialogs';
import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { FileText, FolderOpen, Image, Pencil, RefreshCw, Trash2, Upload } from 'lucide-react';
import { FormEvent, useState } from 'react';

/** A file that a newer one replaced. */
export type DocumentVersion = {
    id: number;
    version: number;
    original_name: string;
    size: number;
    document_date: string | null;
    expires_on: string | null;
    added_on: string | null;
    added_by: string | null;
    replaced_on: string | null;
};

/** A document of an employee's folder, as EmployeeDocumentController::folder() sends it. */
export type FolderDocument = {
    id: number;
    category: string;
    category_label: string;
    title: string | null;
    /** Signed or issued on. */
    document_date: string | null;
    tags: string[];
    version: number;
    /** Empty for the employee. */
    versions: DocumentVersion[];
    expires_on: string | null;
    /** Expired, or expiring within the alert window (30 days). */
    expiry: 'expired' | 'soon' | null;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    /** The day the current file was added. */
    created_at: string;
};

export type CategoryOption = { value: string; label: string };

export function formatSize(bytes: number): string {
    return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} Mo` : `${Math.max(1, Math.round(bytes / 1024))} Ko`;
}

export function ExpiryBadge({ expiry, expiresOn }: { expiry: FolderDocument['expiry']; expiresOn: string | null }) {
    if (!expiresOn) return null;
    if (expiry === 'expired') {
        return (
            <Badge variant="destructive">
                {t('Expiré le')} {formatDate(expiresOn)}
            </Badge>
        );
    }
    if (expiry === 'soon') {
        return (
            <Badge variant="outline" className="border-orange-500 text-orange-700 dark:text-orange-400">
                {t('Expire le')} {formatDate(expiresOn)}
            </Badge>
        );
    }
    return (
        <span className="text-muted-foreground text-xs">
            {t("Valable jusqu'au")} {formatDate(expiresOn)}
        </span>
    );
}

interface DocumentFolderProps {
    documents: FolderDocument[];
    /** HR adding/changing documents (not in their own folder). Without it the list is read-only. */
    upload?: { employeeId: number; categories: CategoryOption[]; tags: string[]; maxKb: number };
}

export function TagBadges({ tags }: { tags: string[] }) {
    return tags.map((tag) => (
        <Badge key={tag} variant="secondary">
            {tag}
        </Badge>
    ));
}

/** Lower case, without accents, as the search page compares. */
const plain = (text: string) =>
    text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

/** The files a newer one replaced (HR and Paie). */
function OldVersions({ document, canDelete }: { document: FolderDocument; canDelete: boolean }) {
    const remove = async (version: DocumentVersion) => {
        const ok = await confirmAction({
            title: t('Supprimer la version :n ?', { n: version.version }),
            description: t('Ce fichier sera effacé définitivement. Le document actuel reste.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/employee-document-versions/${version.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <details className="text-sm">
            <summary className="text-muted-foreground cursor-pointer text-xs">
                {t('Anciennes versions (:n)', { n: document.versions.length })}
            </summary>
            <ul className="mt-2 space-y-2 border-s ps-3">
                {document.versions.map((version) => (
                    <li key={version.id} className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                            <a
                                href={`/admin/employee-document-versions/${version.id}`}
                                target="_blank"
                                rel="noopener"
                                className="block truncate hover:underline"
                            >
                                {t('Version :n', { n: version.version })} · {version.original_name}
                            </a>
                            <p className="text-muted-foreground text-xs">
                                {[
                                    formatSize(version.size),
                                    version.document_date && t('daté du :date', { date: formatDate(version.document_date) }),
                                    version.expires_on && t('valable jusqu’au :date', { date: formatDate(version.expires_on) }),
                                    version.added_on && t('ajouté le :date', { date: formatDate(version.added_on) }),
                                    version.added_by && t('par :name', { name: version.added_by }),
                                    version.replaced_on && t('remplacé le :date', { date: formatDate(version.replaced_on) }),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        {canDelete && (
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={t('Supprimer la version :n', { n: version.version })}
                                onClick={() => remove(version)}
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </details>
    );
}

/** An employee's document folder: list, and for HR an upload form, edit, replace and delete. */
export default function DocumentFolder({ documents, upload }: DocumentFolderProps) {
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<FolderDocument | null>(null);
    const [replacing, setReplacing] = useState<FolderDocument | null>(null);
    // A new key empties the file field after an upload.
    const [formKey, setFormKey] = useState(0);
    const form = useForm<{ category: string; title: string; document_date: string; expires_on: string; tags: string[]; file: File | null }>({
        category: upload?.categories[0]?.value ?? '',
        title: '',
        document_date: '',
        expires_on: '',
        tags: [],
        file: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!upload) return;
        form.post(`/admin/users/${upload.employeeId}/documents`, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                setFormKey((key) => key + 1);
            },
        });
    };

    const remove = async (document: FolderDocument) => {
        const ok = await confirmAction({
            title: t('Supprimer ce document ?'),
            description:
                document.versions.length > 0
                    ? t('« :name » et ses anciennes versions (:n) seront effacés.', {
                          name: document.title || document.category_label,
                          n: document.versions.length,
                      })
                    : t('« :name » sera retiré du dossier et le fichier effacé.', { name: document.title || document.category_label }),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/employee-documents/${document.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const words = plain(search).split(/\s+/).filter(Boolean);
    const shown = documents.filter((document) => {
        const text = plain(
            [document.title, document.category_label, t(document.category_label), document.original_name, ...document.tags].filter(Boolean).join(' '),
        );
        return words.every((word) => text.includes(word));
    });

    return (
        <div className="space-y-6">
            {documents.length > 1 && (
                <Input
                    type="search"
                    aria-label={t('Chercher dans ce dossier')}
                    placeholder={t('Chercher dans ce dossier')}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            )}
            {documents.length === 0 ? (
                <EmptyState
                    icon={FolderOpen}
                    title={t('Aucun document dans le dossier')}
                    description={t('Contrat, copie CIN, diplômes… ajoutés par le service RH.')}
                />
            ) : shown.length === 0 ? (
                <p className="text-muted-foreground text-sm">{t('Aucun document ne correspond.')}</p>
            ) : (
                <ul className="divide-y rounded-md border">
                    {shown.map((document) => {
                        const Icon = document.mime_type.startsWith('image/') ? Image : FileText;
                        const name = document.title || t(document.category_label);
                        return (
                            <li key={document.id} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:justify-between">
                                <div className="flex min-w-0 items-start gap-3">
                                    <Icon className="text-muted-foreground mt-0.5 h-5 w-5 shrink-0" />
                                    <div className="min-w-0 space-y-1">
                                        <a
                                            href={`/employee-documents/${document.id}`}
                                            target="_blank"
                                            rel="noopener"
                                            className="block font-medium [overflow-wrap:anywhere] hover:underline"
                                        >
                                            {name}
                                        </a>
                                        <p className="text-muted-foreground text-xs [overflow-wrap:anywhere]">
                                            {document.title ? `${t(document.category_label)} · ` : ''}
                                            {document.document_date ? `${t('daté du :date', { date: formatDate(document.document_date) })} · ` : ''}
                                            {document.original_name} · {formatSize(document.size)} {t('· ajouté le')}{' '}
                                            {formatDate(document.created_at)}
                                            {document.uploaded_by ? ` ${t('par :name', { name: document.uploaded_by })}` : ''}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-1">
                                            <ExpiryBadge expiry={document.expiry} expiresOn={document.expires_on} />
                                            <TagBadges tags={document.tags} />
                                        </div>
                                        {document.versions.length > 0 && <OldVersions document={document} canDelete={Boolean(upload)} />}
                                    </div>
                                </div>
                                {upload && (
                                    <div className="flex shrink-0 gap-1">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title={t('Modifier')}
                                            aria-label={t('Modifier « :name »', { name })}
                                            onClick={() => setEditing(document)}
                                        >
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title={t('Remplacer')}
                                            aria-label={t('Remplacer « :name »', { name })}
                                            onClick={() => setReplacing(document)}
                                        >
                                            <RefreshCw className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title={t('Supprimer')}
                                            aria-label={t('Supprimer « :name »', { name })}
                                            className="text-red-700 hover:bg-red-50 hover:text-red-700 dark:text-red-400"
                                            onClick={() => remove(document)}
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            {upload && (
                <form onSubmit={submit} className="space-y-4 rounded-md border border-dashed p-4">
                    <h3 className="text-sm font-semibold">{t('Ajouter un document')}</h3>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <DetailFields
                            id="doc"
                            data={form.data}
                            set={(key, value) => form.setData((current) => ({ ...current, [key]: value }))}
                            errors={form.errors}
                            categories={upload.categories}
                            tags={upload.tags}
                        />
                        <FileField
                            key={formKey}
                            id="doc"
                            maxKb={upload.maxKb}
                            error={form.errors.file}
                            onChange={(file) => form.setData((current) => ({ ...current, file }))}
                        />
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            <Upload className="me-2 h-4 w-4" />
                            {form.processing ? t('Envoi…') : t('Ajouter au dossier')}
                        </Button>
                    </div>
                </form>
            )}

            {upload && editing && (
                <EditDocumentDialog document={editing} categories={upload.categories} tags={upload.tags} onClose={() => setEditing(null)} />
            )}
            {upload && replacing && <ReplaceDocumentDialog document={replacing} maxKb={upload.maxKb} onClose={() => setReplacing(null)} />}
        </div>
    );
}
