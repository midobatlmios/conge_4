import { expect, Page, test } from '@playwright/test';
import { expectAccessible, expectAccessibleNow } from './helpers';
import { acceptPrivacyNotice, COMPANY_B, signInAt, spaceUrl } from './multi-company';

const PAGE = spaceUrl(COMPANY_B.slug, '/admin/api');

/** Calls the API at the address shown on the page, as the connected program would: the browser's session is not sent. */
async function call(
    page: Page,
    path: string,
    key: string,
): Promise<{ status: number; body: { data?: { name: string }[]; error?: { code: string } } }> {
    const base = await page.getByRole('group', { name: 'Adresse de l’API' }).innerText();

    return page.evaluate(
        async ([url, bearer]) => {
            const response = await fetch(url, { headers: { Authorization: `Bearer ${bearer}` }, credentials: 'omit' });

            return { status: response.status, body: await response.json() };
        },
        [base + path, key],
    );
}

/**
 * « Connexions API » (T7), in company B: its first key has everyone of the
 * company accept the notice again, which the specs of company #1 don't expect.
 */
test('the Administrateur connects a program, which reads the API until its key is withdrawn', async ({ browser }) => {
    // About ten pages, five of them scanned for accessibility.
    test.setTimeout(120_000);
    const page = await signInAt(browser, COMPANY_B.slug, COMPANY_B.admin);
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);

    await expectAccessible(page, PAGE);
    await page.screenshot({ path: 'test-results/api-keys-empty.png', fullPage: true });
    await page.getByRole('button', { name: 'Connecter un logiciel' }).click();
    await page.getByLabel('Nom du logiciel').fill('Logiciel de paie');
    await page.getByLabel('À quoi sert-il ?').fill('Préparer la paie');
    await page.getByLabel('Prestataire qui le gère').fill('Cabinet Alami');

    // Why someone is away only completes leave requests or absences.
    const reasons = page.getByRole('checkbox', { name: 'Motif des absences' });
    await expect(reasons).toBeDisabled();
    await page.getByRole('checkbox', { name: 'Employés' }).check();
    await page.getByRole('checkbox', { name: 'Absences', exact: true }).check();
    await reasons.check();
    await page.getByRole('checkbox', { name: 'Absences', exact: true }).uncheck();
    await expect(reasons).not.toBeChecked();
    await expect(page.getByText(/devront l’accepter de nouveau/)).toBeVisible();
    await expectAccessibleNow(page, `${PAGE} (form)`);
    await page.screenshot({ path: 'test-results/api-keys-form.png', fullPage: true });

    // A wrong password: what was typed stays.
    await page.getByLabel('Votre mot de passe').fill('mauvais');
    await page.getByRole('button', { name: 'Créer la clé' }).click();
    await expect(page.getByText('Le mot de passe est incorrect.')).toBeVisible();
    await expect(page.getByLabel('Votre mot de passe')).toHaveValue('');
    await expect(page.getByLabel('Nom du logiciel')).toHaveValue('Logiciel de paie');
    await page.getByLabel('Votre mot de passe').fill('password');
    await page.getByRole('button', { name: 'Créer la clé' }).click();

    // The notice first, which now names the program; then the key, once.
    await expect(page).toHaveURL(/\/protection-des-donnees$/);
    await expect(page.getByText('Logiciel de paie (Préparer la paie ; prestataire : Cabinet Alami)')).toBeVisible();
    await acceptPrivacyNotice(page);
    await expect(page).toHaveURL(PAGE);
    const key = await page.getByRole('group', { name: 'Clé', exact: true }).innerText();
    expect(key).toMatch(/^rhk_[a-z0-9]{10}_[A-Za-z0-9]{40}$/);
    await expectAccessibleNow(page, `${PAGE} (new key)`);
    await page.screenshot({ path: 'test-results/api-keys-new.png', fullPage: true });
    await page.getByRole('button', { name: 'Copier : Clé' }).click();
    await expect(page.getByText('Copié.')).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(key);

    // What was ticked, and nothing else.
    const employees = await call(page, '/employees', key);
    expect(employees.status).toBe(200);
    expect(employees.body.data?.map((employee) => employee.name)).toContain(COMPANY_B.employee);
    expect((await call(page, '/leaves', key)).body.error?.code).toBe('missing_permission');

    await page.reload();
    await expect(page.getByText(key)).toHaveCount(0);
    const program = page.getByRole('listitem').filter({ hasText: 'Cabinet Alami' });
    await expect(program.getByText('2, dont 1 en erreur')).toBeVisible();

    await program.getByRole('button', { name: 'Modifier Logiciel de paie' }).click();
    await page.getByLabel('Nom du logiciel').fill('Paie Alami');
    await page.getByLabel('Votre mot de passe').fill('password');
    await expectAccessibleNow(page, `${PAGE} (change)`);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByRole('heading', { name: 'Paie Alami' })).toBeVisible();

    await page.getByRole('button', { name: 'Retirer Paie Alami' }).click();
    const dialog = page.getByRole('dialog', { name: 'Retirer la clé de « Paie Alami » ?' });
    await dialog.getByLabel('Votre mot de passe').fill('password');
    await expectAccessibleNow(page, `${PAGE} (withdraw)`);
    await page.screenshot({ path: 'test-results/api-keys-withdraw.png' });
    await dialog.getByRole('button', { name: 'Retirer la clé' }).click();
    await expect(page.getByText('Aucun logiciel connecté')).toBeVisible();
    expect((await call(page, '/employees', key)).body.error?.code).toBe('revoked_key');

    await page.getByText('Clés retirées (1)').click();
    await expect(page.getByRole('heading', { name: 'Paie Alami' })).toBeVisible();
    await expectAccessibleNow(page, `${PAGE} (withdrawn keys)`);
    await page.screenshot({ path: 'test-results/api-keys-withdrawn.png', fullPage: true });
});
