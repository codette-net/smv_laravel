import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, expectNoHorizontalOverflow, guardBrowserRuntime } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

for (const path of ['/', '/vacatures']) {
    test('formatted salary keeps live feedback focus history combinations and reset on ' + path, async ({ page }) => {
        await page.goto(path);
        await page.getByRole('button', { name: /Meer filters/ }).click();
        await page.getByRole('button', { name: /Type vergoeding/ }).click();
        await page.getByRole('option', { name: 'Bruto maandsalaris (EUR, FTE)', exact: true }).click();
        await expect(page).toHaveURL(/vergoeding=maand/);
        const marker = await page.evaluate(() => (window.__smv127Marker = 'same-document'));
        const amount = page.getByLabel('Vanaf', { exact: true });

        for (const value of ['3100', '3.100', '3,100', '€3100', '€ 3.100', ' 3100 ']) {
            const response = page.waitForResponse(response => {
                const url = new URL(response.url());
                return response.request().headers()['x-smv-search-results'] === '1' && url.searchParams.get('bedrag_van') === value;
            });
            await amount.fill(value);
            await response;
            await expect.poll(() => page.locator('[data-vacancy-results]').getAttribute('aria-busy')).toBeNull();
            await expect(page.locator('[data-vacancy-filter-errors]')).toHaveCount(0);
            await expect(amount).toBeFocused();
            await expect(page.locator('[data-vacancy-card]')).not.toHaveCount(0);
            expect(await page.evaluate(() => window.__smv127Marker)).toBe(marker);
        }

        await amount.fill('3,10');
        await expect(amount).toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByRole('alert')).toContainText('niet toegepast');
        await amount.fill('€ 3.100');
        await expect(page.locator('[data-vacancy-filter-errors]')).toHaveCount(0);
        await expect(amount).not.toHaveAttribute('aria-invalid');

        await page.getByRole('button', { name: /Plaats/ }).click();
        await page.getByRole('searchbox', { name: 'Zoek een plaats' }).fill('utr');
        await page.keyboard.press('ArrowDown');
        await expect(page.getByRole('option', { name: 'Utrecht', exact: true })).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/locatie=Utrecht/);
        await expect(page.locator('[data-vacancy-location]').first()).toHaveText('Utrecht');

        await page.getByRole('link', { name: 'Wis filters', exact: true }).first().click();
        await expect(amount).toHaveValue('');
        await expect(page.locator('input[name="locatie"]')).toHaveValue('');
        await expect(page).toHaveURL(new RegExp(path === '/' ? '/$' : '/vacatures$'));
        await page.goBack();
        await expect(page.locator('input[name="locatie"]')).toHaveValue('Utrecht');
        await expect(amount).toHaveValue('€ 3.100');
        await expect(page.locator('[data-vacancy-results][aria-busy="true"]')).toHaveCount(0);
    });
}

test('place search works on mobile with empty results escape and ordinary GET fallback', async ({ page, browser }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/vacatures');
    const place = page.getByRole('button', { name: /Plaats.*Alle plaatsen/ });
    await place.click();
    const search = page.getByRole('searchbox', { name: 'Zoek een plaats' });
    await expect(search).toBeFocused();
    await search.fill('smv127-niet-bestaand');
    await expect(page.getByText('Geen plaatsen gevonden.', { exact: true })).toBeVisible();
    await expect(page.getByRole('listbox', { name: 'Plaats', exact: true }).getByRole('option')).toHaveCount(0);
    await expect(page).toHaveURL(/\/vacatures$/);
    await search.fill('utr');
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('listbox', { name: 'Plaats' }).getByRole('option', { name: 'Utrecht', exact: true })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(place).toBeFocused();
    await place.click();
    await expect(search).toHaveValue('');
    await search.fill('am');
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('option', { name: 'Amsterdam', exact: true })).toBeFocused();
    await page.keyboard.press('End');
    await page.keyboard.press('Home');
    await expect(page.getByRole('option', { name: 'Amsterdam', exact: true })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('input[name="locatie"]')).toHaveValue('Amsterdam');
    await expect(page).toHaveURL(/locatie=Amsterdam/);
    await expectNoHorizontalOverflow(page);

    const context = await browser.newContext({ javaScriptEnabled: false });
    const fallback = await context.newPage();
    await guardBrowserRuntime(fallback, { javaScriptDisabled: true });
    await fallback.goto(new URL('/vacatures', page.url()).href);
    await fallback.getByRole('combobox', { name: 'Plaats', exact: true }).selectOption('Utrecht');
    await fallback.locator('summary').click();
    await expect(fallback.locator('aside').first()).toHaveCSS('position', 'static');
    await fallback.getByRole('combobox', { name: 'Type vergoeding', exact: true }).selectOption('maand');
    await fallback.getByLabel('Vanaf', { exact: true }).fill('€ 3.100');
    await fallback.getByRole('button', { name: 'Vacatures tonen', exact: true }).click();
    await expect(fallback).toHaveURL(/locatie=Utrecht/);
    await expect(fallback.locator('[data-vacancy-card]')).not.toHaveCount(0);
    await expect(fallback.getByLabel('Vanaf', { exact: true })).toHaveValue('3100');
    assertBrowserRuntime(fallback);
    await context.close();
});

