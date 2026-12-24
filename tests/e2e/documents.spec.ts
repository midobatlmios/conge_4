import { expect, test } from '@playwright/test';
import { ACCOUNTS, signIn } from './helpers';

// The document folder: details, tags, a newer file, the search page. The files
// go to the local uploads folder: the test ends by deleting its document, which
// must take every version's file with it.
// Two sessions and a dozen page loads: more than the default 30 s on a busy machine.
test.describe.configure({ timeout: 120_000 });

const pdf = (name: string) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });

test('HR adds, edits and replaces a document, finds it by search, and the employee sees the current file only', async ({ browser }) => {
    const hr = await signIn(browser, 'hr');
    await hr.goto('/admin/users');
    await hr.getByRole('link', { name: ACCOUNTS.employee.name }).click();
    await expect(hr).toHaveURL(/\/admin\/users\/\d+$/);
    const employeePage = hr.url();

    // An expired card, with two tags (Enter, then a comma).
    const form = hr.locator('form').filter({ hasText: 'Ajouter un document' });
    await form.getByLabel('Type de document').selectOption({ label: 'Copie CIN' });
    await form.getByLabel('Date du document').fill('2014-05-02');
    await form.getByLabel("Date d'expiration").fill('2024-05-02');
    await form.getByLabel('Étiquettes').fill('Visa');
    await form.getByLabel('Étiquettes').press('Enter');
    await form.getByLabel('Étiquettes').pressSequentially('Original reçu,');
    await form.getByLabel('Fichier').setInputFiles(pdf('cin-2014.pdf'));
    await form.getByRole('button', { name: 'Ajouter au dossier' }).click();
    await expect(hr.getByText('Document ajouté au dossier.')).toBeVisible();
    await expect(hr.getByText(/^Expiré/)).toBeVisible();

    // Its details, without sending the file again.
    await hr.getByRole('button', { name: 'Modifier « Copie CIN »' }).click();
    const edit = hr.getByRole('dialog', { name: 'Modifier les informations' });
    await expect(edit.getByRole('button', { name: 'Retirer l’étiquette Original reçu' })).toBeVisible();
    await edit.getByLabel('Intitulé').fill('Carte nationale d’Elias');
    await edit.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(edit).toBeHidden();

    // The renewed card: no longer expired, the old file is kept.
    await hr.getByRole('button', { name: 'Remplacer « Carte nationale d’Elias »' }).click();
    const replace = hr.getByRole('dialog', { name: 'Remplacer « Carte nationale d’Elias »' });
    await replace.getByLabel('Fichier').setInputFiles(pdf('cin-2024.pdf'));
    await replace.getByLabel("Date d'expiration").fill(`${new Date().getFullYear() + 8}-05-02`);
    await replace.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(replace).toBeHidden();
    await expect(hr.getByText(/^Expiré/)).toHaveCount(0);
    await hr.getByText('Anciennes versions (1)').click();
    await expect(hr.getByRole('link', { name: 'Version 1 · cin-2014.pdf' })).toBeVisible();

    // Found without accents, by words of the title and of the employee's name, and by tag.
    await hr.goto('/admin/documents');
    const found = hr.getByRole('link', { name: 'Carte nationale d’Elias' });
    await hr.getByLabel('Chercher un document').fill('nationale employe');
    await hr.getByRole('button', { name: 'Chercher' }).click();
    await expect(hr).toHaveURL(/q=nationale/);
    await expect(found).toBeVisible();
    await hr.getByLabel('Étiquette').selectOption('Original reçu');
    await expect(hr).toHaveURL(/tag=Original/);
    await expect(found).toBeVisible();
    await hr.getByLabel('Expiration').selectOption('expired');
    await expect(hr.getByText('Aucun document trouvé')).toBeVisible();

    const employee = await signIn(browser, 'employee');
    await employee.goto('/settings/documents');
    await expect(employee.getByRole('link', { name: 'Carte nationale d’Elias' })).toBeVisible();
    await expect(employee.getByText('Anciennes versions')).toHaveCount(0);

    await hr.goto(employeePage);
    await hr.getByRole('button', { name: 'Supprimer « Carte nationale d’Elias »' }).click();
    await hr.getByRole('alertdialog').or(hr.getByRole('dialog')).getByRole('button', { name: 'Supprimer' }).click();
    await expect(hr.getByText('Document supprimé du dossier.')).toBeVisible();
    await expect(hr.getByText('Carte nationale d’Elias')).toHaveCount(0);
});
