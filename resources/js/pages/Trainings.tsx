import SkillsMatrix from '@/components/training/SkillsMatrix';
import { Matrix, OwnSkill, OwnTraining } from '@/components/training/training';
import { SkillList, TrainingList } from '@/components/training/TrainingHistory';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

/** « Formations »: one's own sessions and skills; a manager also rates their team's skills. */
export default function Trainings({ trainings, skills, team }: { trainings: OwnTraining[]; skills: OwnSkill[]; team: Matrix | null }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Formations'), href: '/formations' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Formations')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <h1 className="text-2xl font-bold">{t('Formations')}</h1>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Mes formations')}</CardTitle>
                        <CardDescription>{t('Vos sessions à venir et passées.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <TrainingList trainings={trainings} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Mes compétences')}</CardTitle>
                        <CardDescription>{t('Niveaux fixés par votre responsable ou le service RH, de 1 (débutant) à 4 (expert).')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <SkillList skills={skills} />
                    </CardContent>
                </Card>

                {team && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Compétences de mon équipe')}</CardTitle>
                            <CardDescription>{t('Choisissez un niveau : il est enregistré aussitôt et visible par l’employé.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {team.skills.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('Le service RH n’a pas encore défini de compétences à suivre.')}</p>
                            ) : (
                                <SkillsMatrix matrix={team} canEdit />
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
