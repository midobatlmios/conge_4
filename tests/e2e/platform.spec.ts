import { expect, test } from '@playwright/test';
import { COMPANY_B, PLATFORM, signInAt, signInToPlatform, spaceUrl } from './multi-company';

/**
 * The platform administration (8.38): its own sign-in on admin.localhost,
 * closed to company accounts; the dashboard and companies list; suspending a
 * company closes its space until it is reactivated.
 */
test('company accounts cannot reach the platform administration', async ({ browser }) => {
    const b = await signInAt(browser, COMPANY_B.slug, COMPANY_B.admin);

    await b.goto(`${PLATFORM}/entreprises`);
    await expect(b).toHaveURL(`${PLATFORM}/login`);
});

test('the platform lists the companies and opens one, with counts only', async ({ browser }) => {
    const platform = await signInToPlatform(browser);
    await expect(platform.getByText('Entreprises').first()).toBeVisible();

    await platform.goto(`${PLATFORM}/entreprises?search=B%C3%AAta`);
    const row = platform.getByRole('row').filter({ hasText: COMPANY_B.name });
    await expect(row).toBeVisible();
    await expect(row).toContainText(COMPANY_B.slug);

    await row.getByRole('link', { name: COMPANY_B.name }).click();
    await expect(platform.getByRole('heading', { name: COMPANY_B.name })).toBeVisible();
    await expect(platform.getByText('Employés actifs').first()).toBeVisible();
    // Counts, never the company's people.
    await expect(platform.getByText(COMPANY_B.employee)).toHaveCount(0);
});

test('a suspended company sees “compte suspendu” until it is reactivated', async ({ browser }) => {
    const platform = await signInToPlatform(browser);
    await platform.goto(`${PLATFORM}/entreprises`);
    await platform.getByRole('link', { name: COMPANY_B.name }).click();

    await platform.getByRole('button', { name: 'Suspendre' }).click();
    await platform.getByRole('dialog').getByRole('button', { name: 'Suspendre' }).click();
    await expect(platform.getByText(`${COMPANY_B.name} est suspendue`)).toBeVisible();

    const visitor = await (await browser.newContext()).newPage();
    const response = await visitor.goto(spaceUrl(COMPANY_B.slug, '/login'));
    expect(response?.status()).toBe(403);
    await expect(visitor.getByText(/suspendu/i).first()).toBeVisible();

    await platform.getByRole('button', { name: 'Réactiver' }).click();
    await platform.getByRole('dialog').getByRole('button', { name: 'Réactiver' }).click();
    await expect(platform.getByText(`${COMPANY_B.name} est réactivée.`)).toBeVisible();

    const back = await visitor.goto(spaceUrl(COMPANY_B.slug, '/login'));
    expect(back?.status()).toBe(200);
});
