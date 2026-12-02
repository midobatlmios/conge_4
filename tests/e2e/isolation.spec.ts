import { expect, test } from '@playwright/test';
import { ACCOUNTS, signIn } from './helpers';
import { COMPANY_B, signInAt, spaceUrl } from './multi-company';

/**
 * Two companies on one platform (8.38): each sees only its own people and
 * requests, can't open the other's records, and an account only signs in on
 * its own company's address.
 */
test('company B sees none of company A’s people or requests, and A none of B’s', async ({ browser }) => {
    const b = await signInAt(browser, COMPANY_B.slug, COMPANY_B.admin);

    await b.goto(spaceUrl(COMPANY_B.slug, '/admin/users'));
    await expect(b.getByText(COMPANY_B.employee).first()).toBeVisible();
    await expect(b.getByText(ACCOUNTS.employee.name)).toHaveCount(0);
    await expect(b.getByText(ACCOUNTS.manager.name)).toHaveCount(0);

    await b.goto(spaceUrl(COMPANY_B.slug, '/demandes'));
    await expect(b.getByRole('row').filter({ hasText: COMPANY_B.employee }).first()).toBeVisible();
    await expect(b.getByText(ACCOUNTS.employee.name)).toHaveCount(0);

    // And the other way round.
    const a = await signIn(browser, 'admin');
    await a.goto('/admin/users');
    await expect(a.getByText(ACCOUNTS.employee.name).first()).toBeVisible();
    await expect(a.getByText(COMPANY_B.employee)).toHaveCount(0);
    await a.goto('/demandes');
    await expect(a.getByText(COMPANY_B.employee)).toHaveCount(0);
});

test('company B gets “not found” on company A’s records', async ({ browser }) => {
    // Company A's accounts were created first: ids 1 to 4.
    const b = await signInAt(browser, COMPANY_B.slug, COMPANY_B.admin);

    for (const id of [1, 4]) {
        const response = await b.goto(spaceUrl(COMPANY_B.slug, `/admin/users/${id}`));
        expect(response?.status()).toBe(404);
    }
});

test('an account only signs in on its own company’s address', async ({ page }) => {
    await page.goto(spaceUrl(COMPANY_B.slug, '/login'));
    await page.getByLabel('Adresse e-mail').fill(ACCOUNTS.employee.email);
    await page.getByLabel('Mot de passe').fill('password');
    await page.getByRole('button', { name: 'Se connecter' }).click();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByText('Ces identifiants ne correspondent à aucun compte.')).toBeVisible();
});
