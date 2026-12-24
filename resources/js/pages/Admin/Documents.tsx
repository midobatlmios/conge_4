import { type CategoryOption, ExpiryBadge, type FolderDocument, formatSize, TagBadges } from '@/components/employees/DocumentFolder';
import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FolderSearch, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

type FoundDocument = Omit<FolderDocument, 'versions' | 'uploaded_by'> & {
    user_id: number;
    employee: string | null;
    department: string | null;
    /** Their account is deactivated. */
    former: boolean;
};

interface Filters {
    q?: string;
    type?: string;
    tag?: string;
    department?: string;
    people?: string;
    expiry?: string;
    from?: string;
    to?: string;
}

interface DocumentsProps {
    documents: { data: FoundDocument[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filters: Filters;
    categories: CategoryOption[];
    tags: string[];
    departments: { id: number; name: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Documents', href: '/admin/documents' },
];

const selectClass = 'border-input bg-background h-9 max-w-56 rounded-md border px-3 text-sm';

// On a small screen the first column says it all, instead of four columns off screen.
const wideOnly = 'hidden lg:table-cell';

/** Every document of the employees' folders, searched and filtered (Admin, RH, Paie). */
export default function Documents({ documents, filters, categories, tags, departments }: DocumentsProps) {
    const [q, setQ] = useState(filters.q ?? '');

    const filter = (next: Filters) => {
        const params = { ...filters, q, ...next };
        router.get('/admin/documents', Object.fromEntries(Object.entries(params).filter(([, value]) => value)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        filter({});
    };

    const select = (key: keyof Filters, label: string, all: string, options: { value: string; label: string }[]) => (
        <select aria-label={label} className={selectClass} value={filters[key] ?? ''} onChange={(e) => filter({ [key]: e.target.value })}>
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Documents')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Documents')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t('Les documents de tous les dossiers. Pour en ajouter ou en modifier un, ouvrez la fiche de l’employé.')}
                    </p>
                </div>

                <form onSubmit={submit} className="flex gap-2" role="search">
                    <Input
                        type="search"
                        maxLength={100}
                        aria-label={t('Chercher un document')}
                        placeholder={t('Intitulé, type, étiquette, nom du fichier ou de l’employé')}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                    />
                    <Button type="submit">
                        <Search className="me-2 h-4 w-4" aria-hidden /> {t('Chercher')}
                    </Button>
                </form>

                <div className="flex flex-wrap items-center gap-2">
                    {select(
                        'type',
                        t('Type de document'),
                        t('Tous les types'),
                        categories.map((one) => ({ value: one.value, label: t(one.label) })),
                    )}
                    {tags.length > 0 &&
                        select(
                            'tag',
                            t('Étiquette'),
                            t('Toutes les étiquettes'),
                            tags.map((tag) => ({ value: tag, label: tag })),
                        )}
                    {select(
                        'department',
                        t('Département'),
                        t('Tous les départements'),
                        departments.map((one) => ({ value: String(one.id), label: one.name })),
                    )}
                    {select('people', t('Employés'), t('Actuels et anciens'), [
                        { value: 'active', label: t('Employés actuels') },
                        { value: 'former', label: t('Anciens employés') },
                    ])}
                    {select('expiry', t('Expiration'), t('Toutes les expirations'), [
                        { value: 'expired', label: t('Expirés') },
                        { value: 'soon', label: t('Expirent bientôt') },
                    ])}
                    <label className="flex items-center gap-2 text-sm">
                        {t('Du')}
                        <Input
                            type="date"
                            className="w-auto"
                            value={filters.from ?? ''}
                            max={filters.to}
                            onChange={(e) => filter({ from: e.target.value })}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        {t('Au')}
                        <Input
                            type="date"
                            className="w-auto"
                            value={filters.to ?? ''}
                            min={filters.from}
                            onChange={(e) => filter({ to: e.target.value })}
                        />
                    </label>
                    {Object.keys(filters).length > 0 && (
                        <Button variant="ghost" asChild>
                            <Link href="/admin/documents" onClick={() => setQ('')}>
                                {t('Tout effacer')}
                            </Link>
                        </Button>
                    )}
                </div>

                <p className="text-muted-foreground text-sm" role="status">
                    {t(':n document(s)', { n: documents.total })}
                </p>

                <Card>
                    <CardContent className="overflow-x-auto">
                        {documents.data.length === 0 ? (
                            <EmptyState
                                icon={FolderSearch}
                                title={t('Aucun document trouvé')}
                                description={t('Essayez avec moins de mots ou retirez un filtre.')}
                                className="border-0"
                            />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Document')}</TableHead>
                                        <TableHead className={wideOnly}>{t('Employé')}</TableHead>
                                        <TableHead className={wideOnly}>{t('Date')}</TableHead>
                                        <TableHead className={wideOnly}>{t('Expiration')}</TableHead>
                                        <TableHead className={wideOnly}>{t('Étiquettes')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {documents.data.map((document) => (
                                        <TableRow key={document.id}>
                                            <TableCell className="whitespace-normal">
                                                <div className="min-w-56">
                                                    <a
                                                        href={`/employee-documents/${document.id}`}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className="font-medium [overflow-wrap:anywhere] hover:underline"
                                                    >
                                                        {document.title || t(document.category_label)}
                                                    </a>
                                                    <p className="text-muted-foreground text-xs [overflow-wrap:anywhere]">
                                                        {document.title ? `${t(document.category_label)} · ` : ''}
                                                        {document.original_name} · {formatSize(document.size)}
                                                        {document.version > 1 ? ` · ${t('Version :n', { n: document.version })}` : ''}
                                                    </p>
                                                    <div className="mt-1 space-y-1 lg:hidden">
                                                        <p>
                                                            <Link href={`/admin/users/${document.user_id}`} className="hover:underline">
                                                                {document.employee}
                                                            </Link>
                                                            <span className="text-muted-foreground">
                                                                {' · '}
                                                                {formatDate(document.document_date ?? document.created_at)}
                                                            </span>
                                                        </p>
                                                        <div className="flex flex-wrap items-center gap-1">
                                                            <ExpiryBadge expiry={document.expiry} expiresOn={document.expires_on} />
                                                            <TagBadges tags={document.tags} />
                                                        </div>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell className={wideOnly}>
                                                <Link href={`/admin/users/${document.user_id}`} className="hover:underline">
                                                    {document.employee}
                                                </Link>
                                                <p className="text-muted-foreground text-xs">
                                                    {[document.department, document.former && t('Ancien employé')].filter(Boolean).join(' · ')}
                                                </p>
                                            </TableCell>
                                            <TableCell className={wideOnly}>
                                                {formatDate(document.document_date ?? document.created_at)}
                                                {!document.document_date && <p className="text-muted-foreground text-xs">{t('date d’ajout')}</p>}
                                            </TableCell>
                                            <TableCell className={wideOnly}>
                                                {document.expires_on ? (
                                                    <ExpiryBadge expiry={document.expiry} expiresOn={document.expires_on} />
                                                ) : (
                                                    <span className="text-muted-foreground">—</span>
                                                )}
                                            </TableCell>
                                            <TableCell className={wideOnly}>
                                                <div className="flex flex-wrap gap-1">
                                                    <TagBadges tags={document.tags} />
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                {documents.links.length > 3 && (
                    <nav className="flex flex-wrap justify-center gap-1" aria-label={t('Pages')}>
                        {documents.links.map((link, index) =>
                            link.url ? (
                                <Button key={index} variant={link.active ? 'default' : 'outline'} size="sm" asChild>
                                    <Link href={link.url} preserveState dangerouslySetInnerHTML={{ __html: link.label }} />
                                </Button>
                            ) : (
                                <Button key={index} variant="outline" size="sm" disabled>
                                    <span dangerouslySetInnerHTML={{ __html: link.label }} />
                                </Button>
                            ),
                        )}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
