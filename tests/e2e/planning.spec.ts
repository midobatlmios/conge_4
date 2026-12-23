import { expect, test } from '@playwright/test';
import { ACCOUNTS, expectAccessible, signIn } from './helpers';

// Several people, dialogs and two full accessibility scans.
test.describe.configure({ timeout: 90_000 });

/**
 * Shift planning (7.10): HR starts a two-shift rotation from a template, puts
 * the employee in a team and changes one of their days; the employee finds it
 * in their own planning and is told.
 */
test('shift planning: template → team → changed day → employee', async ({ browser }) => {
    const hr = await signIn(browser, 'hr');

    // 1. A ready-made rotation: shifts, a cycle and two empty teams.
    await hr.getByRole('link', { name: 'Horaires et équipes' }).click();
    await hr.getByRole('button', { name: 'Utiliser 2×8' }).click();
    await expect(hr.getByText('Rotation créée')).toBeVisible();
    const team = hr.getByRole('region', { name: 'Équipe A' });
    await expect(team).toContainText('Personne dans cette équipe.');
    await expect(hr.getByRole('region', { name: 'Équipe B' })).toContainText('2×8');

    // 2. The employee joins the first team, today.
    await team.getByRole('button', { name: 'Ajouter des employés' }).click();
    await team.getByRole('checkbox', { name: new RegExp(ACCOUNTS.employee.name) }).check();
    await team.getByRole('button', { name: 'Ajouter (1)' }).click();
    await expect(team.getByRole('link', { name: ACCOUNTS.employee.name })).toBeVisible();
    await expectAccessible(hr, '/admin/horaires');

    // 3. Next week the team is on the afternoon: one of those days becomes a day off.
    await hr.goto('/planning');
    await hr.getByRole('button', { name: 'Semaine suivante' }).click();
    const afternoon = hr.getByRole('button', { name: new RegExp(`Changer ${ACCOUNTS.employee.name}, .* : Après-midi 14:00–22:00`) });
    await expect(afternoon.first()).toBeVisible();
    const before = await afternoon.count();
    await afternoon.first().click();
    const dialog = hr.getByRole('dialog', { name: new RegExp(ACCOUNTS.employee.name) });
    await expect(dialog).toContainText('Prévu : Après-midi 14:00–22:00.');
    await dialog.getByRole('radio', { name: 'Repos' }).check();
    await dialog.getByLabel('Motif (facultatif)').fill('Échange (E2E)');
    await dialog.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(dialog).toBeHidden();
    await expect(afternoon).toHaveCount(before - 1);
    await expectAccessible(hr, hr.url());

    // 4. The employee has « Planning » in the menu, sees the day off with its reason, and was told.
    const employee = await signIn(browser, 'employee');
    await employee.getByRole('button', { name: 'Notifications' }).click();
    await expect(employee.getByRole('menuitem').filter({ hasText: /Votre journée du .* change : repos\./ })).toBeVisible();
    await employee.keyboard.press('Escape');
    await employee.getByRole('link', { name: 'Planning', exact: true }).click();
    await expect(employee.getByRole('heading', { name: 'Planning', exact: true })).toBeVisible();
    await expect(employee.getByRole('listitem').filter({ hasText: 'Échange (E2E)' })).toContainText('Repos');
    // Their colleagues' days are not theirs to change.
    await expect(employee.getByRole('button', { name: /^Changer / })).toHaveCount(0);
    await expectAccessible(employee, '/planning');
});
