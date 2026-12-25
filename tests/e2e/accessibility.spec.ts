import { test } from '@playwright/test';
import { ACCOUNTS, expectAccessible, signIn } from './helpers';

// Accessibility of every page, as each kind of user sees it (expectAccessible in helpers.ts).
// Each test scans several pages in a row (20 for HR, about 3 s each): more
// than the default 30 s, without anything being wrong.
test.describe.configure({ timeout: 120_000 });

test('the sign-in page is accessible', async ({ page }) => {
    await expectAccessible(page, '/login');
    await expectAccessible(page, '/forgot-password');
});

const pages: Record<keyof typeof ACCOUNTS, string[]> = {
    employee: [
        '/dashboard',
        '/calendrier',
        '/planning',
        '/organigramme',
        '/protection-des-donnees',
        '/settings/profile',
        '/settings/personal-data',
        '/settings/documents',
        '/settings/attestations',
        '/settings/calendar',
        '/settings/two-factor',
        '/formations',
        '/notes-de-frais',
    ],
    manager: ['/equipe'],
    hr: [
        '/demandes',
        '/admin/overview',
        '/admin/users',
        '/admin/indicators',
        '/admin/attestations',
        '/admin/documents',
        '/admin/payroll',
        '/admin/departments',
        '/admin/holidays',
        '/admin/company',
        '/admin/import',
        '/admin/formations',
        '/admin/competences',
        '/admin/notes-de-frais',
        '/admin/declaration-ir',
        '/admin/horaires',
        '/admin/materiel',
        '/admin/retraite-mutuelle',
        '/admin/prets',
        '/admin/sante-travail',
        '/admin/disciplinaire',
    ],
    admin: ['/admin/privacy', '/admin/privacy/registre', '/admin/privacy/log', '/admin/securite', '/admin/api'],
};

for (const [account, urls] of Object.entries(pages) as [keyof typeof ACCOUNTS, string[]][]) {
    test(`pages seen by the ${account} account are accessible`, async ({ browser }) => {
        const page = await signIn(browser, account);
        for (const url of urls) {
            await expectAccessible(page, url);
        }
    });
}

test('the employee page (file, contracts, documents) is accessible', async ({ browser }) => {
    const page = await signIn(browser, 'hr');
    await page.goto('/admin/users');
    await page.getByRole('link', { name: ACCOUNTS.employee.name }).click();
    await expectAccessible(page, page.url());
});

// The same pages in dark mode (the app follows the system setting by default).
test.describe('dark mode', () => {
    test.use({ colorScheme: 'dark' });

    for (const account of ['employee', 'hr'] as const) {
        test(`pages seen by the ${account} account are accessible in dark mode`, async ({ browser }) => {
            const page = await signIn(browser, account);
            for (const url of pages[account]) {
                await expectAccessible(page, url);
            }
        });
    }
});
