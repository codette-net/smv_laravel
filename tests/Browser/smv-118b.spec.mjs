import { expect, test } from 'playwright/test';
import {
    assertBrowserRuntime,
    expectNoHorizontalOverflow,
    guardBrowserRuntime,
    publicLogin,
} from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

test('vacancy detail and shared related cards expose the polished accessible presentation', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/vacatures/acceptance-vacancy-manual-internal');

    await expect(page.locator('[data-vacancy-description-panel]')).toBeVisible();
    await expect(page.locator('[data-vacancy-taxonomy-badges]')).toBeVisible();
    await expect(page.locator('[data-vacancy-free-tags]')).toBeVisible();
    await expect(page.locator('[data-vacancy-share-controls]')).toBeVisible();

    await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], {
        origin: new URL(page.url()).origin,
    });
    await page.getByRole('button', { name: 'Link kopiëren' }).click();
    await expect(page.locator('[data-vacancy-share-controls]').getByRole('status')).toHaveText('Link gekopieerd');
    await expect(page.getByRole('link', { name: 'Delen op LinkedIn' })).toHaveAttribute('href', /linkedin\.com\/sharing/);

    const relatedCard = page.locator('[data-related-vacancy-card]').first();
    await expect(relatedCard).toBeVisible();
    const overlaps = await relatedCard.evaluate((card) => {
        const bookmark = card.querySelector('[data-related-vacancy-bookmark]')?.getBoundingClientRect();
        const title = card.querySelector('h3')?.getBoundingClientRect();

        return !bookmark || !title
            ? true
            : bookmark.left < title.right && bookmark.right > title.left
                && bookmark.top < title.bottom && bookmark.bottom > title.top;
    });
    expect(overlaps).toBe(false);

    await page.screenshot({ path: test.info().outputPath('vacancy-detail-desktop.png'), fullPage: true });

    await page.goto('/bedrijven/acceptance-company-complete');
    await expect(page.locator('[data-related-vacancy-card]').first()).toBeVisible();
    await expect(page.locator('[data-related-vacancy-media]').first()).toBeVisible();
});

test('blog latest article, typed filters, sorting and pagination remain discoverable', async ({ page }) => {
    await page.goto('/blog');
    await expect(page.locator('[data-blog-featured]')).toHaveCount(1);
    await expect(page.getByRole('heading', { name: 'Laatste artikel' })).toBeVisible();

    await page.getByLabel('Categorie').selectOption('marketing');
    await page.getByRole('button', { name: 'Toepassen' }).click();
    await expect(page).toHaveURL(/categorie=marketing/);
    await expect(page.getByText('Zo bouw je een moderne contentstrategie').first()).toBeVisible();
    await expect(page.locator('[data-blog-featured]')).toHaveCount(0);

    await page.getByLabel('Tag').selectOption('contentmarketing');
    await page.getByRole('button', { name: 'Toepassen' }).click();
    await expect(page).toHaveURL(/tag=contentmarketing/);
    await expect(page.getByText('Zo bouw je een moderne contentstrategie').first()).toBeVisible();

    await page.goto('/blog?sort=oudste');
    await expect(page.locator('[data-blog-card]').first()).toContainText('Browser blog pagination fixture 1');

    await page.goto('/blog');
    const pageTwo = page.getByRole('link', { name: 'Go to page 2' });
    await expect(pageTwo).toBeVisible();
    await pageTwo.click();
    await expect(page).toHaveURL(/page=2/);
    await expect(page.locator('[data-blog-card]').first()).toBeVisible();
});

test('company discovery, social links and the shared save control remain accessible', async ({ page }) => {
    await page.goto('/bedrijven');
    const featuredCompany = page.getByRole('article').filter({ hasText: 'Noorderlicht Sales Studio' });
    await expect(featuredCompany.getByText('Uitgelicht')).toBeVisible();
    await expect(featuredCompany.locator('button[data-saved]')).toHaveAccessibleName('Bewaar bedrijf');

    await page.goto('/bedrijven/acceptance-company-complete');
    for (const label of ['LinkedIn', 'Facebook', 'Instagram', 'Video']) {
        await expect(page.getByRole('link', { name: label, exact: true })).toBeVisible();
    }
    await expect(page.getByRole('button', { name: 'Bewaar bedrijf' })).toBeVisible();
    await page.getByRole('button', { name: 'Bewaar bedrijf' }).click();
    await expect(page).toHaveURL(/\/inloggen/);

    await publicLogin(
        page,
        'candidate@smv-acceptance.test',
        /\/bedrijven\/acceptance-company-complete$/,
    );
    const savedCompany = page.getByRole('button', { name: 'Verwijder uit bewaarde bedrijven' });
    await expect(savedCompany).toHaveAttribute('aria-pressed', 'true');
    await page.goto('/account/bewaarde-bedrijven');
    await expect(page.getByText('Noorderlicht Sales Studio').first()).toBeVisible();
});

test('SMV-118B public surfaces remain overflow-free at representative widths', async ({ page }) => {
    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: width < 768 ? 800 : 900 });

        await page.goto('/vacatures/acceptance-vacancy-manual-internal');
        await expectNoHorizontalOverflow(page);
        await expect(page.locator('[data-vacancy-description-panel]')).toBeVisible();
        await expect(page.locator('[data-related-vacancy-bookmark]').first()).toBeVisible();

        await page.goto('/bedrijven/acceptance-company-complete');
        await expectNoHorizontalOverflow(page);
        await expect(page.locator('[data-related-vacancy-card]').first()).toBeVisible();

        await page.goto('/blog');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('form', { name: 'Blogartikelen filteren' })).toBeVisible();
    }

    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/blog');
    await page.screenshot({ path: test.info().outputPath('blog-mobile.png'), fullPage: true });
});
