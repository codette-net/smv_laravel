import { expect, test } from 'playwright/test';
import {
    allowAbortedRequest,
    analyticsCounts,
    assertBrowserRuntime,
    expectNoHorizontalOverflow,
    expectViteAssets,
    guardBrowserRuntime,
    themeColor,
} from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

test('public Vacancy filters reuse the shared accessible dropdown', async ({ page }) => {
    await page.goto('/vacatures');

    const location = page.getByRole('button', { name: /Plaats.*Alle plaatsen/ });
    await expect(location).toHaveCSS('border-top-color', await themeColor(page, '--color-slate-300'));
    await location.click();
    await expect(location).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('listbox', { name: 'Plaats' })).toHaveCSS('border-top-color', await themeColor(page, '--color-slate-300'));
    await page.keyboard.press('Escape');
    await expect(location).toHaveAttribute('aria-expanded', 'false');
    await expect(location).toBeFocused();
});

test('public visitor can navigate the critical content routes', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Sales- en marketingvacatures');
    await expect(page.getByRole('navigation', { name: 'Hoofdnavigatie' })).toBeVisible();
    expectViteAssets(page);

    for (const [path, heading] of [
        ['/vacatures', /Vind jouw volgende vacature/],
        ['/bedrijven', /Ontdek bedrijven/],
        ['/blog', /Blog|Inzichten|Artikelen/],
        ['/contact', /Bespreek uw vacature of samenwerking/],
        ['/tarieven', /Kies de zichtbaarheid/],
        ['/adverteren', /Uw vacature onder de aandacht/],
    ]) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1 })).toContainText(heading);
    }

    await page.goto('/bedrijven/acceptance-company-complete');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Noorderlicht Sales Studio');

    await page.goto('/blog/zo-bouw-je-een-moderne-contentstrategie');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('moderne contentstrategie');
});

test('Blog detail exposes deterministic related Vacancies without unrelated filler', async ({ page }) => {
    await page.goto('/blog/zo-bouw-je-een-moderne-contentstrategie');

    const related = page.getByRole('region', { name: 'Gerelateerde vacatures' });
    await expect(related).toBeVisible();
    await expect(related.getByRole('link', { name: /Accountmanager interne sollicitaties/ })).toBeVisible();
    await expect(related.getByRole('link', { name: /Business developer externe sollicitatielink/ })).toBeVisible();
    await expect(related).not.toContainText('Marketingcoördinator per e-mail');
});

test('shared public navigation constrains the logo and keeps menu and scroll controls accessible', async ({ page }) => {
    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/');
        await expectNoHorizontalOverflow(page);

        const logo = page.locator('header').getByRole('img', { name: 'Sales en Marketing Vacatures' });
        await expect(logo).toBeVisible();
        const dimensions = await logo.evaluate((element) => ({
            width: element.getBoundingClientRect().width,
            height: element.getBoundingClientRect().height,
            naturalWidth: element.naturalWidth,
            naturalHeight: element.naturalHeight,
        }));
        expect(dimensions.width).toBeGreaterThan(0);
        expect(dimensions.height).toBeGreaterThan(0);
        expect(dimensions.width / dimensions.height).toBeCloseTo(dimensions.naturalWidth / dimensions.naturalHeight, 1);

        if (width === 1440 || width === 375) {
            await page.screenshot({ path: `test-results/smv-118e-navigation-${width}.png`, fullPage: false });
        }

        if (width < 1024) {
            const menu = page.getByRole('button', { name: 'Menu' });
            await expect(menu).toBeVisible();
            await menu.click();
            await expect(page.getByRole('navigation', { name: 'Mobiele hoofdnavigatie' })).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(menu).toBeFocused();
        } else {
            const regions = await page.locator('header > div > div').evaluate((header) => {
                const logo = header.querySelector('a[aria-label*="home"]')?.getBoundingClientRect();
                const navigation = header.querySelector('[data-public-main-navigation]')?.getBoundingClientRect();
                const account = header.querySelector('[data-public-account-control]')?.getBoundingClientRect();
                const bounds = header.getBoundingClientRect();

                return { logo, navigation, account, bounds };
            });
            expect(regions.logo.left).toBeLessThan(regions.navigation.left);
            expect(Math.abs((regions.navigation.left + (regions.navigation.width / 2)) - (regions.bounds.left + (regions.bounds.width / 2)))).toBeLessThanOrEqual(2);
            expect(regions.account.right).toBeGreaterThan(regions.navigation.right);
            expect(regions.bounds.right - regions.account.right).toBeLessThanOrEqual(16);

            const account = page.getByRole('button', { name: /Account/ });
            await account.click();
            await expect(page.locator('#account-menu').getByRole('link', { name: 'Inloggen' })).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(account).toBeFocused();
            await account.click();
            await expect(account).toHaveAttribute('aria-expanded', 'true');
            await expect(page.locator('#account-menu').getByRole('link', { name: 'Inloggen' })).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(account).toBeFocused();
        }
    }
});