test('featured ribbons badges logos and navigation retain clear space at mobile and desktop widths', async ({ page }) => {
    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/vacatures?zoek=Superior');
        const card = page.locator('[data-vacancy-card][data-card-tier="featured"]').first();
        await expect(card).toBeVisible();
        await expect(card.locator('[data-vacancy-card-media]')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        const geometry = await card.evaluate(element => {
            const box = selector => {
                const rect = element.querySelector(selector).getBoundingClientRect();
                return { top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right };
            };
            return { media: box('[data-vacancy-card-media]'), ribbon: box('[data-featured-ribbon]'), badge: box('[data-featured-badge]'), bookmark: box('[data-vacancy-bookmark]'), title: box('h2') };
        });
        expect(geometry.badge.bottom).toBeGreaterThan(geometry.media.bottom);
        expect(geometry.badge.top).toBeLessThan(geometry.media.bottom);
        expect(geometry.title.top).toBeGreaterThan(geometry.badge.bottom);
        expect(geometry.ribbon.right).toBeLessThan(geometry.bookmark.left);
        await expectNoHorizontalOverflow(page);
        await card.screenshot({ path: 'test-results/smv-127-card-' + width + '.png' });
    }
});

test('blog headers and branded 404 clear the navigation and preserve real status', async ({ page }) => {
    for (const width of [375, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        for (const path of ['/blog/zo-bouw-je-een-moderne-contentstrategie', '/vacatures/categorieen', '/vacatures/acceptance-vacancy-manual-internal/solliciteren', '/smv127-onbekende-pagina']) {
            const response = await page.goto(path);
            if (path.includes('onbekende')) {
                expect(response.status()).toBe(404);
                await expect(page.getByRole('heading', { name: 'Pagina niet gevonden' })).toBeVisible();
                await expect(page.getByRole('link', { name: 'Naar de homepage', exact: true })).toBeVisible();
                await page.screenshot({ path: 'test-results/smv-127-404-' + width + '.png', fullPage: false });
            }
            const clear = await page.evaluate(() => document.querySelector('h1').getBoundingClientRect().top > document.querySelector('header').getBoundingClientRect().bottom);
            expect(clear).toBe(true);
            await expectNoHorizontalOverflow(page);
        }
    }
});


test('a delayed salary response preserves focus after the visitor starts searching places', async ({ page }) => {
    await page.goto('/vacatures?vergoeding=maand&meer_filters=1');
    let responseReady;
    let releaseResponse;
    const ready = new Promise(resolve => { responseReady = resolve; });
    const release = new Promise(resolve => { releaseResponse = resolve; });
    await page.route('**/vacatures?**', async route => {
        if (route.request().headers()['x-smv-search-results'] === '1' && new URL(route.request().url()).searchParams.get('bedrag_van') === '3100') {
            const response = await route.fetch();
            responseReady();
            await release;
            await route.fulfill({ response });
            return;
        }
        await route.continue();
    });
    await page.getByLabel('Vanaf', { exact: true }).fill('3100');
    await ready;
    await page.getByRole('button', { name: /Plaats/ }).click();
    const search = page.getByRole('searchbox', { name: 'Zoek een plaats' });
    await search.fill('utr');
    releaseResponse();
    await expect(page).toHaveURL(/bedrag_van=3100/);
    await expect(page.locator('[data-vacancy-results][aria-busy="true"]')).toHaveCount(0);
    await expect(search).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('listbox', { name: 'Plaats' }).getByRole('option', { name: 'Utrecht', exact: true })).toBeFocused();
});
