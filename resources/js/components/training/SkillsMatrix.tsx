import { toastErrors } from '@/components/app-toaster';
import { Matrix, selectClass } from '@/components/training/training';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';

/** Darker = more skilled; the number is always written too. */
const shade: Record<number, string> = {
    1: 'bg-sky-50 dark:bg-sky-950/40',
    2: 'bg-sky-100 dark:bg-sky-950',
    3: 'bg-sky-200 dark:bg-sky-900',
    4: 'bg-sky-300 dark:bg-sky-800',
};

/** Employees × skills. Each cell is a level, saved as soon as it is chosen; one's own row is read-only. */
export default function SkillsMatrix({ matrix, canEdit }: { matrix: Matrix; canEdit: boolean }) {
    const { auth } = usePage<SharedData>().props;
    const levelLabel = (value: number) => t(matrix.levels.find((level) => level.value === value)?.label ?? '');
    const save = (skillId: number, userId: number, level: string) =>
        router.put(
            `/competences/${skillId}/employes/${userId}`,
            { level: level === '' ? null : Number(level) },
            { preserveScroll: true, preserveState: true, onError: toastErrors },
        );

    return (
        <div className="space-y-3">
            <p className="text-muted-foreground text-xs">{matrix.levels.map((level) => `${level.value} = ${t(level.label)}`).join(' · ')}</p>
            <div className="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Employé')}</TableHead>
                            {matrix.skills.map((skill) => (
                                <TableHead key={skill.id} className="text-center">
                                    {skill.name}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {matrix.people.map((person) => (
                            <TableRow key={person.id}>
                                <TableCell>
                                    <span className="font-medium">{person.name}</span>
                                    {person.department && <span className="text-muted-foreground block text-xs">{person.department}</span>}
                                </TableCell>
                                {matrix.skills.map((skill) => {
                                    const level = person.levels[skill.id];
                                    return (
                                        <TableCell key={skill.id} className={`text-center ${level ? shade[level] : ''}`}>
                                            {canEdit && person.id !== auth.user.id ? (
                                                <select
                                                    aria-label={t('Niveau de :name en :skill', { name: person.name, skill: skill.name })}
                                                    className={selectClass}
                                                    value={level ?? ''}
                                                    onChange={(event) => save(skill.id, person.id, event.target.value)}
                                                >
                                                    <option value="">—</option>
                                                    {matrix.levels.map((option) => (
                                                        <option key={option.value} value={option.value}>
                                                            {option.value} · {t(option.label)}
                                                        </option>
                                                    ))}
                                                </select>
                                            ) : level ? (
                                                `${level} · ${levelLabel(level)}`
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
