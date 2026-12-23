import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { FormEvent, ReactNode } from 'react';

type Num = number | string;

type EmployerRate = {
    key: string;
    label: string;
    capped: boolean;
    rate: Num;
};

type Bracket = {
    /** Annual upper limit in DH; null for the last bracket (no limit). */
    upper_annual: Num | null;
    rate: Num;
    deduction_annual: Num;
};

type Rates = {
    year: number;
    monthly_hours: Num;
    days_per_month: Num;
    cnss_employee_rate: Num;
    cnss_ceiling: Num;
    amo_employee_rate: Num;
    employer: EmployerRate[];
    professional_threshold: Num;
    professional_low_rate: Num;
    professional_high_rate: Num;
    professional_cap_annual: Num;
    ir_brackets: Bracket[];
    family_deduction_annual: Num;
    family_deduction_max_persons: Num;
    seniority: { years: Num; rate: Num }[];
    overtime: { majoration: string; factor: Num }[];
    holiday_work_factor: Num;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Taux de paie', href: '/admin/payroll-rates' },
];

/** One labelled number input with its unit and error. */
function Field({
    id,
    label,
    unit,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    unit: string;
    value: Num;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex items-center gap-2">
                <Input id={id} type="number" step="any" min="0" required value={value} onChange={(e) => onChange(e.target.value)} />
                <span className="text-muted-foreground w-16 shrink-0 text-sm">{unit}</span>
            </div>
            <InputError message={error} />
        </div>
    );
}

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                {description && <CardDescription>{description}</CardDescription>}
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

type PayrollRatesProps = { years: number[]; rates: Rates };

/** The company's payroll rates (Administrateur), one page per year: checked every January with the accountant. */
export default function PayrollRates(props: PayrollRatesProps) {
    // A new form for each year, not the previous year's values.
    return <RatesForm key={props.rates.year} {...props} />;
}

