import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, guardBrowserRuntime, staffLogin } from './support/browser.mjs';

test.skip(process.env.SMV_BROWSER_MODE === 'staging', 'SMV-124 uses only the disposable local database.');
test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

async function openPreview(page) {
    await page.goto('/dashboard/import-mappings');
    const row = page.getByRole('row').filter({ hasText: 'SMV-124 browser mapping' });
    await row.click();
    await page.getByRole('link', { name: /Preview/ }).click();
    await expect(page.getByText('Samenvatting importpreview')).toBeVisible();
}

async function noDocumentOverflow(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
}

test('admin reviews mixed selection and publishes only the eligible imported vacancy', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/vacancies');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill('SMV-124 bulk');
    for (const kind of ['eligible', 'archived', 'manual']) {
        await page.getByRole('row').filter({ hasText: `SMV-124 bulk ${kind}` }).getByRole('checkbox').check();
    }
    await page.getByRole('button', { name: 'Acties openen' }).click();
    await page.getByText('Geselecteerde vacatures publiceren', { exact: true }).click();
    const dialog = page.getByRole('dialog').filter({ hasText: 'Geselecteerde vacatures publiceren' });
    await expect(dialog).toContainText('1 geschikt');
    await expect(dialog).toContainText('2 geblokkeerd');
    await expect(dialog).toContainText('plaatsingsrecht');
    await dialog.getByRole('button', { name: 'Geschikte vacatures publiceren' }).click();
    await expect(page.getByText('1 gepubliceerd · 2 overgeslagen · 0 mislukt')).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'SMV-124 bulk eligible' })).toContainText('Gepubliceerd');
    await expect(page.getByRole('row').filter({ hasText: 'SMV-124 bulk archived' })).toContainText('Gearchiveerd');
    await expect(page.getByRole('row').filter({ hasText: 'SMV-124 bulk manual' })).toContainText('Concept');
});

test('preview cards columns badges filters and escaped details work at desktop and mobile widths', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.setViewportSize({ width: 1440, height: 1000 });
    await openPreview(page);
    await expect(page.getByText('bekeken', { exact: true })).toBeVisible();
    const title = page.locator('tbody .line-clamp-2').filter({ hasText: 'SMV-124 browser lange vacaturetitel' });
    await expect(title).toBeVisible();
    expect(await title.evaluate(node => getComputedStyle(node).webkitLineClamp)).toBe('2');
    const cards = await Promise.all(['bekeken', 'klaar voor import', 'waarschuwingen', 'actie vereist', 'fouten'].map(label => page.getByText(label, { exact: true }).boundingBox()));
    expect(new Set(cards.map(box => Math.round(box.y))).size).toBe(1);
    await page.screenshot({ path: test.info().outputPath('smv124-preview-desktop.png'), fullPage: true });
    await expect(page.getByRole('button', { name: 'Alles', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Fouten', exact: true }).click();
    await expect(title).toHaveCount(0);
    await expect(page.getByText('SMV-124 browser ongeldig record', { exact: true }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Details', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByText('Waarom heeft dit record deze status?', { exact: true })).toBeVisible();
    await page.getByText('Bronrecord, ingekort', { exact: true }).click();
    await expect(page.locator('pre').filter({ hasText: 'unsafe-source' })).toBeVisible();
    await expect(page.locator('script').filter({ hasText: "alert('unsafe-source')" })).toHaveCount(0);
    await noDocumentOverflow(page);
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.setViewportSize({ width: 375, height: 900 });
    await noDocumentOverflow(page);
    await page.screenshot({ path: test.info().outputPath('smv124-preview-mobile-dark.png'), fullPage: true });
});

test('history and dashboard expose real import counters and current save tables', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    for (const label of ['Operationeel overzicht', 'Recente importruns', 'Actuele bewaarstatistieken', 'Meest bewaarde vacatures', 'Meest bewaarde bedrijven']) {
        await expect(page.getByText(label, { exact: true }).first()).toBeVisible();
    }
    await page.screenshot({ path: test.info().outputPath('smv124-dashboard-desktop.png'), fullPage: true });
    await page.getByRole('link', { name: 'Importhistorie', exact: true }).first().click();
    const row = page.getByRole('row').filter({ hasText: 'SMV-124 browser importpreview' });
    await expect(row).toContainText('0 nieuw · 47 bijgewerkt');
    await row.getByRole('link', { name: 'Bekijken' }).click();
    await expect(page.getByText('Verificatieresultaat / foutcategorie')).toBeVisible();
    await expect(page.getByText('not_configured', { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 375, height: 900 });
    await noDocumentOverflow(page);
});

test('editor sees engagement and editorial attention without admin publication or financial import totals', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await expect(page.getByText('Actuele bewaarstatistieken')).toBeVisible();
    for (const label of ['Handmatige bestellingen: actie nodig', 'Plaatsingsrechten: controle vereist', 'Recente importruns']) {
        await expect(page.getByText(label, { exact: true })).toHaveCount(0);
    }
    await page.goto('/dashboard/vacancies');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill('SMV-124 bulk manual');
    await page.getByRole('row').filter({ hasText: 'SMV-124 bulk manual' }).getByRole('checkbox').check();
    await expect(page.getByText('Geselecteerde vacatures publiceren', { exact: true })).toHaveCount(0);
});
