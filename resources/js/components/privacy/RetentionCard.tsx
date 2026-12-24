import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export interface Periods {
    medical_certificates_years: number;
    personal_data_years: number;
    anonymize_after_years: number;
    candidates_years: number;
}

interface RetentionCardProps {
    periods: Periods;
    limits: Record<keyof Periods, [number, number]>;
    /** Years by type of folder document, only those shorter than the folder. */
    documentPeriods: Record<string, number>;
    documentTypes: { value: string; label: string }[];
}

/** The company's own retention periods, within RetentionRules::LIMITS. */
export default function RetentionCard({ periods, limits, documentPeriods, documentTypes }: RetentionCardProps) {
    const { data, setData, setDefaults, put, processing, errors, isDirty } = useForm({
        medical_certificates_years: String(periods.medical_certificates_years),
        personal_data_years: String(periods.personal_data_years),
        anonymize_after_years: String(periods.anonymize_after_years),
        candidates_years: String(periods.candidates_years),
        documents: Object.fromEntries(documentTypes.map(({ value }) => [value, String(documentPeriods[value] ?? '')])) as Record<string, string>,
    });
    const documentError = Object.entries(errors as Record<string, string>).find(([key]) => key.startsWith('documents'))?.[1];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/privacy/durees', { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const fields: { key: keyof Periods; label: string }[] = [
        { key: 'medical_certificates_years', label: t('Certificats médicaux, après l’arrêt') },
        { key: 'personal_data_years', label: t('Dossier d’un ancien employé, après son départ') },
        { key: 'anonymize_after_years', label: t('Anonymisation, après le départ') },
        { key: 'candidates_years', label: t('Candidatures non retenues') },
    ];

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Régler les durées (en années)')}</CardTitle>
                <CardDescription>
                    {t(
                        'La CNDP ne fixe pas de durée : les données sont gardées le temps nécessaire, pas plus. Les valeurs proposées sont à valider par votre conseil juridique.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {fields.map(({ key, label }) => (
                            <div key={key} className="grid content-start gap-2">
                                <Label htmlFor={key}>{label}</Label>
                                <Input
                                    id={key}
                                    type="number"
                                    required
                                    min={limits[key][0]}
                                    max={limits[key][1]}
                                    className="max-w-32"
                                    value={data[key]}
                                    onChange={(e) => setData(key, e.target.value)}
                                    aria-describedby={`${key}-hint`}
                                />
                                <p id={`${key}-hint`} className="text-muted-foreground text-xs">
                                    {t('De :min à :max ans.', { min: limits[key][0], max: limits[key][1] })}
                                </p>
                                <InputError message={errors[key]} />
                            </div>
                        ))}
                    </div>
                    <details className="rounded-md border px-4 py-3" open={Object.keys(documentPeriods).length > 0 || undefined}>
                        <summary className="cursor-pointer text-sm font-medium">{t('Durées par type de document du dossier')}</summary>
                        <p className="text-muted-foreground mt-2 text-xs">
                            {t('Pour supprimer certains documents avant le reste du dossier. Vide : comme le dossier. Jamais plus long.')}
                        </p>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            {documentTypes.map(({ value, label }) => (
                                <div key={value} className="grid content-start gap-2">
                                    <Label htmlFor={`type-${value}`}>{t(label)}</Label>
                                    <Input
                                        id={`type-${value}`}
                                        type="number"
                                        min={1}
                                        max={data.personal_data_years || undefined}
                                        className="max-w-32"
                                        placeholder={data.personal_data_years}
                                        value={data.documents[value]}
                                        onChange={(e) => setData('documents', { ...data.documents, [value]: e.target.value })}
                                    />
                                </div>
                            ))}
                        </div>
                        <InputError message={documentError} className="mt-2" />
                    </details>
                    <p className="text-muted-foreground text-sm">
                        {t('Enregistrer ne supprime rien. La notice change avec les durées : chaque employé devra la relire et l’accepter.')}
                    </p>
                    <Button disabled={processing || !isDirty}>{t('Enregistrer')}</Button>
                </form>
            </CardContent>
        </Card>
    );
}
