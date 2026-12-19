import { expect, test } from 'playwright/test';
import { authLink, assertBrowserRuntime, expectNoHorizontalOverflow, guardBrowserRuntime, publicLogin } from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

for (const path of ['/', '/vacatures']) {
    test('linked compensation inputs keep exact values units history and expanding bounds on ' + path, async ({ page }) => {
        await page.goto(path + '?zoek=SMV127E&vergoeding=uurloon&bedrag_van=44&bedrag_tot=100&meer_filters=1');
        const minimum = page.getByLabel('Vanaf', { exact: true });
        const maximum = page.getByLabel('Tot en met', { exact: true });
        const minimumSlider = page.getByRole('slider', { name: 'Minimum schuifregelaar' });
        await expect(page.locator('[data-vacancy-results]')).toHaveAttribute('data-result-count', '1');
        await expect(page.locator('[data-vacancy-results]')).toContainText('SMV127E hourly');
        await expect(minimumSlider).toHaveValue('44');
        await minimumSlider.focus();
        await page.keyboard.press('ArrowRight');
        await expect(minimum).toHaveValue('49');
        await expect(page).toHaveURL(/bedrag_van=49/);
        await minimum.fill('120');
        await expect(maximum).toHaveValue('120');
        await expect(page).toHaveURL(/bedrag_tot=120/);
        await maximum.fill('777');
        await expect(page.getByRole('slider', { name: 'Maximum schuifregelaar' })).toHaveAttribute('max', '780');
        await expect(maximum).toHaveValue('777');
        await page.getByRole('button', { name: /Type vergoeding/ }).click();
        await page.getByRole('option', { name: 'ZZP-uurtarief (EUR)', exact: true }).click();
        await expect(minimum).toHaveValue('');
        await expect(maximum).toHaveValue('');
        await minimum.fill('€ 44');
        await maximum.fill('55');
        await expect(page).toHaveURL(/vergoeding=uurtarief/);
        await expect(page.locator('[data-vacancy-results]')).toHaveAttribute('data-result-count', '1');
        await expect(page.locator('[data-vacancy-results]')).toContainText('SMV127E rate');
        await page.getByRole('link', { name: 'Wis filters', exact: true }).first().click();
        await expect(minimum).toHaveValue('');
        await expect(page.getByRole('slider', { name: 'Minimum schuifregelaar', includeHidden: true })).toBeDisabled();
        await expect(page).toHaveURL(new URL(path, 'http://127.0.0.1:4173').href);
        await page.goBack();
        await expect(minimum).toHaveValue('€ 44');
        await expect(maximum).toHaveValue('55');
        await page.setViewportSize({ width: 375, height: 812 });
        await expectNoHorizontalOverflow(page);
        await page.goto(path + '?vergoeding=maand&bedrag_van=3.100&bedrag_tot=3.500&meer_filters=1');
        await expect(minimumSlider).toHaveValue('3100');
        await minimumSlider.focus();
        await page.keyboard.press('ArrowRight');
        await expect(minimum).toHaveValue('3200');
        await maximum.fill('€ 12.001');
        await expect(page.getByRole('slider', { name: 'Maximum schuifregelaar' })).toHaveAttribute('max', '12100');
        await expect(maximum).toHaveValue('€ 12.001');
        await expect(page).toHaveURL(/bedrag_tot=%E2%82%AC/);
        await expectNoHorizontalOverflow(page);
        await page.locator('[data-compensation-range]').screenshot({ path: 'test-results/smv-127e-sliders-' + (path === '/' ? 'home' : 'vacatures') + '-375.png' });
    });
}

