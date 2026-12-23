import { toastErrors } from '@/components/app-toaster';
import { formatDate } from '@/components/employees/personal-data';
import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { ChecklistTask } from './lifecycle';

/** Ticks or unticks a task (its owner, or HR); the page reloads with the new state. */
export function toggleTask(task: ChecklistTask) {
    router.put(`/checklist-tasks/${task.id}/toggle`, {}, { preserveScroll: true, onError: toastErrors });
}

/** A list of checklist tasks with their owner, due date and a box for those the viewer may tick. */
export default function ChecklistTasks({ tasks, showEmployee = false }: { tasks: ChecklistTask[]; showEmployee?: boolean }) {
    return (
        <ul className="divide-y text-sm">
            {tasks.map((task) => (
                <li key={task.id} className="flex items-start gap-3 py-2">
                    <input
                        type="checkbox"
                        className="mt-1 h-4 w-4"
                        checked={task.done_at !== null}
                        disabled={!task.can_tick || task.equipment_out.length > 0}
                        onChange={() => toggleTask(task)}
                        aria-label={task.title}
                    />
                    <div className="min-w-0 flex-1">
                        <p className={task.done_at ? 'text-muted-foreground line-through' : ''}>
                            {task.title}
                            {showEmployee && task.employee && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    — {t(task.kind_label)} : {task.employee}
                                </span>
                            )}
                        </p>
                        <p className="text-muted-foreground text-xs">
                            {t(task.owner_label)} · {t('pour le')} {formatDate(task.due_on)}
                            {task.done_at && ` · ${t('fait le :date par :name', { date: formatDate(task.done_at), name: task.done_by ?? '' })}`}
                        </p>
                        {task.equipment_out.length > 0 && (
                            <p className="text-xs text-orange-700 dark:text-orange-400">
                                {t('À rendre d’abord : :items', { items: task.equipment_out.join(', ') })}
                            </p>
                        )}
                    </div>
                    {task.late && (
                        <Badge variant="outline" className="shrink-0 border-red-600 text-red-700 dark:text-red-400">
                            {t('En retard')}
                        </Badge>
                    )}
                </li>
            ))}
        </ul>
    );
}
