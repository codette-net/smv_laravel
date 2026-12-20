import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, guardBrowserRuntime, staffLogin, expectNoHorizontalOverflow } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

test('editor keeps a published moderation vacancy published after content edits and a second save', async ({ page }) => {
    await staffLogin(page, 'editor@smv-acceptance.test');
    await page.goto('/dashboard/vacancies');
    await page.getByRole('searchbox', { name: 'Zoeken', exact: true }).fill('Marketingcoördinator per e-mail');
    const row = page.getByRole('row').filter({ hasText: 'Marketingcoördinator per e-mail' });
    await row.getByRole('button').last().click();
    await page.getByRole('link', { name: 'Bewerken', exact: true }).click();
    await page.getByRole('combobox', { name: /^Status/ }).selectOption('published');
    await page.getByRole('button', { name: /Wijzigingen opslaan/ }).click();
    await expect(page.getByText('Deze vacature staat op Gepubliceerd.', { exact: false })).toBeVisible();
    await expect(page.getByRole('combobox', { name: /^Status/ })).toHaveValue('published');
    const editor = page.locator('.smv-vacancy-description');
    expect((await editor.boundingBox()).width).toBeGreaterThan(650);
    expect(await editor.locator('.fi-fo-rich-editor-content').evaluate(el => el.clientHeight)).toBeGreaterThanOrEqual(384);
    await page.getByLabel('Locatie', { exact: true }).fill('Utrecht (bewerkt)');
    for (let i = 0; i < 2; i++) {
        await Promise.all([
            page.waitForResponse(response => new URL(response.url()).pathname.endsWith('/update') && response.request().method() === 'POST' && response.status() === 200),
            page.getByRole('button', { name: /Wijzigingen opslaan/ }).click(),
        ]);
        await expect(page.getByText(/opgeslagen/i).first()).toBeVisible();
        await expect(page.getByRole('combobox', { name: /^Status/ })).toHaveValue('published');
    }
    await page.reload();
    await expect(page.getByText('Deze vacature staat op Gepubliceerd.', { exact: false })).toBeVisible();
    await expect(page.getByLabel('Locatie', { exact: true })).toHaveValue('Utrecht (bewerkt)');
});

test('tables retain local scrolling zebra rows selection and dark mobile layouts', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    for (const [url, prefix] of [['vacancies', 'V-'], ['companies', 'B-']]) {
        await page.goto(`/dashboard/${url}`);
        const rows = page.locator('.fi-ta-table > tbody > .fi-ta-row');
        await expect(rows.first()).toContainText(prefix);
        await expect(page.getByRole('button', { name: /Aangemaakt op/ })).toBeVisible();
        await page.mouse.move(0, 0);
        const colors = await rows.evaluateAll(nodes => nodes.slice(0, 2).map(node => getComputedStyle(node).backgroundColor));
        expect(colors[0]).not.toBe(colors[1]);
        for (const dark of [false, true]) {
            await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
            await page.setViewportSize({ width: 390, height: 844 });
            await expectNoHorizontalOverflow(page);
            await page.screenshot({ path: test.info().outputPath(`${url}-${dark ? 'dark' : 'light'}-mobile.png`), fullPage: true });
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
    }
});

test('manual order follows the operational sections and keeps history collapsed', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    await page.goto('/dashboard/manual-placements');
    await page.getByRole('row').filter({ hasText: 'SMV-BROWSER-MANUAL-CONT' }).getByRole('link', { name: 'Bekijken' }).click();
    for (const heading of ['Overzicht', 'Bestelde producten', 'Operationele acties', 'Credits', 'Historie en techniek']) {
        await expect(page.locator('.fi-section-header-heading').filter({ hasText: heading })).toBeVisible();
    }
    await expect(page.getByText('Externe factuurreferentie', { exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Credits vrijgeven', exact: true })).toBeDisabled();
    await page.getByText('Historie en techniek', { exact: true }).click();
    await expect(page.getByText('Externe factuurreferentie', { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => document.documentElement.classList.add('dark'));
    await expectNoHorizontalOverflow(page);
    await page.screenshot({ path: test.info().outputPath('manual-order-mobile-dark.png'), fullPage: true });
});