test('the shared scroll-to-top control respects reduced motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/vacatures');

    const scrollToTop = page.getByRole('button', { name: 'Terug naar boven' });
    await expect(scrollToTop).toBeHidden();
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await expect(scrollToTop).toBeVisible();
    const buttonBox = await scrollToTop.boundingBox();
    expect(buttonBox).not.toBeNull();
    expect(375 - (buttonBox.x + buttonBox.width)).toBeGreaterThanOrEqual(16);
    expect(800 - (buttonBox.y + buttonBox.height)).toBeGreaterThanOrEqual(16);
    await scrollToTop.click();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
});

test('vacancy search, disclosure, clear action and pagination work', async ({ page }) => {
    await page.goto('/vacatures');
    const documentMarker = await page.evaluate(() => {
        window.__smvDocumentMarker = crypto.randomUUID();

        return window.__smvDocumentMarker;
    });
    const search = page.getByRole('searchbox', { name: 'Zoeken' });
    const initialResultCount = await page.locator('[data-vacancy-results]').getAttribute('data-result-count');
    await search.fill('Business developer');
    await expect(page).toHaveURL(/zoek=Business(?:\+|%20)developer/, { timeout: 30_000 });
    await expect(page.getByText('Business developer externe sollicitatielink').first()).toBeVisible({ timeout: 30_000 });
    await expect(search).toBeFocused();
    expect(await page.evaluate(() => window.__smvDocumentMarker)).toBe(documentMarker);

    const disclosure = page.getByRole('button', { name: /Meer filters/ });
    await disclosure.click();
    await expect(disclosure).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('button', { name: /^Sector / })).toBeVisible();

    await page.getByRole('link', { name: 'Wis filters' }).first().click();
    await expect(page).toHaveURL(/\/vacatures$/);
    await expect(search).toHaveValue('');

    await page.goto('/vacatures?locatie=Utrecht&sector=saas&sort=az&page=2');
    const filteredResultCount = await page.locator('[data-vacancy-results]').getAttribute('data-result-count');
    await page.getByRole('link', { name: 'Wis filters' }).first().click();
    await expect(page).toHaveURL(/\/vacatures$/);
    await expect(page.locator('input[name="locatie"]')).toHaveValue('');
    await expect(page.locator('input[name="sector"]')).toHaveValue('');
    await page.goBack();
    await expect(page).toHaveURL(/locatie=Utrecht/);
    await expect(page.locator('[data-vacancy-results]')).toHaveAttribute('data-result-count', filteredResultCount);
    await page.goForward();
    await expect(page).toHaveURL(/\/vacatures$/);
    await expect(page.locator('[data-vacancy-results]')).toHaveAttribute('data-result-count', initialResultCount);

    await page.goto('/');
    const pageTwo = page.getByRole('link', { name: 'Go to page 2' });
    await expect(pageTwo).toBeVisible();
    await pageTwo.click();
    await expect(page).toHaveURL(/page=2/);
    await expect(page.getByRole('heading', { name: /vacatures/i }).first()).toBeVisible();
});

