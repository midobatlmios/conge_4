import { expect, test } from '@playwright/test';
import { expectAccessible } from './helpers';
import { COMPANY_B, ROOT, spaceUrl } from './multi-company';

/** The API's documentation (T7): open to everyone, on the public site and in each space, with that address in its examples. */
for (const [where, url] of [
    ['public site', ROOT],
    ['space', spaceUrl(COMPANY_B.slug, '').replace(/\/$/, '')],
] as const) {
    test(`the API documentation opens without an account (${where})`, async ({ page }) => {
        await expectAccessible(page, `${url}/documentation-api`);
        await expect(page.getByRole('group', { name: 'Adresse de base', exact: true })).toHaveText(`${url}/api/v1`);
        await expect(page.getByRole('group', { name: 'Les employés' })).toContainText(`${url}/api/v1/employees`);

        // The file for Postman, with the same address.
        const file = await page.evaluate(
            async (href) => (await fetch(href)).json(),
            await page.getByRole('link', { name: 'fichier OpenAPI' }).getAttribute('href').then(String),
        );
        expect(file.servers[0].url).toBe(`${url}/api/v1`);
    });
}

test('its contents lead to each part, and an example can be copied', async ({ page, context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto(`${ROOT}/documentation-api`);
    await page.getByRole('navigation', { name: 'Sommaire' }).getByRole('link', { name: 'Les erreurs' }).click();
    await expect(page).toHaveURL(/#erreurs$/);
    await expect(page.getByRole('heading', { name: 'Les erreurs' })).toBeInViewport();

    // Sent to someone: the page opens at that part.
    await page.goto('about:blank');
    await page.goto(`${ROOT}/documentation-api#exemple`);
    await expect(page.getByRole('heading', { name: 'Un exemple complet' })).toBeInViewport();

    await page.getByRole('button', { name: /^Copier : En-tête$/ }).click();
    await expect(page.getByRole('button', { name: /^Copié : En-tête$/ })).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe('Authorization: Bearer VOTRE_CLE');
    await page.screenshot({ path: 'test-results/api-docs.png' });
});

test.describe('on a phone, in dark mode', () => {
    test.use({ colorScheme: 'dark', viewport: { width: 375, height: 812 } });

    test('the documentation stays readable', async ({ page }) => {
        await expectAccessible(page, `${ROOT}/documentation-api`);
        // Long lines scroll inside their block: the page itself never does sideways.
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await page.screenshot({ path: 'test-results/api-docs-phone-dark.png' });
    });
});
