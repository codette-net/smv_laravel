import { expect, test } from 'playwright/test';
import {
    assertBrowserRuntime,
    guardBrowserRuntime,
    publicLogin,
    staffLogin,
} from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

test('candidate and employer accounts cannot enter Filament', async ({ page }) => {
    for (const email of ['candidate@smv-acceptance.test', 'employer@smv-acceptance.test']) {
        await publicLogin(page, email);
        const response = await page.goto('/dashboard');
        expect(response?.status()).toBe(403);
        const report = await page.goto('/dashboard/rapportage/outbound-apply-clicks');
        expect(report?.status()).toBe(403);
        await page.context().clearCookies();
    }
});

test('editor access remains editorial and excludes protected administration', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await expect(page.getByText('Dashboard').first()).toBeVisible();

    for (const path of ['/dashboard/users', '/dashboard/rapportage/outbound-apply-clicks']) {
        const response = await page.goto(path);
        expect(response?.status()).toBe(403);
    }

    await page.goto('/dashboard/vacancies');
    await expect(page.getByText('Vacancies').first()).toBeVisible();
});

test('staff User form exposes controlled roles and read-only legacy classification', async ({ page }) => {
    await staffLogin(page, 'super_admin@smv-acceptance.test');
    await page.goto('/dashboard/users/create');
    await expect(page.getByRole('button', { name: 'Selecteer een optie' })).toBeVisible();
    await expect(page.getByText('Legacy registratieclassificatie')).toHaveCount(0);

    await page.goto('/dashboard/users');
    const row = page.getByRole('row').filter({
        has: page.getByText('admin@smv-acceptance.test', { exact: true }),
    });
    await expect(row).toBeVisible();
    await row.getByRole('button').last().click();
    await page.getByRole('link', { name: 'Bewerken' }).click();

    await expect(page.getByRole('button', { name: 'Beheerder Remove Beheerder' })).toBeVisible();
    await expect(page.getByText('Legacy registratieclassificatie')).toBeVisible();
    await expect(page.getByText('Alleen voor achterwaartse compatibiliteit')).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Legacy registratieclassificatie' })).toHaveCount(0);
});

test('ordinary admin cannot select a protected super-admin role', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/users/create');

    const roles = page.getByRole('button', { name: 'Selecteer een optie' });
    await roles.click();
    await expect(page.getByRole('option', { name: 'Beheerder', exact: true })).toBeVisible();
    await expect(page.getByRole('option', { name: 'Redacteur', exact: true })).toBeVisible();
    await expect(page.getByRole('option', { name: 'Superbeheerder', exact: true })).toHaveCount(0);
});

test('admin can inspect Vacancy, Company and package review surfaces', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');

    const routes = [
        ['/dashboard/vacancies', 'Imported vacature wacht op review'],
        ['/dashboard/companies', 'Noorderlicht Sales Studio'],
        ['/dashboard/packages', 'Standaard'],
    ];

    for (const [path, fixture] of routes) {
        await page.goto(path);
        await expect(page.getByText(fixture, { exact: false }).first()).toBeVisible();
    }

    await page.goto('/dashboard/vacancies');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill('Betaalde plaatsing wacht op beoordeling');
    await expect(page.getByRole('row').filter({
        hasText: 'Betaalde plaatsing wacht op beoordeling',
    })).toContainText('In afwachting');

});

test('admin can manage typed Company sectors without changing Company categories', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/companies/acceptance-company-complete/edit');

    const sectors = page.getByRole('button', { name: /Sectoren.*Financiële dienstverlening/ });
    await expect(sectors).toBeVisible();
    await sectors.click();
    await page.getByRole('option', { name: 'Retail', exact: true }).click();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: /Opslaan|Wijzigingen opslaan/ }).click();
    await expect(page.getByText(/opgeslagen/i).first()).toBeVisible();

    await page.reload();
    await expect(page.getByRole('button', { name: /Sectoren.*Financiële dienstverlening.*Retail/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /Categorieën.*SaaS/ })).toBeVisible();

    await page.getByRole('button', { name: /Retail verwijderen/i }).click();
    await page.getByRole('button', { name: /Opslaan|Wijzigingen opslaan/ }).click();
    await page.reload();
    await expect(page.getByRole('button', { name: /Sectoren.*Financiële dienstverlening/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /Sectoren.*Retail/ })).toHaveCount(0);
});

test('Vacancy taxonomy editor keeps Sector and Function area controls separate', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/vacancies/acceptance-vacancy-manual-internal/edit');

    await expect(page.getByRole('button', { name: /Sector.*SaaS|Sector.*IT/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /Functiegebied.*Sales/ })).toBeVisible();
});