test('typed Vacancy category archives show public results and useful empty states', async ({ page }) => {
    await page.goto('/vacatures/sector/saas');
    await expect(page.getByRole('heading', { level: 1, name: 'SaaS vacatures' })).toBeVisible();
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();
    await page.goto('/vacatures/acceptance-vacancy-manual-internal');
    const discovery = page.getByRole('navigation', { name: 'Ontdek vergelijkbare vacatures' });
    await discovery.getByRole('link', { name: 'Meer vacatures in functiegebied: Sales', exact: true }).click();
    await expect(page).toHaveURL(/\/vacatures\/functiegebied\/sales$/);
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();

    await page.goto('/vacatures/sector/horeca');
    await expect(page.getByRole('heading', { level: 1, name: 'Horeca vacatures' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Geen vacatures gevonden' })).toBeVisible();
});

test('category overview exposes typed discovery links, breadcrumbs and sector Companies', async ({ page }) => {
    await page.goto('/vacatures/categorieen');
    await expect(page.getByRole('heading', { level: 1, name: 'Vacatures per categorie' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Sectoren' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Functiegebieden' })).toBeVisible();
    await expect(page.getByRole('link', { name: /SaaS/ }).first()).toHaveAttribute('href', /\/vacatures\/sector\/saas$/);

    await page.goto('/vacatures/sector/saas');
    await expect(page.getByRole('navigation', { name: 'Broodkruimelnavigatie' })).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Broodkruimelnavigatie' }).getByText('Categorieën')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Bedrijven in deze sector' })).toBeVisible();
    await expectNoHorizontalOverflow(page);

    await page.goto('/bedrijven/acceptance-company-complete');
    const companySector = page.getByRole('link', { name: /Bekijk vacatures in sector/ }).first();
    await expect(companySector).toBeVisible();
    await expect(companySector).toHaveAttribute('href', /\/vacatures\/sector\//);
});

test('Company profile transitions from the cover presentation to a readable scrolled header', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/bedrijven/acceptance-company-complete');
    const profile = page.locator('[x-ref="profileSentinel"]').locator('xpath=..');
    const profileHeader = profile.locator('header').first();
    const cover = profile.locator(':scope > div.sticky').first();
    const logo = profile.getByRole('img', { name: /Logo van Noorderlicht Sales Studio/ });
    const navigation = page.getByRole('navigation', { name: 'Hoofdnavigatie' });
    await expect(page.getByRole('heading', { level: 1, name: 'Noorderlicht Sales Studio' })).toBeVisible();
    await expect(cover).toBeVisible();
    await expect(cover.locator('.smv-hero-light')).toBeVisible();
    await expect(logo).toHaveClass(/object-cover/);
    await expect(profileHeader).toHaveClass(/-mt-28/);
    const [coverBox, logoBox, navigationBox] = await Promise.all([cover.boundingBox(), logo.boundingBox(), navigation.boundingBox()]);
    expect(coverBox).not.toBeNull();
    expect(logoBox).not.toBeNull();
    expect(navigationBox).not.toBeNull();
    expect(coverBox.y).toBeGreaterThanOrEqual(navigationBox.y + navigationBox.height - 1);
    expect(logoBox.y).toBeLessThan(coverBox.y + coverBox.height);
    expect(logoBox.y + logoBox.height).toBeGreaterThan(coverBox.y);
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await expect(profileHeader).toHaveClass(/-translate-y-4/);
    await expect(profileHeader).toHaveClass(/backdrop-blur-xl/);
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(profileHeader).toHaveClass(/bg-white\/80/);
    await expectNoHorizontalOverflow(page);
});

