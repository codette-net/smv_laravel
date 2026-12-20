import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, guardBrowserRuntime, staffLogin } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

async function editVacancy(page, title) {
    await page.goto('/dashboard/vacancies');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill(title);
    const row = page.getByRole('row').filter({ hasText: title });
    await expect(row).toBeVisible();
    await row.getByRole('button').last().click();
    await page.getByRole('link', { name: 'Bewerken' }).click();
}

test('editor cannot publish a commercial manual draft without allocated credit', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');

    await editVacancy(page, 'Browser SMV-123 plaatsing zonder vrijgegeven recht');
    await expect(page.getByText(
        'Deze vacature kan worden gepubliceerd zodra een vrijgegeven credit van dit bedrijf is gekoppeld.',
    )).toBeVisible();
    await page.getByLabel('Status').click();
    await expect(page.getByRole('option', { name: 'Gepubliceerd', exact: true })).toHaveCount(0);
});

test('editor may publish after a released credit is allocated, without recording payment', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await editVacancy(page, 'Betaalde plaatsing wacht op beoordeling');
    await expect(page.getByText(
        'Deze vacature kan worden gepubliceerd zodra een vrijgegeven credit van dit bedrijf is gekoppeld.',
    )).toHaveCount(0);
    await page.getByRole('combobox', { name: /^Status/ }).selectOption('published');
    await page.getByRole('button', { name: /Opslaan|Wijzigingen opslaan/ }).click();
    await expect(page.getByText(/opgeslagen|bijgewerkt/i).first()).toBeVisible();
});

test('manual placement link preselects its Company and explains that credit assignment is separate', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');
    const row = page.getByRole('row').filter({ hasText: 'SMV-BROWSER-MANUAL-CONT' });
    await expect(row).toBeVisible();
    await row.getByRole('link', { name: 'Bekijken' }).click();
    await expect(page.getByText('Credits volgens bestelling')).toBeVisible();
    await expect(page.getByText('Credits beschikbaar')).toBeVisible();
    await page.getByRole('link', { name: 'Nieuwe vacature maken' }).click();

    await expect(page).toHaveURL(/\/dashboard\/vacancies\/create\?company_id=\d+&manual_placement_id=\d+/);
    await expect(page.getByText('Deze conceptvacature wordt voorbereid voor bestelling SMV-BROWSER-MANUAL-CONTEXT'))
        .toBeVisible();
    await expect(page.getByText('Je kunt deze vacature alvast als concept opslaan.'))
        .toBeVisible();
});

test('editor finds a durable available-credit handoff and a company-scoped Vacancy path', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');

    const navigationLink = page.getByRole('link', { name: /Handmatige bestellingen/ });
    await expect(navigationLink).toContainText('1');

    const row = page.getByRole('row').filter({ hasText: 'SMV-BROWSER-MANUAL-RELE' });
    await expect(row).toBeVisible();
    await row.getByRole('link', { name: 'Bekijken' }).click();
    await expect(page.getByText('Credits beschikbaar')).toBeVisible();
    await expect(page.getByText('Credits vrijgegeven', { exact: true })).toBeVisible();
    await expect(page.getByText('SMV-BROWSER-MANUAL-INVOICE')).toHaveCount(0);

    await page.getByRole('link', { name: 'Conceptvacatures bekijken' }).click();
    await expect(page).toHaveURL(/\/dashboard\/vacancies\?.*company_id=\d+.*vacancy_status=draft/);
});

test('admin queue surfaces invoice/release work and explains unavailable actions', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');

    await expect(page.getByLabel('Overzicht')).toHaveValue('needs_admin_action');
    const row = page.getByRole('row').filter({ hasText: 'SMV-BROWSER-MANUAL-CONT' });
    await expect(row).toBeVisible();
    await expect(row).toContainText('Factuur registreren');
    await row.getByRole('link', { name: 'Bekijken' }).click();

    await expect(page.getByRole('button', { name: 'Factuur registreren' })).toBeVisible();
    const releaseAction = page.getByRole('button', { name: 'Credits vrijgeven', exact: true });
    await expect(releaseAction).toBeDisabled();
    await expect(releaseAction).toHaveAttribute('x-tooltip', /Registreer eerst de externe factuur/);
    await expect(page.getByRole('link', { name: 'Nieuwe vacature maken' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Conceptvacatures bekijken' })).toBeVisible();
});

test('placement credit detail identifies acceptance fixture provenance and links its source', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/placement-credits');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill('SMV-ACCEPTANCE-CREDIT-STANDARD');

    const row = page.getByRole('row').filter({ hasText: 'SMV-ACCEPTANCE-CREDIT-ST' });
    await expect(row).toBeVisible();
    await row.getByRole('link', { name: 'Bekijken' }).click();

    await expect(page.getByText('Acceptatie-fixture (testbetaling)')).toBeVisible();
    await expect(page.getByText('SMV-ACCEPTANCE-CREDIT-STANDARD')).toBeVisible();
    await expect(page.getByRole('link', { name: 'SMV-ACCEPTANCE-CREDIT-STANDARD', exact: true })).toHaveAttribute('href', /\/dashboard\/orders\//);
    await expect(page.getByText('Geactiveerd')).toBeVisible();
});

test('editor retains import review messaging and employer moderation path', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');

    await editVacancy(page, 'Imported vacature wacht op review');
    await expect(page.getByText(
        'Deze vacature kan alleen worden gepubliceerd volgens het goedgekeurde publicatiebeleid van de importbron.',
    )).toBeVisible();

    await editVacancy(page, 'Marketingcoördinator per e-mail');
    await expect(page.getByText(
        'Deze vacature kan worden gepubliceerd zodra een vrijgegeven credit van dit bedrijf is gekoppeld.',
    )).toHaveCount(0);
});

test('commercial detail keeps money in euros and financial actions visibly stacked', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');
    const row = page.getByRole('row').filter({ hasText: 'SMV-BROWSER-MANUAL-CONT' });
    await row.getByRole('link', { name: 'Bekijken' }).click();
    await expect(page.getByText('€ 189,00', { exact: false }).first()).toBeVisible();
    await expect(page.getByText('€ 228,69', { exact: true })).toBeVisible();
    const invoice = page.getByRole('button', { name: 'Factuur registreren', exact: true });
    const release = page.getByRole('button', { name: 'Credits vrijgeven', exact: true });
    const payment = page.getByRole('button', { name: 'Betaling registreren', exact: true });
    const cancel = page.getByRole('button', { name: 'Bestelling annuleren', exact: true });
    await expect(invoice).toBeVisible();
    await expect(release).toBeDisabled();
    await expect(payment).toBeDisabled();
    await page.getByText('Annuleren', { exact: true }).click();
    await expect(cancel).toBeVisible();
    const boxes = await Promise.all([invoice, release, payment, cancel].map(action => action.boundingBox()));
    expect(boxes.every(Boolean)).toBeTruthy();
    expect(boxes[0].y).toBeLessThan(boxes[1].y);
    expect(boxes[1].y).toBeLessThan(boxes[2].y);
    expect(boxes[2].y).toBeLessThan(boxes[3].y);
});