test('related logo sharing uses vacancy URLs with native share and clipboard feedback', async ({ page }) => {
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: 'http://127.0.0.1:4173' });
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', { configurable: true, value: async data => { window.__sharedVacancy = data; } });
        Object.defineProperty(navigator, 'canShare', { configurable: true, value: () => true });
    });
    await page.goto('/blog/zo-bouw-je-een-moderne-contentstrategie');
    const card = page.locator('[data-related-vacancy-card]').filter({ has: page.locator('[data-related-vacancy-media] img') }).first();
    const logo = card.locator('[data-related-vacancy-media] img');
    await expect(logo).toHaveAttribute('src', /smv-logo/);
    await expect(logo).toHaveCSS('object-fit', 'contain');
    const destination = await card.locator('h3 a').getAttribute('href');
    const share = card.locator('[data-share-vacancy]');
    await share.focus();
    await expect(page.getByRole('tooltip', { name: 'Deel vacature', exact: true })).toBeVisible();
    await page.keyboard.press('Enter');
    await expect.poll(() => page.evaluate(() => window.__sharedVacancy?.url)).toBeTruthy();
    const nativeUrl = new URL(await page.evaluate(() => window.__sharedVacancy.url));
    expect(nativeUrl.pathname).toBe(new URL(destination).pathname);
    for (const [key, value] of Object.entries({ utm_source: 'smv', utm_medium: 'internal_share', utm_campaign: 'vacancy_share' })) {
        expect(nativeUrl.searchParams.getAll(key)).toEqual([value]);
    }
    await page.evaluate(() => Object.defineProperty(navigator, 'share', { configurable: true, value: undefined }));
    await share.click();
    await expect(card.getByRole('status')).toHaveText('Link gekopieerd!');
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(nativeUrl.href);
    await page.setViewportSize({ width: 375, height: 812 });
    await expectNoHorizontalOverflow(page);
    await card.screenshot({ path: 'test-results/smv-127e-related-375.png' });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.evaluate(() => {
        Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async () => { throw new DOMException('Denied', 'NotAllowedError'); } } });
        Object.defineProperty(navigator, 'share', { configurable: true, value: async () => { throw new DOMException('Cancelled', 'AbortError'); } });
    });
    await share.click();
    await expect(card.getByRole('textbox', { name: 'Vacaturelink' })).not.toBeVisible();
    await page.evaluate(() => Object.defineProperty(navigator, 'share', { configurable: true, value: undefined }));
    await share.click();
    const manualLink = card.getByRole('textbox', { name: 'Vacaturelink' });
    await expect(manualLink).toBeFocused();
    await expect(manualLink).toHaveValue(nativeUrl.href);
    await expect(card.getByRole('status')).toHaveText('Kopieer de link hieronder.');
});

test('profile email verification and password updates preserve login and personal scope', async ({ page }) => {
    await publicLogin(page, 'profile-settings@smv-acceptance.test');
    await page.goto('/account/profiel');
    const details = page.getByRole('form', { name: 'Mijn gegevens', exact: true });
    await details.getByRole('textbox', { name: 'Naam', exact: true }).fill('Browser Nieuwe Naam');
    await details.getByRole('button', { name: 'Gegevens opslaan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('opgeslagen');
    await details.getByRole('textbox', { name: 'E-mailadres', exact: true }).fill('updated-profile@smv-acceptance.test');
    await details.locator('input[name="current_password"]').fill('acceptance-demo-password');
    await details.getByRole('button', { name: 'Gegevens opslaan', exact: true }).click();
    await expect(page.getByText('Uw huidige e-mailadres is nog niet bevestigd.')).toBeVisible();
    await page.goto(authLink('verification', 'updated-profile@smv-acceptance.test'));
    await page.goto('/account/profiel');
    const passwords = page.getByRole('form', { name: 'Wachtwoord wijzigen', exact: true });
    await passwords.locator('input[name="current_password"]').fill('acceptance-demo-password');
    await passwords.locator('input[name="password"]').fill('SmvNieuw1234');
    await passwords.locator('input[name="password_confirmation"]').fill('SmvNieuw1234');
    await passwords.getByRole('button', { name: 'Wachtwoord opslaan' }).click();
    await expect(page.getByRole('status')).toContainText('wachtwoord is gewijzigd');
    await page.locator('[data-public-account-control] > button').click();
    await page.getByRole('button', { name: 'Uitloggen', exact: true }).click();
    await page.goto('/inloggen');
    await page.getByLabel('E-mailadres').fill('updated-profile@smv-acceptance.test');
    await page.locator('input[name="password"]').fill('SmvNieuw1234');
    await page.getByRole('button', { name: 'Inloggen', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Browser Nieuwe Naam');
});

test('contact advertising and blog imagery stay usable at mobile and desktop widths', async ({ page }) => {
    for (const width of [375, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        for (const path of ['/contact', '/adverteren']) {
            await page.goto(path);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expectNoHorizontalOverflow(page);
            await page.screenshot({ path: 'test-results/smv-127e-' + path.slice(1) + '-' + width + '.png', fullPage: true });
        }
    }
    await page.goto('/blog');
    const imageLink = page.locator('[data-blog-card] a').filter({ has: page.locator('img') }).first();
    const target = await imageLink.getAttribute('href');
    await imageLink.click();
    await expect(page).toHaveURL(target);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});
