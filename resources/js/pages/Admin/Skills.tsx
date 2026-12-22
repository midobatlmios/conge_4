import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import EmptyState from '@/components/empty-state';
import SkillsMatrix from '@/components/training/SkillsMatrix';
import { Matrix } from '@/components/training/training';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Sparkles, Trash2 } from 'lucide-react';
import { FormEvent } from 'react';

/** The company's skills matrix: the list of skills, and everyone's level in each. */
export default function Skills({ matrix }: { matrix: Matrix }) {
    const can = usePermissions();
    const form = useForm({ name: '' });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Compétences'), href: '/admin/competences' },
    ];

    const add = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/competences', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const rename = async (skill: { id: number; name: string }) => {
        const name = await promptValue({
            title: t('Renommer la compétence'),
            label: t('Nom'),
            defaultValue: skill.name,
            confirmLabel: t('Enregistrer'),
        });
        if (name) router.put(`/admin/competences/${skill.id}`, { name }, { preserveScroll: true, onError: toastErrors });
    };
    const remove = async (skill: { id: number; name: string }) => {
        const ok = await confirmAction({
            title: t('Supprimer la compétence « :name » ?', { name: skill.name }),
            description: t('Les niveaux enregistrés pour cette compétence seront supprimés.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/competences/${skill.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Compétences')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Compétences')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t('Qui sait faire quoi. Les niveaux viennent du service RH, des responsables et des feuilles de présence des formations.')}
                    </p>
                </div>

                {can.manage_hr && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Compétences suivies')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <form onSubmit={add} className="flex flex-wrap items-start gap-2">
                                <div>
                                    <Input
                                        aria-label={t('Nouvelle compétence')}
                                        placeholder={t('Ex. Excel, conduite de chariot, anglais…')}
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                        className="w-72"
                                        maxLength={100}
                                        required
                                    />
                                    {form.errors.name && <p className="mt-1 text-sm text-red-700 dark:text-red-400">{form.errors.name}</p>}
                                </div>
                                <Button type="submit" disabled={form.processing}>
                                    <Plus className="me-2 h-4 w-4" /> {t('Ajouter')}
                                </Button>
                            </form>
                            {matrix.skills.length > 0 && (
                                <ul className="flex flex-wrap gap-2 text-sm">
                                    {matrix.skills.map((skill) => (
                                        <li key={skill.id} className="flex items-center gap-1 rounded-md border ps-3">
                                            {skill.name}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t('Renommer :name', { name: skill.name })}
                                                onClick={() => rename(skill)}
                                            >
                                                <Pencil className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t('Supprimer :name', { name: skill.name })}
                                                onClick={() => remove(skill)}
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Matrice des compétences')}</CardTitle>
                        {can.manage_hr && <CardDescription>{t('Choisissez un niveau : il est enregistré aussitôt.')}</CardDescription>}
                    </CardHeader>
                    <CardContent>
                        {matrix.skills.length === 0 ? (
                            <EmptyState
                                icon={Sparkles}
                                title={t('Aucune compétence suivie')}
                                description={t('Ajoutez les compétences utiles à votre activité pour remplir la matrice.')}
                            />
                        ) : (
                            <SkillsMatrix matrix={matrix} canEdit={can.manage_hr} />
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
