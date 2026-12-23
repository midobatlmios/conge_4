import { CaseList, CaseSummary } from '@/components/discipline/discipline';
import { SelectField, TextAreaField, TextField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface DisciplineProps {
    cases: CaseSummary[];
    /** Employees this person may open a case about. */
    people: { id: number; name: string }[];
    sanctions: { value: string; label: string }[];
    /** From an employee's file: the form opens on them. */
    employee: number | null;
}

/** « Dossiers disciplinaires »: cases under way and closed, and opening one. */
export default function Discipline({ cases, people, sanctions, employee }: DisciplineProps) {
    const [adding, setAdding] = useState(employee !== null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Dossiers disciplinaires'), href: '/admin/disciplinaire' },
    ];
    const finished = (item: CaseSummary) => ['notified', 'dropped', 'cancelled'].includes(item.state);
    const underWay = cases.filter((item) => !finished(item));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Dossiers disciplinaires')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Dossiers disciplinaires')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Avertissement, blâme et mise à pied, avec les étapes et les délais du Code du travail (articles 37, 38, 62 et 63). Visibles par RH et l’Administrateur seulement ; chaque consultation est journalisée.',
                            )}
                        </p>
                    </div>
                    {!adding && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="me-2 h-4 w-4" /> {t('Ouvrir un dossier')}
                        </Button>
                    )}
                </div>

                {adding && <NewCase people={people} sanctions={sanctions} employee={employee} onDone={() => setAdding(false)} />}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            {t('En cours')} <Badge variant="secondary">{underWay.length}</Badge>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <CaseList cases={underWay} withName empty={t('Aucun dossier en cours.')} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Terminés')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <CaseList cases={cases.filter(finished)} withName empty={t('Aucun dossier terminé.')} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function NewCase({ people, sanctions, employee, onDone }: Omit<DisciplineProps, 'cases'> & { onDone: () => void }) {
    const today = new Date().toLocaleDateString('sv-SE');
    const form = useForm({
        user_id: employee && people.some((person) => person.id === employee) ? String(employee) : '',
        sanction: 'avertissement',
        facts_on: '',
        noticed_on: today,
        facts: '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/disciplinaire');
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Nouveau dossier')}</CardTitle>
                <CardDescription>{t('La sanction envisagée peut changer tant que la décision n’est pas prise.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <SelectField
                        id="case-user"
                        label={t('Employé')}
                        value={data.user_id}
                        onValue={(value) => setData('user_id', value)}
                        options={people.map((person) => ({ value: person.id, label: person.name }))}
                        placeholder={t('Choisir…')}
                        error={errors.user_id}
                        required
                    />
                    <SelectField
                        id="case-sanction"
                        label={t('Sanction envisagée')}
                        value={data.sanction}
                        onValue={(value) => setData('sanction', value)}
                        options={sanctions.map((sanction) => ({ ...sanction, label: t(sanction.label) }))}
                        error={errors.sanction}
                    />
                    <TextField
                        id="case-facts-on"
                        type="date"
                        label={t('Date des faits')}
                        value={data.facts_on}
                        onValue={(value) => setData('facts_on', value)}
                        error={errors.facts_on}
                        max={today}
                        required
                    />
                    <TextField
                        id="case-noticed-on"
                        type="date"
                        label={t('Constatés le')}
                        hint={t('Les 8 jours pour entendre l’employé partent de cette date.')}
                        value={data.noticed_on}
                        onValue={(value) => setData('noticed_on', value)}
                        error={errors.noticed_on}
                        max={today}
                        required
                    />
                    <TextAreaField
                        id="case-facts"
                        className="sm:col-span-2"
                        label={t('Faits reprochés')}
                        hint={t('Des faits précis et datés : ce texte figure sur la convocation et la décision.')}
                        value={data.facts}
                        onValue={(value) => setData('facts', value)}
                        error={errors.facts}
                        maxLength={5000}
                        required
                    />
                    <div className="flex gap-2 sm:col-span-2">
                        <Button type="submit" disabled={processing}>
                            {t('Ouvrir le dossier')}
                        </Button>
                        <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                            {t('Annuler')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
