import { expect, test } from 'playwright/test';
import { assertBrowserRuntime, expectNoHorizontalOverflow, guardBrowserRuntime, publicLogin, staffLogin } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

test('wide branding and the same vacancy cover fit all public card layouts', async ({ page }) => {
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 900 });

        for (const path of ['/?zoek=Browsermedia', '/vacatures?zoek=Browsermedia']) {
            await page.goto(path);
            const cover = page.locator('[data-vacancy-card-media] img[src$="/vacaturetest.png"]');
            await expect(cover).toBeVisible();
            await expect(cover).toHaveCSS('object-fit', 'cover');
            const standardLogo = page.locator('[data-vacancy-card][data-card-tier="standard"] [data-vacancy-card-media] img[src$="/smv-logo.svg"]');
            await expect(standardLogo).toBeVisible();
            await expect(standardLogo).toHaveCSS('object-fit', 'contain');
        }

        for (const path of ['/bedrijven/smv-browsermedia', '/vacatures/smv-browsermedia-collega']) {
            await page.goto(path);
            const wideLogos = page.locator('[data-company-logo="wide"]:visible img');
            await expect(wideLogos).toHaveCount(path.startsWith('/bedrijven/') ? 2 : 1);
            for (const wideLogo of await wideLogos.all()) {
                await expect(wideLogo).toHaveCSS('object-fit', 'contain');
                expect((await wideLogo.boundingBox()).width).toBeGreaterThan(170);
            }
            if (path.startsWith('/bedrijven/')) {
                const sidebarLogo = page.locator('aside [data-company-logo="wide"]');
                const unusedWidth = await sidebarLogo.evaluate(element => element.parentElement.clientWidth - element.clientWidth);
                expect(unusedWidth).toBeLessThanOrEqual(2);
            }
            const cover = page.locator('[data-related-vacancy-media] img[src$="/vacaturetest.png"]');
            await expect(cover).toBeVisible();
            await expect(cover).toHaveCSS('object-fit', 'cover');
            await expectNoHorizontalOverflow(page);
        }

        await page.goto('/bedrijven/acceptance-company-complete');
        const compactLogo = page.locator('aside img[alt="Logo van Noorderlicht Sales Studio"]');
        await expect(compactLogo).toHaveCSS('width', '72px');
    }
});

test('Filament company previews keep separate bounding boxes in light and dark mode', async ({ page }) => {
    await staffLogin(page, 'admin@smv-acceptance.test');
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        for (const dark of [false, true]) {
            await page.goto('/dashboard/companies/smv-browsermedia');
            await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
            const logo = page.locator('.fi-in-image img[src*="smv-logo.svg"]');
            const cover = page.locator('.fi-in-image img[src*="smv_profile.png"]');
            for (const image of [logo, cover]) {
                await expect(image).toBeVisible();
                await expect.poll(() => image.evaluate(node => node.naturalWidth)).toBeGreaterThan(0);
            }
            await expect(logo).toHaveCSS('object-fit', 'contain');
            const [a, b] = await Promise.all([logo.boundingBox(), cover.boundingBox()]);
            expect(a.x + a.width <= b.x || b.x + b.width <= a.x || a.y + a.height <= b.y || b.y + b.height <= a.y).toBe(true);
            await expectNoHorizontalOverflow(page);

            await page.goto('/dashboard/companies/smv-browsermedia/edit');
            await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
            await expect(page.getByLabel('Logoweergave')).toHaveValue('wide');
            const previews = page.locator('.filepond--image-preview-wrapper:visible');
            await expect(previews).toHaveCount(2);
            const [logoPreview, coverPreview] = await Promise.all([previews.nth(0).boundingBox(), previews.nth(1).boundingBox()]);
            expect(logoPreview.x + logoPreview.width <= coverPreview.x || logoPreview.y + logoPreview.height <= coverPreview.y).toBe(true);
            await expectNoHorizontalOverflow(page);
        }
    }
});

test('employer can upload a cover in the public placement form and reopen the saved draft', async ({ page }) => {
    await publicLogin(page, 'employer@smv-acceptance.test');
    await page.goto('/vacature-plaatsen');
    await page.getByRole('article').filter({ hasText: 'Standaard' }).getByRole('button').click();
    await expect(page).toHaveURL(/\/vacature-plaatsen\/vacature$/);
    await page.getByRole('button', { name: /Bedrijf/ }).click();
    await page.getByRole('option', { name: 'SMV Browsermedia' }).click();
    await page.getByLabel('Functietitel').fill('SMV Browsermedia concept');
    await page.locator('[data-rich-text-editor]').fill('Voor dit lokale browservoorbeeld zoeken we een accountmanager met voldoende ervaring in duurzame klantrelaties.');
    await page.locator('#location').fill('Utrecht');
    await page.getByLabel('Afbeeldingsbron').selectOption('vacancy_cover');
    await page.getByLabel('Eigen vacatureafbeelding').setInputFiles('resources/images/smv_profile.png');
    await page.getByRole('button', { name: /Opslaan en voorbeeld/ }).click();
    await expect(page).toHaveURL(/\/smv-browsermedia-concept\/voorbeeld$/);
    await page.getByRole('link', { name: 'Gegevens bewerken' }).click();
    await expect(page.getByLabel('Afbeeldingsbron')).toHaveValue('vacancy_cover');
    await expect(page.getByText('Er is al een vacatureafbeelding opgeslagen.')).toBeVisible();
});
