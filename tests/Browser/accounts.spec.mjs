import { expect, test } from 'playwright/test';
import {
    authLink,
    assertBrowserRuntime,
    expectNoHorizontalOverflow,
    guardBrowserRuntime,
    publicLogin,
    themeColor,
} from './support/browser.mjs';

test.beforeEach(async ({ page }) => guardBrowserRuntime(page));
test.afterEach(async ({ page }) => assertBrowserRuntime(page));

async function openVacancyPlacementEditor(page) {
    await publicLogin(page, 'employer@smv-acceptance.test');
    await page.goto('/vacature-plaatsen');
    await page.getByRole('article').filter({ hasText: 'Standaard' }).getByRole('button').click();
    await expect(page).toHaveURL(/\/vacature-plaatsen\/vacature$/);

    const company = page.getByRole('button', { name: /Bedrijf/ });
    await company.focus();
    await page.keyboard.press('Enter');
    await expect(company).toHaveAttribute('aria-expanded', 'true');
    const companyOption = page.getByRole('option', { name: 'Noorderlicht Sales Studio' });
    await companyOption.focus();
    await page.keyboard.press('Enter');
    await expect(company).toContainText('Noorderlicht Sales Studio');
}

async function chooseSharedSelect(page, label, option) {
    const trigger = page.getByRole('button', { name: new RegExp(label) });
    await trigger.click();
    await page.getByRole('option', { name: option, exact: true }).click();
}

test('unauthenticated account and save actions return to public login', async ({ page }) => {
    await page.goto('/account');
    await expect(page).toHaveURL(/\/inloggen/);

    await page.goto('/vacatures/acceptance-vacancy-placement-superior-active');
    await page.getByRole('button', { name: 'Bewaar vacature' }).first().click();
    await expect(page).toHaveURL(/\/inloggen/);
    await expect(page.getByRole('heading', { name: 'Inloggen' })).toBeVisible();
});

