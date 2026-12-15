import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, expectNoHorizontalOverflow, guardBrowserRuntime } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

// Uses existing isolated AcceptanceDemoSeeder fixtures; never mutates shared staging.
const superiorTitle = 'Actieve betaalde Superior-plaatsing';
const newerTitle = 'Browser pagination fixture 8';

async function resultOrder(page) {
    return (await page.locator('[data-vacancy-result-list] h2 a, [data-vacancy-result-list] h3 a').allTextContents()).map((title) => title.trim());
}

test('Aanbevolen exposes entitled Superior before newer ordinary cards and explicit sorts use live search', async ({ page }) => {
    await page.goto('/vacatures');
    await expect(page.getByLabel('Sorteren')).toHaveValue('aanbevolen');
    const superior = page.locator('[data-vacancy-card]').filter({ hasText: superiorTitle });
    await expect(superior).toHaveAttribute('data-card-tier', 'featured');
    let titles = await resultOrder(page);
    expect(titles.indexOf(superiorTitle)).toBeGreaterThanOrEqual(0);
    expect(titles.indexOf(newerTitle)).toBeGreaterThan(titles.indexOf(superiorTitle));

    const marker = await page.evaluate(() => (window.__smv125Marker = crypto.randomUUID()));
    await page.getByLabel('Sorteren').selectOption('nieuwste');
    await expect(page).toHaveURL(/sort=nieuwste/);
    await expect(page.getByLabel('Sorteren')).toHaveValue('nieuwste');
    titles = await resultOrder(page);
    expect(titles.indexOf(newerTitle)).toBeGreaterThanOrEqual(0);
    // The older Superior may be on the next page under strictly chronological ordering.
    if (titles.includes(superiorTitle)) expect(titles.indexOf(newerTitle)).toBeLessThan(titles.indexOf(superiorTitle));
    expect(await page.evaluate(() => window.__smv125Marker)).toBe(marker);
    await expect(page.locator('[data-vacancy-card-grid] [data-promotional-vacancy-banner]')).toHaveCount(0);

    for (const sort of ['deadline', 'az', 'aanbevolen']) {
        await page.getByLabel('Sorteren').selectOption(sort);
        await expect(page).toHaveURL(new RegExp(`sort=${sort}`));
        await expect(page.getByLabel('Sorteren')).toHaveValue(sort);
        const live = await resultOrder(page);
        await page.reload();
        expect(await resultOrder(page)).toEqual(live);
    }
});

test('banners span the result width before normal grids at mobile tablet and desktop without DOM reordering', async ({ page }) => {
    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/vacatures');
        await expectNoHorizontalOverflow(page);
        const list = page.locator('[data-vacancy-result-list]');
        const banner = list.locator(':scope > [data-promotional-vacancy-banner]');
        await expect(banner).toHaveCount(1);
        const geometry = await list.evaluate((element) => {
            const first = element.firstElementChild;
            const second = first.nextElementSibling;
            return {
                bannerFirst: first.hasAttribute('data-promotional-vacancy-banner'),
                width: element.getBoundingClientRect().width,
                bannerWidth: first.getBoundingClientRect().width,
                bannerBottom: first.getBoundingClientRect().bottom,
                nextTop: second.getBoundingClientRect().top,
                nextIsGrid: second.hasAttribute('data-vacancy-card-grid'),
            };
        });
        expect(geometry.bannerFirst).toBe(true);
        expect(geometry.nextIsGrid).toBe(true);
        expect(geometry.bannerWidth).toBeCloseTo(geometry.width, 0);
        expect(geometry.nextTop - geometry.bannerBottom).toBeCloseTo(16, 0);
        const focusable = list.locator('a[href], button:not([disabled])');
        await focusable.nth(0).focus();
        await page.keyboard.press('Tab');
        await expect(focusable.nth(1)).toBeFocused();
        await page.screenshot({ path: `test-results/smv-125-results-${width}.png`, fullPage: false });
    }
});

test('filtering preserves banner eligibility and reset returns to Aanbevolen on homepage and directory', async ({ page }) => {
    for (const url of ['/', '/vacatures']) {
        await page.goto(url);
        await page.getByLabel('Sorteren').selectOption('az');
        await expect(page).toHaveURL(/sort=az/);
        await page.getByRole('searchbox', { name: 'Zoeken' }).fill('Business developer');
        await expect(page).toHaveURL(/zoek=Business/);
        await expect(page.locator('[data-promotional-vacancy-banner]')).toHaveCount(0);
        await expect(page.getByLabel('Sorteren')).toHaveValue('az');
        await page.getByRole('link', { name: 'Wis filters', exact: true }).first().click();
        await expect(page.getByLabel('Sorteren')).toHaveValue('aanbevolen');
        await expect(page.locator('[data-promotional-vacancy-banner]')).toHaveCount(1);
    }
    await page.goto('/vacatures?sort=ongeldig');
    await expect(page.getByLabel('Sorteren')).toHaveValue('aanbevolen');
});