test('Company profile remains readable on mobile with reduced motion', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/bedrijven/acceptance-company-complete');

    const profile = page.locator('[x-ref="profileSentinel"]').locator('xpath=..');
    const profileHeader = profile.locator('header').first();
    const logo = profile.getByRole('img', { name: /Logo van Noorderlicht Sales Studio/ });

    await expect(profile.getByRole('heading', { level: 1, name: 'Noorderlicht Sales Studio' })).toBeVisible();
    await expect(logo).toBeVisible();
    await expect(profileHeader).toHaveCSS('transition-property', 'none');
    await expectNoHorizontalOverflow(page);
});

test('configured direct-contact links are accessible in contact, footer and hero', async ({ page }) => {
    await page.goto('/contact');
    const whatsapp = page.getByRole('link', { name: /WhatsApp/ });

    test.skip(await whatsapp.count() === 0, 'Configure SMV_WHATSAPP_URL, SMV_CALENDLY_URL and SMV_LINKEDIN_URL for this acceptance check.');

    await expect(whatsapp.first()).toHaveAttribute('href', /^https:\/\/(wa\.me|api\.whatsapp\.com)\//);
    await expect(page.getByRole('link', { name: /Plan een gesprek/ }).first()).toHaveAttribute('href', /^https:\/\/(?:[^/]+\.)?calendly\.com\//);
    await page.goto('/');
    await expect(page.getByRole('link', { name: /Contact via WhatsApp/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Volg SMV op LinkedIn/ })).toBeVisible();
});

for (const viewport of [
    { name: 'desktop', width: 1280, height: 900 },
    { name: 'mobile', width: 375, height: 800 },
]) {
    test(`homepage live search retains scroll and focus on ${viewport.name}`, async ({ page }) => {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.goto('/');

        const documentMarker = await page.evaluate(() => {
            window.__smvDocumentMarker = crypto.randomUUID();

            return window.__smvDocumentMarker;
        });

        const search = page.getByRole('searchbox', { name: 'Zoeken' });
        await search.scrollIntoViewIfNeeded();
        await search.evaluate((element) => window.scrollTo(0, element.getBoundingClientRect().top + window.scrollY - 120));
        const initialScroll = await page.evaluate(() => window.scrollY);
        const initialResultCount = await page.locator('[data-vacancy-results]').getAttribute('data-result-count');

        allowAbortedRequest(page, /\?zoek=.+&sort=aanbevolen/);
        await search.pressSequentially('Business developer', { delay: 60 });
        await expect(page).toHaveURL(/zoek=Business(?:\+|%20)developer/, { timeout: 30_000 });
        await expect(page.getByText('Business developer externe sollicitatielink').first()).toBeVisible({ timeout: 30_000 });
        await expect(search).toBeFocused();
        await expect(search).toHaveValue('Business developer');
        await expect.poll(async () => Math.abs((await page.evaluate(() => window.scrollY)) - initialScroll)).toBeLessThanOrEqual(8);
        expect(await page.evaluate(() => window.__smvDocumentMarker)).toBe(documentMarker);

        await page.getByRole('link', { name: 'Wis filters' }).first().click();
        await expect(page).toHaveURL(/\/$/);
        await expect(search).toHaveValue('');

        await search.fill('Accountmanager');
        await search.press('Enter');
        await expect(page).toHaveURL(/zoek=Accountmanager/, { timeout: 30_000 });
        await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible({ timeout: 30_000 });
        await expect(search).toBeFocused();
        await expect.poll(async () => Math.abs((await page.evaluate(() => window.scrollY)) - initialScroll)).toBeLessThanOrEqual(8);
        expect(await page.evaluate(() => window.__smvDocumentMarker)).toBe(documentMarker);

        if (viewport.name === 'desktop') {
            await page.goBack();
            await expect(search).toHaveValue('');
            await expect(page.locator('[data-vacancy-results]')).toHaveAttribute('data-result-count', initialResultCount);
            await expect(page.locator('[data-vacancy-results][aria-busy="true"]')).toHaveCount(0);
            await page.goForward();
            await expect(search).toHaveValue('Accountmanager');
            await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible({ timeout: 30_000 });
        }
    });
}

test('homepage filter chips update results, controls and history in the same document', async ({ page }) => {
    await page.goto('/?locatie=Utrecht&sort=az');
    await page.evaluate(() => { window.__smvFilterChipsDocument = true; });

    const search = page.getByRole('searchbox', { name: 'Zoeken' });
    const sort = page.locator('[data-vacancy-sort]');
    const location = page.locator('input[name="locatie"]');
    const chips = page.locator('[data-live-vacancy-filters]');
    const searches = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname === '/' && url.searchParams.has('zoek') && request.headers()['x-smv-search-results'] === '1') {
            searches.push(url.searchParams.get('zoek'));
        }
    });

    await expect(chips.getByRole('link', { name: /Locatie: Utrecht/ })).toBeVisible();
    await search.pressSequentially('Accountmanager', { delay: 50 });
    const searchChip = chips.getByRole('link', { name: /Zoeken: Accountmanager/ });
    await expect(searchChip).toBeVisible();
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();
    expect(searches).toEqual(['Accountmanager']);

    await searchChip.focus();
    await page.keyboard.press('Enter');
    await expect(searchChip).toHaveCount(0);
    await expect(search).toHaveValue('');
    await expect(location).toHaveValue('Utrecht');
    await expect(sort).toHaveValue('az');
    await expect(page.locator('#recente-vacatures')).toBeFocused();
    await expect(page).toHaveURL(/\/\?locatie=Utrecht&sort=az$/);

    const reset = chips.getByRole('link', { name: 'Wis filters', exact: true });
    await expect(reset).toHaveCount(1);
    await reset.click();
    await expect(page).toHaveURL(/\/$/);
    await expect(chips).toHaveCount(0);
    await expect(location).toHaveValue('');
    await expect(sort).toHaveValue('aanbevolen');

    await page.goBack();
    await expect(chips.getByRole('link', { name: /Locatie: Utrecht/ })).toBeVisible();
    await expect(location).toHaveValue('Utrecht');
    await expect(sort).toHaveValue('az');
    await page.goBack();
    await expect(searchChip).toBeVisible();
    await expect(search).toHaveValue('Accountmanager');
    await page.goForward();
    await expect(searchChip).toHaveCount(0);
    await page.goForward();
    await expect(chips).toHaveCount(0);
    expect(await page.evaluate(() => window.__smvFilterChipsDocument)).toBe(true);
});