test('admin can inspect commercial ranking and placement-credit controls', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');

    await page.goto('/dashboard/placement-credits');
    await expect(page.getByText('SMV-ACCEPTANCE-CREDIT-SUPERIOR', { exact: false }).first()).toBeVisible();

    await page.goto('/dashboard/commercieel/vacatureranking');
    await expect(page.getByText('Vacatureranking', { exact: false }).first()).toBeVisible();
    await expect(page.locator('input[type="number"]').first()).toBeVisible();
    const rankingCheckbox = page.getByRole('checkbox', { name: /bulkacties/ }).first();
    await rankingCheckbox.check();
    await expect(page.getByRole('button', { name: 'Acties openen' })).toBeVisible();
});

test('admin can inspect the configured import source', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/import-sources');
    await expect(page.getByText('Acceptance — trusted fixture feed', { exact: false }).first()).toBeVisible();
});

test('admin can inspect cancellable and paid Order actions', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');

    await page.goto('/dashboard/orders');
    const cancellable = page.getByRole('row').filter({ hasText: 'SMV-ACCEPTANCE-CANCELLABLE' });
    await cancellable.getByRole('link', { name: 'Bekijken / acties' }).click();
    await expect(page.getByRole('button', { name: 'Onbetaalde bestelling annuleren' })).toBeVisible();

    await page.goto('/dashboard/orders');
    const paid = page.getByRole('row').filter({ hasText: 'SMV-ACCEPTANCE-PAID' });
    await paid.getByRole('link', { name: 'Bekijken / acties' }).click();
    await expect(page.getByRole('button', { name: 'Volledig terugbetalen' })).toBeVisible();
    await expect(page.getByText('Transactionele e-mail')).toBeVisible();
    await expect(page.getByText(/Betalingsbevestiging · Verzonden/)).toBeVisible();
});

test('manual placement resource exposes the controlled sales workflow', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');

    await expect(page).toHaveURL(/\/dashboard\/manual-placements\/?$/);
    await expect(page.getByText('Handmatige bestellingen').first()).toBeVisible();
    await page.getByRole('link', { name: 'Nieuwe handmatige bestelling' }).click();
    await expect(page).toHaveURL(/\/dashboard\/manual-placements\/create\/?$/);
    await expect(page.getByText('Werkgever en pakket').first()).toBeVisible();
    await expect(page.getByText('Bevoegde werkgever').first()).toBeVisible();
    await expect(page.getByText('Interne commerciële notitie').first()).toBeVisible();
});

test('editor can see the manual placement create button', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');

    const createLink = page.getByRole('link', { name: 'Nieuwe handmatige bestelling' });
    await expect(createLink).toBeVisible();
    await expect(createLink).toHaveAttribute('href', /\/dashboard\/manual-placements\/create\/?$/);
});

test('staff dashboard presents operational attention', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await expect(page.getByText('Vacatures wachten op beoordeling')).toBeVisible();
    await expect(page.getByText('Bedrijven wachten op goedkeuring')).toBeVisible();
    await expect(page.getByText('Commerciële acties in behandeling')).toBeVisible();
    await expect(page.getByText('Plaatsingsrechten: controle vereist')).toBeVisible();
    await page.screenshot({ path: test.info().outputPath('filament-dashboard-attention.png'), fullPage: true });
});

test('staff resource controls remain visible at tablet width', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.setViewportSize({ width: 1024, height: 900 });
    await page.goto('/dashboard/vacancies');
    await expect(page.getByText('Imported vacature wacht op review').first()).toBeVisible();
    await page.screenshot({ path: test.info().outputPath('filament-vacancies-table.png'), fullPage: true });

    await page.goto('/dashboard/placement-credits');
    await expect(page.getByText('SMV-ACCEPTANCE-CREDIT-SUPERIOR')).toBeVisible();
    await page.screenshot({ path: test.info().outputPath('filament-placement-credits-table.png'), fullPage: true });

    await page.goto('/dashboard/commercieel/vacatureranking');
    await expect(page.locator('input[type="number"]').first()).toBeVisible();
    await page.screenshot({ path: test.info().outputPath('filament-vacancy-ranking.png'), fullPage: true });
});

test('staff Orders remain visible at tablet width', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.setViewportSize({ width: 1024, height: 900 });
    await page.goto('/dashboard/orders');
    await expect(page.getByText('SMV-ACCEPTANCE-CANCELLABLE')).toBeVisible();
    await page.screenshot({ path: test.info().outputPath('filament-orders-table.png'), fullPage: true });
});

test('staff reporting shows raw analytics and offers an authorized CSV', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/rapportage/outbound-apply-clicks');

    await expect(page.getByText('Detailweergaven (ruw)').first()).toBeVisible();
    await expect(page.getByText('Externe clicks (ruw)').first()).toBeVisible();
    await expect(page.getByRole('row').filter({
        hasText: 'Business developer externe sollicitatielink',
    })).toBeVisible();

    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Gefilterde CSV downloaden' }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^outbound-apply-clicks-.*\.csv$/);
});
