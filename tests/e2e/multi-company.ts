import { Browser, expect, Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

/**
 * Multi-company helpers (8.38). Each company has its own subdomain of
 * localhost:8001; the bare domain has the public site and sign-up; the
 * platform administration is on admin.localhost:8001.
 */
export const PORT = 8001;
export const ROOT = `http://localhost:${PORT}`;
export const PLATFORM = `http://admin.localhost:${PORT}`;
export const spaceUrl = (slug: string, path = '/') => `http://${slug}.localhost:${PORT}${path}`;

/** Company B and the platform administrator, from E2eSeeder. */
export const COMPANY_B = {
    slug: 'entreprise-b',
    name: 'Entreprise Bêta',
    admin: 'admin@b.e2e.test',
    employee: 'Bérénice Bêta',
};
export const PLATFORM_ADMIN = { email: 'plateforme@e2e.test', password: 'plateforme-e2e' };

/** E-mails are written to this file during the run (.env.e2e). */
const MAIL_LOG = 'storage/logs/e2e-mail.log';

/**
 * The last link sent by e-mail that matches `pattern` (e.g. a verification
 * or invitation link). The log holds the raw messages: undo their
 * quoted-printable encoding and HTML escaping first.
 */
export async function mailedLink(pattern: RegExp): Promise<string> {
    let link: string | undefined;
    await expect
        .poll(
            () => {
                const raw = readFileSync(MAIL_LOG, 'utf8')
                    .replace(/=\r?\n/g, '')
                    .replace(/=3D/gi, '=');
                const links = (raw.match(/https?:\/\/[^\s"'<>)\]]+/g) ?? [])
                    .map((url) => url.replace(/&amp;/g, '&'))
                    .filter((url) => pattern.test(url));
                link = links.at(-1);

                return link;
            },
            { message: `no e-mailed link matching ${pattern}`, timeout: 10_000 },
        )
        .toBeTruthy();

    return link!;
}

/** Signs in on a company's subdomain in a fresh browser session. */
export async function signInAt(browser: Browser, slug: string, email: string, password = 'password'): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto(spaceUrl(slug, '/login'));
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill(password);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await acceptPrivacyNotice(page);
    await expect(page).toHaveURL(/\/dashboard$/);

    return page;
}

/** First visit: the data protection notice to read and accept, if shown. */
export async function acceptPrivacyNotice(page: Page): Promise<void> {
    const accept = page.getByRole('button', { name: "J'ai pris connaissance de cette notice" });
    await page.waitForLoadState('networkidle');
    if (await accept.isVisible()) {
        await accept.click();
        await page.waitForLoadState('networkidle');
    }
}

/** Signs in to the platform administration in a fresh browser session. */
export async function signInToPlatform(browser: Browser): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto(`${PLATFORM}/login`);
    await page.getByLabel('Adresse e-mail').fill(PLATFORM_ADMIN.email);
    await page.getByLabel('Mot de passe').fill(PLATFORM_ADMIN.password);
    await page.getByRole('button', { name: /Se connecter/ }).click();
    await expect(page.getByRole('heading', { name: 'Tableau de bord' })).toBeVisible();

    return page;
}