test('a newer homepage search wins when an older response is delayed', async ({ page }) => {
    allowAbortedRequest(page, /\?zoek=Business(?:&|%26)sort=aanbevolen/);
    let releaseFirstRequest;
    let markFirstRequestHandled;
    const firstRequestGate = new Promise((resolve) => { releaseFirstRequest = resolve; });
    const firstRequestHandled = new Promise((resolve) => { markFirstRequestHandled = resolve; });

    await page.route('**/*', async (route) => {
        const url = new URL(route.request().url());

        if (url.pathname === '/' && url.searchParams.get('zoek') === 'Business') {
            await firstRequestGate;

            try {
                await route.continue();
            } catch {
                // The production AbortController is expected to cancel this stale request.
            } finally {
                markFirstRequestHandled();
            }

            return;
        }

        await route.continue();
    });

    await page.goto('/');
    const search = page.getByRole('searchbox', { name: 'Zoeken' });
    const firstRequest = page.waitForRequest((request) => {
        const url = new URL(request.url());

        return url.pathname === '/' && url.searchParams.get('zoek') === 'Business';
    });

    await search.fill('Business');
    await firstRequest;
    await search.fill('Accountmanager');
    await expect(page).toHaveURL(/zoek=Accountmanager/);
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();

    releaseFirstRequest();
    await firstRequestHandled;
    await expect(search).toHaveValue('Accountmanager');
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();
});

