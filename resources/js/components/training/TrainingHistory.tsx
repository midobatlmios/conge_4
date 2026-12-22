import { formatDate } from '@/components/employees/personal-data';
import { OwnSkill, OwnTraining } from '@/components/training/training';
import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';

/** An employee's training sessions: on « Formations » and on the employee file. */
export function TrainingList({ trainings }: { trainings: OwnTraining[] }) {
    if (trainings.length === 0) return <p className="text-muted-foreground text-sm">{t('Aucune formation pour le moment.')}</p>;

    return (
        <ul className="divide-y text-sm">
            {trainings.map((training) => (
                <li key={training.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <p className="font-medium">{training.title}</p>
                        <p className="text-muted-foreground">
                            {formatDate(training.starts_on)}
                            {training.ends_on !== training.starts_on && ` → ${formatDate(training.ends_on)}`}
                            {training.location && ` · ${training.location}`}
                            {training.provider && ` · ${training.provider}`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="text-muted-foreground tabular-nums">
                            {t(':count h', { count: training.status === 'present' ? (training.hours ?? 0) : training.session_hours })}
                        </span>
                        <Badge variant={training.status === 'present' ? 'outline' : 'secondary'}>{t(training.status_label)}</Badge>
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function SkillList({ skills }: { skills: OwnSkill[] }) {
    if (skills.length === 0) return <p className="text-muted-foreground text-sm">{t('Aucune compétence évaluée pour le moment.')}</p>;

    return (
        <ul className="flex flex-wrap gap-2 text-sm">
            {skills.map((skill) => (
                <li key={skill.name} className="rounded-md border px-3 py-1.5" title={t('Évaluée le :date', { date: formatDate(skill.assessed_on) })}>
                    <span className="font-medium">{skill.name}</span>{' '}
                    <span className="text-muted-foreground">
                        · {skill.level}/4 {t(skill.level_label)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