test('candidate registration creates a non-staff account with non-blocking verification guidance', async ({ page }) => {
    await page.goto('/registreren/werkzoekende');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Account aanmaken als werkzoekende');
    await page.getByLabel('Naam').fill('Browser Kandidaat');
    await page.getByLabel('E-mailadres').fill('browser-candidate@smv-acceptance.test');
    await page.locator('input[name="password"]').fill('browser1234');
    await page.locator('input[name="password_confirmation"]').fill('browser1234');
    await page.getByRole('button', { name: 'Account aanmaken' }).click();

    await expect(page).toHaveURL(/\/account$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Browser Kandidaat');
    await expect(page.getByRole('heading', { name: 'Mijn overzicht' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Bevestig uw e-mailadres' })).toBeVisible();

    const response = await page.goto('/dashboard');
    expect(response?.status()).toBe(403);
});

test('unverified candidate can verify and complete password recovery through isolated links', async ({ page }) => {
    const email = 'unverified_candidate@smv-acceptance.test';
    await publicLogin(page, email);
    await page.getByRole('link', { name: 'Verificatiemail beheren' }).click();
    await expect(page.getByRole('heading', { name: 'E-mailadres bevestigen' })).toBeVisible();
    await page.getByRole('button', { name: 'Nieuwe verificatiemail versturen' }).click();
    await expect(page.getByRole('status')).toContainText('nieuwe verificatiemail');

    await page.goto(authLink('verification', email));
    await expect(page).toHaveURL(/\/account$/);
    await expect(page.getByText('Uw e-mailadres is bevestigd. Bedankt!')).toBeVisible();

    await page.locator('[data-public-account-control] > button').click();
    await page.getByRole('button', { name: 'Uitloggen' }).click();
    await publicLogin(page, email);
    await expect(page.getByRole('heading', { name: 'Bevestig uw e-mailadres' })).toHaveCount(0);
    await page.locator('[data-public-account-control] > button').click();
    await page.getByRole('button', { name: 'Uitloggen' }).click();
    await page.goto('/wachtwoord-vergeten');
    await page.getByLabel('E-mailadres').fill(email);
    await page.getByRole('button', { name: 'Herstel-link aanvragen' }).click();
    await expect(page.getByRole('status')).toContainText('Als dit e-mailadres bij ons bekend is');

    await page.goto(authLink('password-reset', email));
    const resetPassword = page.locator('input[name="password"]');
    const resetToggle = resetPassword.locator('xpath=..').getByRole('button');
    await expect(resetPassword).toHaveAttribute('type', 'password');
    await resetToggle.click();
    await expect(resetPassword).toHaveAttribute('type', 'text');
    await resetToggle.click();
    await expect(resetPassword).toHaveAttribute('type', 'password');
    await resetPassword.fill('BrowserNieuw123');
    await page.getByLabel('Nieuw wachtwoord bevestigen').fill('BrowserNieuw123');
    await page.getByRole('button', { name: 'Wachtwoord wijzigen' }).click();
    await expect(page).toHaveURL(/\/inloggen$/);
    await expect(page.getByRole('status')).toContainText('Uw wachtwoord is gewijzigd');
    await page.getByLabel('E-mailadres').fill(email);
    await page.locator('input[name="password"]').fill('BrowserNieuw123');
    await page.getByRole('button', { name: 'Inloggen' }).click();
    await expect(page).toHaveURL(/\/account$/);
});

test('employer compensation preview rejects invalid ranges without a server round-trip', async ({ page }) => {
    await openVacancyPlacementEditor(page);
    await chooseSharedSelect(page, 'Type vergoeding', 'Bruto maandsalaris');
    await page.getByLabel('Minimum (€)').fill('5000');
    await page.getByLabel('Maximum (€)').fill('4000');
    await expect(page.getByText('Het maximum moet gelijk zijn aan of hoger zijn dan het minimum')).toBeVisible();
    await page.getByLabel('Maximum (€)').fill('');
    await expect(page.getByText('Vanaf € 5.000 bruto per maand')).toBeVisible();
});

test('expired authentication links fail closed without changing account access', async ({ page }) => {
    const email = 'unverified_employer@smv-acceptance.test';
    await publicLogin(page, email);
    const verificationResponse = await page.goto(authLink('verification-expired', email));
    expect(verificationResponse?.status()).toBe(403);

    await page.context().clearCookies();
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('/wachtwoord-vergeten');
    await expectNoHorizontalOverflow(page);
    await page.getByLabel('E-mailadres').fill('onbekend@smv-acceptance.test');
    await page.getByLabel('E-mailadres').press('Enter');
    await expect(page.getByRole('status')).toContainText('Als dit e-mailadres bij ons bekend is');

    await page.goto(authLink('password-reset-expired', email));
    await expectNoHorizontalOverflow(page);
    await page.locator('input[name="password"]').fill('MagNietWijzigen123');
    await page.getByLabel('Nieuw wachtwoord bevestigen').fill('MagNietWijzigen123');
    await page.getByRole('button', { name: 'Wachtwoord wijzigen' }).click();
    await expect(page.getByText('Deze herstel-link is ongeldig of verlopen.')).toBeVisible();
});

test('candidate can save fixtures and inspect the internal application journey', async ({ page }) => {
    await publicLogin(page, 'candidate@smv-acceptance.test');
    await expect(page.getByRole('heading', { name: 'Mijn overzicht' })).toBeVisible();

    await page.goto('/vacatures/acceptance-vacancy-placement-superior-active');
    const saveVacancy = page
        .locator('form[action*="/vacatures/acceptance-vacancy-placement-superior-active/bewaren"]')
        .getByRole('button');
    await saveVacancy.click();
    await expect(saveVacancy).toHaveAttribute('aria-pressed', 'true');
    await page.goto('/account/bewaarde-vacatures');
    await expect(page.getByText('Actieve betaalde Superior-plaatsing').first()).toBeVisible();

    await page.goto('/bedrijven');
    const companyCard = page.getByRole('article').filter({ hasText: 'Kompas Growth Lab' });
    const saveCompany = companyCard.locator('button[data-saved]');
    await expect(saveCompany).toHaveAccessibleName('Bewaar bedrijf');
    await saveCompany.click();
    await expect(saveCompany).toHaveAttribute('aria-pressed', 'true');
    await page.goto('/account/bewaarde-bedrijven');
    await expect(page.getByText('Kompas Growth Lab').first()).toBeVisible();

    await page.goto('/vacatures/acceptance-vacancy-manual-internal/solliciteren');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Accountmanager interne sollicitaties');
    await expect(page.getByLabel('Naam')).toBeVisible();
    await expect(page.getByLabel('Motivatie')).toBeVisible();

    await page.goto('/account/sollicitaties');
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();
    await expect(page.getByText('In behandeling').first()).toBeVisible();
});

test('dual-context user keeps candidate and employer functions without staff access', async ({ page }) => {
    await publicLogin(page, 'dual@smv-acceptance.test');
    await expect(page.getByRole('heading', { name: 'Werkgeversoverzicht' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Ook in dit account' })).toBeVisible();
    await expect(page.getByText('Dubbelrol Growth Partners').first()).toBeVisible();

    await page.goto('/account/sollicitaties');
    await expect(page.getByText('Accountmanager interne sollicitaties').first()).toBeVisible();

    await page.goto('/account/bestellingen');
    await expect(page.getByText('SMV-ACCEPTANCE-PAID')).toHaveCount(0);
    await page.goto('/account/plaatsingsrechten');
    await expect(page.getByText('SMV-ACCEPTANCE-CREDIT-SUPERIOR')).toHaveCount(0);

    const response = await page.goto('/dashboard');
    expect(response?.status()).toBe(403);
});

test('the rich-text toolbar reports active formatting with visible selected styling', async ({ page }) => {
    await openVacancyPlacementEditor(page);

    const editor = page.locator('[data-rich-text-editor]');
    const bold = page.getByRole('button', { name: 'Vet' });
    const unorderedList = page.getByRole('button', { name: 'Opsomming' });
    await editor.fill('Actieve opmaakcontrole');
    await editor.press('Control+A');
    await bold.click();
    await page.mouse.move(0, 0);
    await expect(bold).toHaveAttribute('aria-pressed', 'true');
    await expect(bold).toHaveCSS('background-color', await themeColor(page, '--color-blue-700'));
    const italic = page.getByRole('button', { name: 'Cursief' });
    await italic.click();
    await page.mouse.move(0, 0);
    await expect(italic).toHaveAttribute('aria-pressed', 'true');
    await expect(italic).toHaveCSS('background-color', await themeColor(page, '--color-blue-700'));
    await unorderedList.click();
    await page.mouse.move(0, 0);
    await expect(unorderedList).toHaveAttribute('aria-pressed', 'true');
    await expect(unorderedList).toHaveCSS('background-color', await themeColor(page, '--color-blue-700'));
    const orderedList = page.getByRole('button', { name: 'Genummerde lijst' });
    await orderedList.click();
    await page.mouse.move(0, 0);
    await expect(orderedList).toHaveAttribute('aria-pressed', 'true');
    await expect(orderedList).toHaveCSS('background-color', await themeColor(page, '--color-blue-700'));
    await editor.press('Control+A');
    const textStyle = page.getByLabel('Tekststijl');
    await textStyle.selectOption('h2');
    await expect(textStyle).toHaveValue('h2');
    await expect(textStyle).toHaveCSS('background-color', await themeColor(page, '--color-blue-50'));
});

test('employer can inspect commerce states and create a safe local draft', async ({ page }) => {
    await publicLogin(page, 'employer@smv-acceptance.test');
    await expect(page.getByRole('heading', { name: 'Werkgeversoverzicht' })).toBeVisible();
    await expect(page.getByText('Beschikbare credits').first()).toBeVisible();

    await page.goto('/account/bestellingen');
    await expect(page.getByRole('heading', { level: 1 })).toContainText(/bestellingen/i);
    await expect(page.getByText('SMV-ACCEPTANCE-PAID').first()).toBeVisible();
    await expect(page.getByText(/Betaald/).first()).toBeVisible();

    await page.goto('/vacature-plaatsen');
    await page.getByRole('article').filter({ hasText: 'Standaard' }).getByRole('button').click();
    await expect(page).toHaveURL(/\/vacature-plaatsen\/vacature$/);

    const company = page.getByRole('button', { name: /Bedrijf/ });
    await company.focus();
    await page.keyboard.press('Enter');
    await expect(company).toHaveAttribute('aria-expanded', 'true');
    const companyOption = page.getByRole('option', { name: 'Noorderlicht Sales Studio' });
    await companyOption.focus();
    await page.keyboard.press('Enter');
    await expect(company).toContainText('Noorderlicht Sales Studio');
    await page.getByLabel('Functietitel').fill('Browser smoke conceptvacature');
    const editor = page.locator('[data-rich-text-editor]');
    await editor.fill('Veilige fictieve browseromschrijving voor de lokale acceptatiesuite.');
    await page.locator('input#location').fill('Utrecht');

    await chooseSharedSelect(page, 'Type vergoeding', 'Bruto uurloon');
    await page.getByLabel('Minimum (€)').fill('18');
    await page.getByLabel('Maximum (€)').fill('24');
    await expect(page.getByText('€ 18 – € 24 bruto per uur')).toBeVisible();

    await chooseSharedSelect(page, 'Type vergoeding', 'Freelance / ZZP-uurtarief');
    await page.getByLabel('Minimum (€)').fill('65');
    await page.getByLabel('Maximum (€)').fill('95');
    await expect(page.getByText('€ 65 – € 95 per uur (ZZP)')).toBeVisible();

    await chooseSharedSelect(page, 'Type vergoeding', 'Bruto maandsalaris');
    await page.getByLabel('Minimum (€)').fill('2800');
    await page.getByLabel('Maximum (€)').fill('3500');
    await chooseSharedSelect(page, 'Het maandbedrag geldt voor', 'Bruto fulltime-equivalent (FTE)');
    await expect(page.getByText('€ 2.800 – € 3.500 bruto per maand')).toBeVisible();

    const mode = page.getByLabel('Sollicitatiemethode');
    await mode.selectOption('email');
    await expect(page.getByLabel('Sollicitatie-e-mailadres')).toBeVisible();
    await mode.selectOption('external');
    await expect(page.getByLabel('Externe sollicitatielink')).toBeVisible();
    await mode.selectOption('internal');
    await expect(page.getByText('bestaande beveiligde sollicitatieformulier')).toBeVisible();

    await page.getByRole('button', { name: /Opslaan en voorbeeld/ }).click();
    await expect(page).toHaveURL(/\/vacature-plaatsen\/vacature\/browser-smoke-conceptvacature\/voorbeeld$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Browser smoke conceptvacature');
    await expect(page.getByText(/€2\.800.*€3\.500 bruto per maand/)).toBeVisible();

    await page.getByRole('link', { name: 'Gegevens bewerken' }).click();
    await expect(page.getByRole('button', { name: /Type vergoeding.*Bruto maandsalaris/ })).toBeVisible();
    await expect(page.getByLabel('Minimum (€)')).toHaveValue('2800');
    await expect(page.getByLabel('Maximum (€)')).toHaveValue('3500');

    await page.goto('/account/plaatsingsrechten');
    await expect(page.getByRole('heading', { level: 1 })).toContainText(/credits/i);
    await expect(page.getByText(/beschikbaar/i).first()).toBeVisible();
    await expect(page.getByText(/toegewezen/i).first()).toBeVisible();
    await expect(page.getByText(/actief/i).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Credit gebruiken' }).first()).toBeVisible();

    await page.goto('/account/vacatures');
    await expect(page.getByText('Browser smoke conceptvacature').first()).toBeVisible();
    await expect(page.getByText(/Concept/).first()).toBeVisible();
});

test('employer submission remains in moderation and published Vacancy has a public destination', async ({ page }) => {
    await openVacancyPlacementEditor(page);
    await page.getByLabel('Functietitel').fill('Browser lifecycle notificatievacature');
    await page.locator('[data-rich-text-editor]').fill('Fictieve vacaturetekst voor de gecontroleerde indienings- en publicatieflow.');
    await page.locator('input#location').fill('Utrecht');
    await page.getByLabel('Sollicitatiemethode').selectOption('internal');
    await page.getByRole('button', { name: /Opslaan en voorbeeld/ }).click();

    await expect(page).toHaveURL(/\/vacature-plaatsen\/vacature\/browser-lifecycle-notificatievacature\/voorbeeld$/);
    const credit = page.getByLabel('Beschikbare credit');
    if (await credit.count()) {
        await credit.selectOption({ index: 1 });
    }
    await page.getByRole('button', { name: /Indienen voor controle/ }).click();

    if (await page.getByRole('heading', { name: 'Uw vacature is veilig ingediend' }).count()) {
        await expect(page.getByText('staat nu in afwachting')).toBeVisible();
    } else {
        await expect(page).toHaveURL(/\/account\/bestellingen\//);
        await expect(page.getByText(/gekoppelde vacature blijft in beoordeling/i)).toBeVisible();
    }

    await page.goto('/account/vacatures');
    const submitted = page.getByText('Browser lifecycle notificatievacature').first();
    await expect(submitted).toBeVisible();
    await expect(submitted.locator('xpath=ancestor::article[1]')).toContainText('In afwachting');

    await page.goto('/vacatures/acceptance-vacancy-placement-superior-active');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Actieve betaalde Superior-plaatsing');
    await expect(page).toHaveURL(/\/vacatures\/acceptance-vacancy-placement-superior-active$/);
});

test('the shared dropdown has an expanded border, keyboard selection and Escape restoration', async ({ page }) => {
    await page.goto('/contact');

    const trigger = page.getByRole('button', { name: /Onderwerp \/ reden van contact/ });
    await trigger.focus();
    await page.keyboard.press('ArrowDown');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(trigger).toHaveCSS('border-top-color', await themeColor(page, '--color-blue-600'));

    const options = page.getByRole('listbox', { name: 'Onderwerp / reden van contact' });
    await expect(options).toBeVisible();
    await expect(options).toHaveCSS('border-top-color', await themeColor(page, '--color-slate-300'));
    await page.keyboard.press('Escape');
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(trigger).toBeFocused();
});

test('employer dashboard remains usable at representative account widths', async ({ page }) => {
    await publicLogin(page, 'employer@smv-acceptance.test');

    for (const width of [320, 375, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/account');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('heading', { name: 'Werkgeversoverzicht' })).toBeVisible();

        await page.goto('/account/plaatsingsrechten');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('heading', { level: 1 })).toContainText(/credits/i);

        await page.goto('/account/bestellingen');
        await expectNoHorizontalOverflow(page);
        await expect(page.getByRole('heading', { level: 1 })).toContainText(/bestellingen/i);
    }
});