test('the active promotional Vacancy banner remains one in-place public result', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/vacatures');

    const banner = page.locator('[data-promotional-vacancy-banner]');
    await expect(banner).toHaveCount(1);
    await expect(banner.getByText('Accountmanager interne sollicitaties')).toBeVisible();
    await expect(banner.getByRole('link', { name: /Bekijk vacature/ })).toHaveAttribute('href', /\/vacatures\/acceptance-vacancy-manual-internal$/);
    await expect(banner.getByRole('button', { name: /Bewaar vacature/ })).toBeVisible();
    await expect.poll(() => banner.evaluate((element) => getComputedStyle(element).gridColumnStart)).toBe('1');
    await expect.poll(() => banner.evaluate((element) => getComputedStyle(element).gridColumnEnd)).toBe('-1');

    const documentMarker = await page.evaluate(() => {
        window.__smvDocumentMarker = crypto.randomUUID();

        return window.__smvDocumentMarker;
    });
    const search = page.getByRole('searchbox', { name: 'Zoeken' });
    await search.fill('Accountmanager');
    await expect(page).toHaveURL(/zoek=Accountmanager/, { timeout: 30_000 });
    await expect(page.locator('[data-promotional-vacancy-banner]')).toHaveCount(1);
    expect(await page.evaluate(() => window.__smvDocumentMarker)).toBe(documentMarker);

    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/vacatures');
    await expect(page.locator('[data-promotional-vacancy-banner]')).toHaveCount(1);
    await expectNoHorizontalOverflow(page);
});

test('Vacancy directory keeps the established header treatment and results alignment', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/vacatures');

    const heading = page.getByRole('heading', { level: 1, name: 'Vind jouw volgende vacature' });
    await expect(heading).toBeVisible();
    await expect(page.getByText('Ontdek actuele vacatures bij werkgevers die commercieel talent zoeken.')).toBeVisible();
    await expect(heading).toHaveCSS('color', await themeColor(page, '--color-gray-800'));
    await expect(page.locator('aside').first()).toBeVisible();
    await expect(page.locator('[data-vacancy-results]')).toBeVisible();
    await expectNoHorizontalOverflow(page);
});

test('vacancy and company detail routes expose their intended public content', async ({ page }) => {
    await page.goto('/vacatures/acceptance-vacancy-manual-internal');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Accountmanager interne sollicitaties');
    await expect(page.getByRole('link', { name: /Solliciteer nu/ }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: /Bewaar vacature/ }).first()).toBeVisible();

    await page.goto('/bedrijven/acceptance-company-minimal');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Kompas Growth Lab');
    await expect(page.getByRole('heading', { name: 'Vacatures bij dit bedrijf' })).toBeVisible();
});