function RatesForm({ years, rates }: PayrollRatesProps) {
    const form = useForm<Rates>(rates);
    const errors = form.errors as Record<string, string | undefined>;
    const set =
        <K extends keyof Rates>(key: K) =>
        (value: string) =>
            form.setData(key, value as Rates[K]);
    const setRow = <K extends 'employer' | 'ir_brackets' | 'seniority' | 'overtime'>(key: K, index: number, field: string, value: string | null) =>
        form.setData(key, form.data[key].map((row, i) => (i === index ? { ...row, [field]: value } : row)) as Rates[K]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, employer: Object.fromEntries(data.employer.map((e) => [e.key, e.rate])) }));
        form.put('/admin/payroll-rates', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Taux de paie')} />
            <form onSubmit={submit} className="container mx-auto max-w-3xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-xl">
                        <h1 className="text-2xl font-bold">{t('Taux de paie :year', { year: rates.year })}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Un bulletin utilise les taux de l’année de son mois. Ceux des lois de finances publiées sont déjà saisis : faites-les vérifier par votre comptable chaque année en janvier.',
                            )}
                        </p>
                    </div>
                    <select
                        aria-label={t('Année')}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                        value={rates.year}
                        onChange={(event) => router.get('/admin/payroll-rates', { year: event.target.value })}
                    >
                        {years.map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </select>
                </div>

                <div
                    role="note"
                    className="flex items-start gap-3 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-300"
                >
                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>
                        {t(
                            'Un changement vaut pour :year et les années suivantes, jusqu’à ce qu’une loi ou vous-même changiez ce taux. Il s’applique aux bulletins préparés ou recalculés ensuite ; les mois validés gardent leurs montants.',
                            { year: rates.year },
                        )}
                    </p>
                </div>

                <Section title={t('Cotisations salariales')}>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field
                            id="cnss_employee_rate"
                            label={t('CNSS salarié')}
                            unit="%"
                            value={form.data.cnss_employee_rate}
                            error={errors.cnss_employee_rate}
                            onChange={set('cnss_employee_rate')}
                        />
                        <Field
                            id="cnss_ceiling"
                            label={t('Plafond CNSS')}
                            unit={t('DH / mois')}
                            value={form.data.cnss_ceiling}
                            error={errors.cnss_ceiling}
                            onChange={set('cnss_ceiling')}
                        />
                        <Field
                            id="amo_employee_rate"
                            label={t('AMO salarié')}
                            unit="%"
                            value={form.data.amo_employee_rate}
                            error={errors.amo_employee_rate}
                            onChange={set('amo_employee_rate')}
                        />
                    </div>
                </Section>

                <Section title={t('Charges patronales')}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {form.data.employer.map((item, i) => (
                            <Field
                                key={item.key}
                                id={`employer_${item.key}`}
                                label={item.capped ? `${t(item.label)} (${t('plafonnée')})` : t(item.label)}
                                unit="%"
                                value={item.rate}
                                error={errors[`employer.${item.key}`]}
                                onChange={(value) => setRow('employer', i, 'rate', value)}
                            />
                        ))}
                    </div>
                </Section>

                <Section title={t('Frais professionnels')}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="professional_threshold"
                            label={t('Seuil du brut imposable')}
                            unit={t('DH / mois')}
                            value={form.data.professional_threshold}
                            error={errors.professional_threshold}
                            onChange={set('professional_threshold')}
                        />
                        <Field
                            id="professional_cap_annual"
                            label={t('Plafond de la déduction')}
                            unit={t('DH / an')}
                            value={form.data.professional_cap_annual}
                            error={errors.professional_cap_annual}
                            onChange={set('professional_cap_annual')}
                        />
                        <Field
                            id="professional_low_rate"
                            label={t("Taux jusqu'au seuil")}
                            unit="%"
                            value={form.data.professional_low_rate}
                            error={errors.professional_low_rate}
                            onChange={set('professional_low_rate')}
                        />
                        <Field
                            id="professional_high_rate"
                            label={t('Taux au-delà du seuil')}
                            unit="%"
                            value={form.data.professional_high_rate}
                            error={errors.professional_high_rate}
                            onChange={set('professional_high_rate')}
                        />
                    </div>
                </Section>

                <Section title={t('Barème de l’IR')} description={t('Revenu net imposable annuel ; la dernière tranche n’a pas de plafond.')}>
                    <div className="space-y-2">
                        <div className="text-muted-foreground grid grid-cols-3 gap-3 text-xs font-medium">
                            <span>{t('Jusqu’à (DH / an)')}</span>
                            <span>{t('Taux (%)')}</span>
                            <span>{t('Somme à déduire (DH / an)')}</span>
                        </div>
                        {form.data.ir_brackets.map((bracket, i) => (
                            <div key={i} className="grid grid-cols-3 gap-3">
                                {bracket.upper_annual === null ? (
                                    <span className="text-muted-foreground self-center text-sm">{t('au-delà')}</span>
                                ) : (
                                    <Input
                                        type="number"
                                        step="any"
                                        min="0"
                                        required
                                        aria-label={t('Plafond de la tranche')}
                                        value={bracket.upper_annual}
                                        onChange={(e) => setRow('ir_brackets', i, 'upper_annual', e.target.value)}
                                    />
                                )}
                                <Input
                                    type="number"
                                    step="any"
                                    min="0"
                                    required
                                    aria-label={t('Taux')}
                                    value={bracket.rate}
                                    onChange={(e) => setRow('ir_brackets', i, 'rate', e.target.value)}
                                />
                                <Input
                                    type="number"
                                    step="any"
                                    min="0"
                                    required
                                    aria-label={t('Somme à déduire')}
                                    value={bracket.deduction_annual}
                                    onChange={(e) => setRow('ir_brackets', i, 'deduction_annual', e.target.value)}
                                />
                            </div>
                        ))}
                        <InputError message={errors.ir_brackets} />
                    </div>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <Field
                            id="family_deduction_annual"
                            label={t('Déduction pour charges de famille')}
                            unit={t('DH / an / pers.')}
                            value={form.data.family_deduction_annual}
                            error={errors.family_deduction_annual}
                            onChange={set('family_deduction_annual')}
                        />
                        <Field
                            id="family_deduction_max_persons"
                            label={t('Personnes à charge (maximum)')}
                            unit={t('pers.')}
                            value={form.data.family_deduction_max_persons}
                            error={errors.family_deduction_max_persons}
                            onChange={set('family_deduction_max_persons')}
                        />
                    </div>
                </Section>

                <Section title={t('Prime d’ancienneté')} description={t('Taux appliqué au salaire de base à partir du nombre d’années de service.')}>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {form.data.seniority.map((step, i) => (
                            <Field
                                key={i}
                                id={`seniority_${i}`}
                                label={`${t('À partir de')} ${step.years} ${t('ans')}`}
                                unit="%"
                                value={step.rate}
                                error={errors[`seniority.${i}.rate`]}
                                onChange={(value) => setRow('seniority', i, 'rate', value)}
                            />
                        ))}
                    </div>
                </Section>

                <Section
                    title={t('Heures et heures supplémentaires')}
                    description={t(
                        'Jour férié travaillé par une équipe : part ajoutée au salaire du mois. ×1 paie ces heures en double, comme le prévoit l’art. 224 du Code du travail.',
                    )}
                >
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field
                            id="monthly_hours"
                            label={t('Heures par mois')}
                            unit="h"
                            value={form.data.monthly_hours}
                            error={errors.monthly_hours}
                            onChange={set('monthly_hours')}
                        />
                        <Field
                            id="days_per_month"
                            label={t('Jours par mois (absences)')}
                            unit={t('jours')}
                            value={form.data.days_per_month}
                            error={errors.days_per_month}
                            onChange={set('days_per_month')}
                        />
                        {form.data.overtime.map((o, i) => (
                            <Field
                                key={o.majoration}
                                id={`overtime_${o.majoration}`}
                                label={`${t('Majoration')} ${o.majoration} %`}
                                unit="×"
                                value={o.factor}
                                error={errors[`overtime.${i}.factor`]}
                                onChange={(value) => setRow('overtime', i, 'factor', value)}
                            />
                        ))}
                        <Field
                            id="holiday_work_factor"
                            label={t('Jour férié travaillé')}
                            unit="×"
                            value={form.data.holiday_work_factor}
                            error={errors.holiday_work_factor}
                            onChange={set('holiday_work_factor')}
                        />
                    </div>
                </Section>

                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {t('Enregistrer les taux')}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
