import { expect, test } from '@playwright/test';
import { futureWeek, requestLeave } from './helpers';
import { acceptPrivacyNotice, mailedLink, ROOT, signInAt, spaceUrl } from './multi-company';

/**
 * A company's first day (8.38): it signs up on the public site, confirms its
 * e-mail, imports its team, invites them, and an employee asks for leave,
 * which the Administrateur then sees.
 */
test('sign-up → new company → import → invitation → leave request', async ({ browser }) => {
    test.setTimeout(120_000);
    const slug = 'gamma-services';
    const period = futureWeek(4);

    // 1. Sign-up on the bare domain, then the new space asks to confirm the address.
    const admin = await (await browser.newContext()).newPage();
    await admin.goto(`${ROOT}/creer-mon-espace`);
    await admin.getByLabel('Nom de l’entreprise').fill('Gamma Services');
    await admin.getByLabel('Adresse de votre espace').fill(slug);
    await expect(admin.getByText(`Disponible : ${slug}.localhost`)).toBeVisible();
    await admin.getByLabel('Nom et prénom').fill('Ghizlane Gamma');
    await admin.getByLabel('Adresse e-mail professionnelle').fill('direction@gamma.e2e.test');
    await admin.getByLabel('Mot de passe', { exact: true }).fill('Gamma-Services-2026');
    await admin.getByLabel('Confirmer le mot de passe').fill('Gamma-Services-2026');
    await admin.locator('#terms').click();
    await admin.locator('#privacy').click();
    await admin.getByRole('button', { name: 'Créer mon espace' }).click();
    await expect(admin).toHaveURL(new RegExp(`^${spaceUrl(slug, '/verify-email')}`));

    // 2. The confirmation link from the e-mail opens the dashboard.
    await admin.goto(await mailedLink(/\/verify-email\//));
    await acceptPrivacyNotice(admin);
    await expect(admin).toHaveURL(new RegExp(`^${spaceUrl(slug, '/dashboard')}`));

    // 3. Import two employees from a CSV file, then invite them.
    await admin.goto(spaceUrl(slug, '/admin/import'));
    const csv = [
        'Nom complet,E-mail professionnel,Date d’embauche,Département,Poste',
        'Hamid Gamma,hamid@gamma.e2e.test,02/01/2023,Ventes,Commercial',
        'Inès Gamma,ines@gamma.e2e.test,01/03/2024,Ventes,Assistante',
    ]
        .join('\n')
        .replace('’', "'");
    await admin.getByLabel('Fichier Excel').setInputFiles({ name: 'equipe.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf8') });
    await admin.getByRole('button', { name: 'Vérifier' }).click();
    await admin.getByRole('button', { name: 'Importer 2 employé(s)' }).click();
    await admin.getByRole('button', { name: 'Envoyer les invitations' }).click();

    // 4. Hamid chooses his password from the invitation and asks for leave.
    const employee = await (await browser.newContext()).newPage();
    await employee.goto(await mailedLink(/reset-password\/.*hamid%40gamma\.e2e\.test.*invitation=1|reset-password\/.*invitation=1.*hamid%40gamma/));
    await employee.getByLabel('Nouveau mot de passe').fill('Hamid-Gamma-2026');
    await employee.getByLabel('Confirmer le mot de passe').fill('Hamid-Gamma-2026');
    await employee.getByRole('button', { name: 'Réinitialiser le mot de passe' }).click();
    await expect(employee).toHaveURL(/\/login/);
    await employee.close();

    const hamid = await signInAt(browser, slug, 'hamid@gamma.e2e.test', 'Hamid-Gamma-2026');
    await requestLeave(hamid, period, 'Premier congé chez Gamma (E2E)');

    // 5. The Administrateur (HR too) finds it among the requests.
    await admin.goto(spaceUrl(slug, '/dashboard'));
    await admin.goto(spaceUrl(slug, '/demandes'));
    await expect(admin.getByRole('row').filter({ hasText: 'Premier congé chez Gamma (E2E)' })).toContainText('Hamid Gamma');
});