test('internal application and contact forms confirm successful accessible submissions', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/vacatures/acceptance-vacancy-manual-internal/solliciteren');
    await expectNoHorizontalOverflow(page);

    await page.getByRole('textbox', { name: 'Naam', exact: true }).fill('Browser Sollicitant');
    await page.getByLabel('E-mailadres').fill('browser-application@smv-acceptance.test');
    await page.getByLabel('Motivatie').fill('Veilige fictieve motivatie voor de geïsoleerde browsersuite.');
    await page.getByRole('button', { name: 'Verstuur sollicitatie' }).click();
    await expect(page).toHaveURL(/\/solliciteren\/bedankt$/);
    await expect(page.getByRole('heading', { name: 'Bedankt voor je sollicitatie' })).toBeVisible();
    await expect(page.getByText('Accountmanager interne sollicitaties')).toBeVisible();

    await page.goto('/vacatures/acceptance-vacancy-manual-internal/solliciteren');
    await page.getByRole('button', { name: 'Verstuur sollicitatie' }).click();
    await expect(page.getByRole('textbox', { name: 'Naam', exact: true })).toBeFocused();
    await page.locator('form[action$="/solliciteren"]').evaluate(form => { form.noValidate = true; });
    await page.getByRole('button', { name: 'Verstuur sollicitatie' }).click();
    await expect(page.getByRole('alert')).toContainText('Controleer de gemarkeerde velden');
    await expect(page).toHaveURL(/\/solliciteren$/);

    await page.goto('/contact');
    await expectNoHorizontalOverflow(page);
    await page.getByRole('textbox', { name: 'Naam', exact: true }).fill('Browser Contact');
    await page.getByLabel('E-mailadres').fill('browser-contact@smv-acceptance.test');
    const purpose = page.getByRole('button', { name: /Onderwerp \/ reden van contact/ });
    await purpose.click();
    await page.getByRole('option', { name: 'Algemene vraag', exact: true }).click();
    await page.getByRole('textbox', { name: 'Bericht', exact: true }).fill('Dit is een veilige fictieve contactaanvraag voor de browsersuite.');
    await page.getByRole('button', { name: 'Bericht versturen' }).click();
    await expect(page.getByRole('dialog')).toContainText('Bericht verzonden');
    await expect(page.getByRole('dialog')).toContainText('zo spoedig mogelijk');
    await expectNoHorizontalOverflow(page);
});

test('eligible detail GET and external apply record analytics while HEAD does not', async ({ page }) => {
    const baseline = analyticsCounts();
    const head = await page.request.head('/vacatures/acceptance-vacancy-manual-external');
    expect(head.ok()).toBe(true);
    expect(analyticsCounts()).toEqual(baseline);

    await page.goto('/vacatures/acceptance-vacancy-manual-external');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Business developer externe sollicitatielink');
    expect(analyticsCounts()).toEqual({ ...baseline, views: baseline.views + 1 });

    const popupPromise = page.waitForEvent('popup');
    await page.getByRole('link', { name: /Solliciteer nu/ }).first().click();
    const popup = await popupPromise;
    await expect.poll(() => analyticsCounts()).toEqual({
        views: baseline.views + 1,
        clicks: baseline.clicks + 1,
    });
    await popup.close();
});

test('representative responsive viewports have reachable navigation and no horizontal overflow', async ({ page }) => {
    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: width < 768 ? 760 : 900 });
        await page.goto('/');
        await expectNoHorizontalOverflow(page);

        if (width < 1024) {
            const menu = page.getByRole('button', { name: 'Menu' });
            await menu.click();
            await expect(page.getByRole('navigation', { name: 'Mobiele hoofdnavigatie' })).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(menu).toBeFocused();
        }

        await page.goto('/vacatures/acceptance-vacancy-manual-internal');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('link', { name: /Solliciteer nu/ }).first()).toBeVisible();

        await page.goto('/vacatures');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('searchbox', { name: 'Zoeken' })).toBeVisible();

        await page.goto('/vacatures/acceptance-vacancy-manual-internal/solliciteren');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByLabel('Motivatie')).toBeVisible();
    }
});

