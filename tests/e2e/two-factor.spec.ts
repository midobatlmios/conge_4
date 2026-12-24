import { expect, Page, test } from '@playwright/test';
import { createHmac } from 'node:crypto';
import { ACCOUNTS, expectAccessible, signIn } from './helpers';

/** The authenticator app's code. `ahead`: the next one, accepted early, as a code never works twice. */
function appCode(secret: string, ahead = 0): string {
    const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret.replace(/\s/g, '')].map((letter) => letters.indexOf(letter).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)));
    const step = Buffer.alloc(8);
    step.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000) + ahead));
    const hash = createHmac('sha1', key).update(step).digest();

    return String((hash.readUInt32BE(hash[19] & 15) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

async function passwordStep(page: Page): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill(ACCOUNTS.manager.email);
    await page.getByLabel('Mot de passe').fill('password');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(/\/two-factor-challenge$/);
}

test('two-step sign-in: set up, sign in with a code, then with a recovery code, turn off', async ({ browser }) => {
    // Five sign-ins in a row: about 30 s, the default limit, on a slow machine.
    test.setTimeout(90_000);
    const page = await signIn(browser, 'manager');
    await page.goto('/settings/two-factor');
    await page.getByLabel('Mot de passe actuel').fill('password');
    await page.getByRole('button', { name: 'Commencer' }).click();

    await expect(page.getByAltText('Code QR à scanner avec l’application')).toBeVisible();
    const secret = (await page.locator('code').innerText()).trim();
    await expectAccessible(page, '/settings/two-factor');
    await page.screenshot({ path: 'test-results/two-factor-setup.png' });

    await page.getByLabel(/Entrez le code à 6 chiffres/).fill(appCode(secret));
    await page.getByRole('button', { name: 'Activer' }).click();
    await expect(page.getByText('Gardez ces codes de récupération')).toBeVisible();
    await expect(page.getByRole('status').getByRole('listitem')).toHaveCount(8);
    const recovery = await page.getByRole('status').getByRole('listitem').first().innerText();
    await page.screenshot({ path: 'test-results/two-factor-codes.png' });

    const phone = await (await browser.newContext()).newPage();
    await passwordStep(phone);
    await expectAccessible(phone, '/two-factor-challenge');
    await phone.getByLabel('Code', { exact: true }).fill('000000');
    await phone.getByRole('button', { name: 'Se connecter' }).click();
    await expect(phone.getByText('Ce code n’est pas valable.')).toBeVisible();
    await phone.screenshot({ path: 'test-results/two-factor-challenge.png' });
    await phone.getByLabel('Code', { exact: true }).fill(appCode(secret, 1));
    await phone.getByRole('button', { name: 'Se connecter' }).click();
    await expect(phone).toHaveURL(/\/dashboard$/);

    const lostPhone = await (await browser.newContext()).newPage();
    await passwordStep(lostPhone);
    await lostPhone.getByRole('button', { name: /Téléphone perdu/ }).click();
    await lostPhone.getByLabel('Code de récupération').fill(recovery);
    await lostPhone.getByRole('button', { name: 'Se connecter' }).click();
    await expect(lostPhone).toHaveURL(/\/dashboard$/);

    await lostPhone.goto('/settings/two-factor');
    await expect(lostPhone.getByText('Codes de récupération restants : 7.')).toBeVisible();
    await lostPhone.getByRole('button', { name: 'Désactiver' }).click();
    await lostPhone.getByLabel('Mot de passe actuel').fill('password');
    await lostPhone.getByRole('button', { name: 'Désactiver' }).click();
    await expect(lostPhone.getByText('Désactivée', { exact: true })).toBeVisible();
    await signIn(browser, 'manager');
});

test('the Administrateur requires it for HR accounts, and can take it back', async ({ browser }) => {
    const admin = await signIn(browser, 'admin');
    const hr = await signIn(browser, 'hr');
    await expectAccessible(admin, '/admin/securite');
    await admin.screenshot({ path: 'test-results/security-rules.png', fullPage: true });

    // Set up first, so that the rule doesn't stop the Administrateur's own account.
    await admin.goto('/settings/two-factor');
    await admin.getByLabel('Mot de passe actuel').fill('password');
    await admin.getByRole('button', { name: 'Commencer' }).click();
    await admin.getByLabel(/Entrez le code à 6 chiffres/).fill(appCode(await admin.locator('code').innerText()));
    await admin.getByRole('button', { name: 'Activer' }).click();
    await expect(admin.getByText('Gardez ces codes de récupération')).toBeVisible();

    await admin.goto('/admin/securite');
    await admin.getByLabel('Obligatoire pour les comptes Administrateur, RH et Paie').check();
    await admin.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(admin.getByText('Règles de connexion enregistrées.')).toBeVisible();

    await hr.goto('/admin/users');
    await expect(hr).toHaveURL(/\/settings\/two-factor$/);
    await expect(hr.getByText('Demandée par votre entreprise.')).toBeVisible();

    await admin.getByLabel('Au choix de chacun').check();
    await admin.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(admin.getByRole('button', { name: 'Enregistrer' })).toBeDisabled();
    await hr.goto('/admin/users');
    await expect(hr).toHaveURL(/\/admin\/users$/);

    await admin.goto('/settings/two-factor');
    await admin.getByRole('button', { name: 'Désactiver' }).click();
    await admin.getByLabel('Mot de passe actuel').fill('password');
    await admin.getByRole('button', { name: 'Désactiver' }).click();
    await expect(admin.getByText('Désactivée', { exact: true })).toBeVisible();
});
