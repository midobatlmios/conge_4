import EmptyState from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { useSingleAddress } from '@/lib/single-address';
import { Head, Link, router } from '@inertiajs/react';
import { Building2, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

type CompanyRow = {
    id: number;
    name: string;
    slug: string;
    url: string;
    status: string;
    billing_cycle: string;
    active_employees: number;
    signed_up_at: string | null;
    last_active_at: string | null;
};

type Filters = { search: string | null; status: string | null; cycle: string | null; activity: string | null; sort: string };

interface CompaniesProps {
    companies: { data: CompanyRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filters: Filters;
    statuses: Record<string, string>;
    cycles: Record<string, string>;
    sorts: Record<string, string>;
    inactiveAfterDays: number;
}

const selectClass = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');

/** Companies on the platform (8.29): counts and dates only, no personal data. In French only. */
export default function Companies({ companies, filters, statuses, cycles, sorts, inactiveAfterDays }: CompaniesProps) {
    const single = useSingleAddress();
    const [search, setSearch] = useState(filters.search ?? '');

    const filter = (next: Partial<Filters>) => {
        const params = { ...filters, ...next };
        router.get(route('platform.companies.index'), Object.fromEntries(Object.entries(params).filter(([, value]) => value)), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const submitSearch: FormEventHandler = (e) => {
        e.preventDefault();
        filter({ search: search.trim() || null });
    };

    const inactiveSince = Date.now() - inactiveAfterDays * 24 * 60 * 60 * 1000;
    const filtered = Boolean(filters.search || filters.status || filters.cycle || filters.activity);

    return (
        <PlatformLayout>
            <Head title="Entreprises" />
            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold">Entreprises</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {companies.total} entreprise{companies.total > 1 ? 's' : ''}
                        {filtered ? ' correspondant aux filtres' : ''}.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <form onSubmit={submitSearch} className="flex gap-2" role="search">
                        <Input
                            aria-label="Rechercher une entreprise"
                            placeholder={single ? 'Nom ou identifiant' : 'Nom ou sous-domaine'}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="h-9 w-56"
                        />
                        <Button type="submit" variant="outline" size="sm" className="h-9">
                            <Search className="size-4" aria-hidden />
                            Rechercher
                        </Button>
                    </form>
                    <select
                        aria-label="Statut"
                        className={selectClass}
                        value={filters.status ?? ''}
                        onChange={(e) => filter({ status: e.target.value || null })}
                    >
                        <option value="">Tous les statuts</option>
                        {Object.entries(statuses).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Cycle de facturation"
                        className={selectClass}
                        value={filters.cycle ?? ''}
                        onChange={(e) => filter({ cycle: e.target.value || null })}
                    >
                        <option value="">Tous les cycles</option>
                        {Object.entries(cycles).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Activité"
                        className={selectClass}
                        value={filters.activity ?? ''}
                        onChange={(e) => filter({ activity: e.target.value || null })}
                    >
                        <option value="">Toute activité</option>
                        <option value="inactive">Inactives depuis {inactiveAfterDays} jours</option>
                    </select>
                    <select aria-label="Trier par" className={selectClass} value={filters.sort} onChange={(e) => filter({ sort: e.target.value })}>
                        {Object.entries(sorts).map(([value, label]) => (
                            <option key={value} value={value}>
                                Tri : {label}
                            </option>
                        ))}
                    </select>
                    {filtered && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                setSearch('');
                                filter({ search: null, status: null, cycle: null, activity: null });
                            }}
                        >
                            Effacer les filtres
                        </Button>
                    )}
                </div>

                <Card>
                    <CardContent className="overflow-x-auto">
                        {companies.data.length === 0 ? (
                            <EmptyState
                                icon={Building2}
                                title={filtered ? 'Aucune entreprise ne correspond' : 'Aucune entreprise inscrite'}
                                description={filtered ? 'Modifiez la recherche ou les filtres.' : 'Les entreprises inscrites apparaîtront ici.'}
                                className="border-0"
                            />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Entreprise</TableHead>
                                        <TableHead>{single ? 'Identifiant' : 'Sous-domaine'}</TableHead>
                                        <TableHead>Statut</TableHead>
                                        <TableHead>Cycle</TableHead>
                                        <TableHead className="text-end">Employés actifs</TableHead>
                                        <TableHead>Inscription</TableHead>
                                        <TableHead>Dernière activité</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {companies.data.map((company) => {
                                        const inactive = !company.last_active_at || new Date(company.last_active_at).getTime() < inactiveSince;

                                        return (
                                            <TableRow key={company.id}>
                                                <TableCell className="font-medium">
                                                    <Link href={route('platform.companies.show', company.id)} className="hover:underline">
                                                        {company.name}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    {single ? (
                                                        <span className="text-muted-foreground">{company.slug}</span>
                                                    ) : (
                                                        <a
                                                            href={company.url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="text-muted-foreground hover:underline"
                                                        >
                                                            {company.slug}
                                                        </a>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={company.status === 'active' ? 'secondary' : 'destructive'}>
                                                        {statuses[company.status] ?? company.status}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>{cycles[company.billing_cycle] ?? company.billing_cycle}</TableCell>
                                                <TableCell className="text-end tabular-nums">{company.active_employees}</TableCell>
                                                <TableCell className="whitespace-nowrap tabular-nums">{date(company.signed_up_at)}</TableCell>
                                                <TableCell className="whitespace-nowrap tabular-nums">
                                                    {date(company.last_active_at)}
                                                    {inactive && (
                                                        <Badge variant="outline" className="ms-2">
                                                            Inactive
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                {companies.links.length > 3 && (
                    <nav className="flex flex-wrap justify-center gap-1" aria-label="Pages">
                        {companies.links.map((link, index) => (
                            <Button
                                key={index}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={Boolean(link.url)}
                            >
                                {link.url ? (
                                    <Link href={link.url} preserveScroll dangerouslySetInnerHTML={{ __html: link.label }} />
                                ) : (
                                    <span dangerouslySetInnerHTML={{ __html: link.label }} />
                                )}
                            </Button>
                        ))}
                    </nav>
                )}
            </div>
        </PlatformLayout>
    );
}