test('vacancy listing controls and compact cards remain usable at representative widths', async ({ page }) => {
    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: width < 768 ? 760 : 900 });
        await page.goto('/vacatures');
        await expectNoHorizontalOverflow(page);

        const search = page.getByRole('searchbox', { name: 'Zoeken' });
        const city = page.getByRole('button', { name: /Plaats.*Alle plaatsen/ });
        const sort = page.getByLabel('Sorteren');
        const primaryLayout = await page.locator('[data-primary-vacancy-filters]').evaluate((element) => {
            const [searchField, cityField] = element.children;
            const searchRect = searchField.getBoundingClientRect();
            const cityRect = cityField.getBoundingClientRect();

            return { searchBottom: searchRect.bottom, cityTop: cityRect.top };
        });

        expect(primaryLayout.cityTop).toBeGreaterThan(primaryLayout.searchBottom);
        await expect(search).toBeVisible();
        await expect(city).toBeVisible();
        await expect(sort).toBeVisible();

        const cardWidths = await page.locator('[data-vacancy-card]').evaluateAll((cards) => cards.map((card) => card.getBoundingClientRect().width));
        expect(cardWidths.length).toBeGreaterThan(0);
        expect(Math.max(...cardWidths)).toBeLessThanOrEqual(width < 640 ? width - 24 : 306);

        const firstCompensation = page.locator('[data-compensation-summary]').first();
        await expect(firstCompensation).toContainText('€ 3.800 tot € 5.200 bruto per maand');
        await expect(firstCompensation).not.toContainText('–');

        await page.goto('/vacatures?zoek=Browser+pagination+fixture&sort=az');
        const basisNeutralCard = page.locator('[data-vacancy-card]').filter({ hasText: 'Browser pagination fixture 1' });
        await expect(basisNeutralCard.locator('[data-compensation-summary]')).toHaveText('Salaris: € 3.800 tot € 5.200 per maand');
        const periodUnknownCard = page.locator('[data-vacancy-card]').filter({ hasText: 'Browser pagination fixture 2' });
        await expect(periodUnknownCard.locator('[data-compensation-summary]')).toHaveText('Salaris: € 3.800 tot € 5.200');

        await page.goto('/vacatures');
        const featured = page.locator('[data-card-tier="featured"]').first();
        const bookmark = featured.locator('[data-vacancy-bookmark]');
        const badge = featured.getByText('Uitgelicht', { exact: true });
        const [bookmarkBox, badgeBox] = await Promise.all([bookmark.boundingBox(), badge.boundingBox()]);
        expect(bookmarkBox).not.toBeNull();
        expect(badgeBox).not.toBeNull();
        expect(badgeBox.x + badgeBox.width).toBeLessThanOrEqual(bookmarkBox.x);

        await page.getByRole('button', { name: /Meer filters/ }).click();
        const advancedLayout = await page.locator('[data-advanced-vacancy-filters]').evaluate((element) => ({
            columns: getComputedStyle(element).gridTemplateColumns.split(' ').length,
            containerWidth: element.parentElement?.parentElement?.getBoundingClientRect().width ?? 0,
        }));
        expect(advancedLayout.columns).toBe(advancedLayout.containerWidth >= 360 ? 2 : 1);
    }

    const documentMarker = await page.evaluate(() => {
        window.__smvDocumentMarker = crypto.randomUUID();

        return window.__smvDocumentMarker;
    });
    const search = page.getByRole('searchbox', { name: 'Zoeken' });
    const sort = page.getByLabel('Sorteren');
    await search.fill('Accountmanager');
    await expect(page).toHaveURL(/zoek=Accountmanager/, { timeout: 30_000 });
    await sort.focus();
    await sort.selectOption('az');
    await expect(page).toHaveURL(/zoek=Accountmanager.*sort=az|sort=az.*zoek=Accountmanager/, { timeout: 30_000 });
    await expect(page.getByLabel('Sorteren')).toBeFocused();
    await expect(page.getByLabel('Sorteren')).toHaveValue('az');
    expect(await page.evaluate(() => window.__smvDocumentMarker)).toBe(documentMarker);
});

test('keyboard focus, custom listbox and reduced motion remain operable', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/');

    const menu = page.getByRole('button', { name: 'Menu' });
    await menu.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('navigation', { name: 'Mobiele hoofdnavigatie' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(menu).toBeFocused();

    await page.goto('/vacature-plaatsen');
    await page.getByRole('article').filter({ hasText: 'Standaard' }).getByRole('button').click();
    await expect(page).toHaveURL(/\/inloggen|\/vacature-plaatsen\/account/);
});
