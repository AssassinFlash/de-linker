/**
 * The staged project brief's consumer chain (state-matrix family
 * project-brief, previously deferred to CU): the installer entry stages the
 * note, the configurator reads it back verbatim, the customer can edit and
 * re-stage it, URL-carried sizing hints stay proposals until one explicit
 * confirmation, and the staged brief survives refresh and language switch.
 *
 * English and German: every word the chain reads is the page's own, from the
 * shipped German catalog (no new copy). The language-switch test stays
 * English-rooted - it exercises the switch itself.
 */
/**
 * External dependencies
 */
import { expect, test, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { seedConsentCookies } from '../lib/consent';
import { instance, wp } from '../lib/instance';

type Lang = 'en' | 'de';

const NOTE = '8 kWp roof with battery, Munich, south-facing';

/** The chain's own words, each language's page as it ships. */
const WORDS = {
	en: {
		entry: '/for-installer/',
		configurator: '/solution-configurator/',
		noteLabel: 'Your project note',
		notUsed: 'This note is not used in the calculation.',
		save: 'Save',
		saved: 'Project note saved.',
		carried: 'Carried over',
		confirmed: 'Confirmed',
		threePhase: 'Three-phase',
		notNeeded: 'Not needed',
		details: 'Enter project details',
		compare: 'Compare systems',
		carryFailed: 'The project note could not be carried over.',
		useValues: 'Use these values',
		projectStep: 'Project & direction',
		fineTune: 'Fine-tune (optional)',
		energyTab: 'Energy profile & CSV',
		review: 'Review & send',
		report: 'Project report',
		siteSection: 'Site and project inputs',
		reportNote: 'Project note',
		saveProject: 'Save snapshot',
		savedState: 'Saved',
		useSaved: 'Use saved project',
		keptOpen:
			'This project was changed elsewhere. Choose which inputs to continue with.',
		projects: 'Projects',
		annualConsumption: 'Annual electricity use',
		address: 'Town or site',
	},
	de: {
		entry: '/de/fuer-installateur/',
		configurator: '/de/loesungskonfigurator/',
		noteLabel: 'Ihre Projektnotiz',
		notUsed: 'Diese Notiz fließt nicht in die Berechnung ein.',
		save: 'Speichern',
		saved: 'Projektnotiz gespeichert.',
		carried: 'Übernommen',
		confirmed: 'Bestätigt',
		threePhase: 'Dreiphasig',
		notNeeded: 'Nicht benötigt',
		details: 'Projektdaten eingeben',
		compare: 'Systeme vergleichen',
		carryFailed: 'Die Projektnotiz konnte nicht übernommen werden.',
		useValues: 'Angaben übernehmen',
		projectStep: 'Projekt & Richtung',
		fineTune: 'Verfeinern (optional)',
		energyTab: 'Lastprofil & CSV',
		review: 'Prüfen & anfragen',
		report: 'Projektbericht',
		siteSection: 'Standort und Projekteingaben',
		reportNote: 'Projektnotiz',
		saveProject: 'Projektstand speichern',
		savedState: 'Gespeichert',
		useSaved: 'Gespeicherten Stand verwenden',
		keptOpen:
			'Das Projekt wurde an anderer Stelle geändert. Wählen Sie den Stand, mit dem Sie weiterarbeiten möchten.',
		projects: 'Projekte',
		annualConsumption: 'Jährlicher Stromverbrauch',
		address: 'Ort oder Standort',
	},
} as const;

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

async function openSection(page: Page, lang: Lang, section: 'site' | 'energy') {
	const words = WORDS[lang];
	if (section === 'site') {
		await page
			.getByRole('button', { name: words.projectStep, exact: true })
			.click();
		await expect(page.locator('#sc-project')).toBeVisible();
	} else {
		await page
			.getByRole('button', { name: words.fineTune, exact: true })
			.click();
		await page
			.getByRole('button', { name: words.energyTab, exact: true })
			.click();
		await expect(page.locator('#sc-energy')).toBeVisible();
	}
}

async function createProject(page: Page, lang: Lang, title: string) {
	const words = WORDS[lang];
	await page.goto(instance().url + words.configurator);
	await page.locator('[name="project_start"]').selectOption('known');
	await page.locator('[name="project_name"]').fill(title);
	await page
		.getByRole('button', { name: words.details, exact: true })
		.click();
	await page.locator('[name="system_scope"]').selectOption('new_pv_storage');
	await page.locator('[name="grid_phase"]').selectOption('3');
	await page
		.getByRole('button', { name: words.compare, exact: true })
		.click();
	await expect(page).toHaveURL(/project=/, { timeout: 60_000 });
}

/** Stages a brief from the language's installer entry and returns its id from
 * the configurator URL (the URL never carries customer text). */
async function stageBrief(
	page: Page,
	lang: Lang,
	note: string
): Promise<string> {
	const words = WORDS[lang];
	await page.goto(instance().url + words.entry);
	const field = page.locator('#lki-hero-query');
	await expect(field).toBeVisible();
	await field.fill(note);
	await field.press('Enter');
	await expect(page).toHaveURL(
		new RegExp(`${words.configurator}\\?.*brief=[a-f0-9]{32}`),
		{ timeout: 30_000 }
	);
	const url = new URL(page.url());
	return url.searchParams.get('brief')!;
}

for (const lang of ['en', 'de'] as const) {
	const words = WORDS[lang];

	test(`${lang}: the staged note reads back verbatim, stays out of sizing and re-stages`, async ({
		page,
	}) => {
		await stageBrief(page, lang, NOTE);

		// Readback: the customer's own text arrives unedited, and the panel
		// says plainly that the note is not a calculation input.
		const note = page.getByRole('textbox', { name: words.noteLabel });
		await expect(note).toHaveValue(NOTE);
		await expect(page.locator('.sc-project-brief-start')).toContainText(
			words.notUsed
		);

		// Editing and saving re-stages the note; the acknowledgement is a
		// live status, not a page reload.
		const edited = NOTE + ', EV charging from 2027';
		await note.fill(edited);
		await page
			.getByRole('button', { name: words.save, exact: true })
			.click();
		await expect(
			page
				.getByRole('region', { name: words.noteLabel, exact: true })
				.getByRole('status')
		).toContainText(words.saved);

		// The scope boundary: without URL hints there is nothing to confirm,
		// so the single confirmation gesture stays absent.
		await expect(
			page.getByRole('button', { name: words.useValues })
		).toHaveCount(0);
	});

	test(`${lang}: URL sizing hints stay proposals until the single confirmation`, async ({
		page,
	}) => {
		const briefId = await stageBrief(page, lang, NOTE);
		await page.goto(
			instance().url +
				`${words.configurator}?brief=${briefId}&plz=81671&annual_kwh=8000&pv_kwp=10&phase=3&backup=none`
		);

		// Every carried value shows as carried over - proposals, not inputs.
		await expect(page.getByText(`81671 (${words.carried})`)).toBeVisible();
		await expect(
			page.getByText(`8000 kWh (${words.carried})`)
		).toBeVisible();
		await expect(page.getByText(`10 kWp (${words.carried})`)).toBeVisible();
		await expect(
			page.getByText(`${words.threePhase} (${words.carried})`)
		).toBeVisible();
		await expect(
			page.getByText(`${words.notNeeded} (${words.carried})`)
		).toBeVisible();

		// One gesture turns all of them into confirmed inputs at once.
		await page.getByRole('button', { name: words.useValues }).click();
		await expect(
			page.getByText(`81671 (${words.confirmed})`)
		).toBeVisible();
		await expect(
			page.getByText(`${words.threePhase} (${words.confirmed})`)
		).toBeVisible();
		await expect(
			page.getByRole('button', { name: words.useValues })
		).toHaveCount(0);
	});

	test(`${lang}: the note never sizes the project`, async ({ page }) => {
		const originalNote =
			'Please quote 99 kWp and 45000 kWh for our workshop in Munich';
		await stageBrief(page, lang, originalNote);
		await page
			.locator('select[name="system_scope"]')
			.selectOption('storage_only');
		await page.locator('[name="grid_phase"]').selectOption('3');

		// A free-text note is preserved, not parsed into numeric design inputs.
		await page
			.getByRole('button', { name: words.compare, exact: true })
			.click();
		await expect(page).toHaveURL(/project=/, { timeout: 60_000 });
		await openSection(page, lang, 'energy');
		await expect(
			page.locator('#sc-energy').getByLabel(words.annualConsumption)
		).toHaveValue('');
		await openSection(page, lang, 'site');
		await expect(
			page
				.locator('#sc-project')
				.getByLabel(words.address, { exact: true })
		).toHaveValue('');
		await page
			.getByRole('button', { name: words.review, exact: true })
			.click();
		await page
			.locator('summary')
			.filter({ hasText: new RegExp('^' + words.report + '$') })
			.click();
		const siteSection = page
			.getByRole('heading', { name: words.siteSection, exact: true })
			.locator('..');
		await expect(
			siteSection
				.getByText(words.reportNote, { exact: true })
				.locator('+ dd')
		).toHaveText(originalNote, { timeout: 60_000 });
	});

	test(`${lang}: a failed note save keeps the text and retries on its own`, async ({
		page,
	}) => {
		await stageBrief(page, lang, NOTE);
		const note = page.getByRole('textbox', { name: words.noteLabel });
		const edited = NOTE + ', EV charging from 2027';
		await note.fill(edited);

		// The staging endpoint fails: the panel says so, keeps the
		// customer's text untouched and never claims success.
		await page.route('**/rpc/sources/project-brief/stage', (route) =>
			route.abort()
		);
		await page
			.getByRole('button', { name: words.save, exact: true })
			.click();
		await expect(
			page.locator('.sc-project-brief-start .sc-notice')
		).toContainText(words.carryFailed);
		await expect(note).toHaveValue(edited);

		// The retry is note-only: the same gesture stages the kept text once
		// the endpoint answers again.
		await page.unroute('**/rpc/sources/project-brief/stage');
		await page
			.getByRole('button', { name: words.save, exact: true })
			.click();
		await expect(
			page
				.getByRole('region', { name: words.noteLabel, exact: true })
				.getByRole('status')
		).toContainText(words.saved);
	});

	test(`${lang}: two projects keep revisions apart and a concurrent save conflicts visibly`, async ({
		context,
	}) => {
		const create = async (title: string) => {
			const p = await context.newPage();
			await createProject(p, lang, title);
			await openSection(p, lang, 'site');
			return p;
		};

		// Two projects coexist for one customer session.
		const first = await create('Revision conflict e2e');
		const second = await create('Second project in parallel');
		await expect(second.locator('body')).toContainText('Second project');
		await second.close();

		// The same project opened in a second tab saves a new revision
		// first.
		const other = await context.newPage();
		await other.goto(first.url());
		const address = other
			.locator('#sc-project')
			.getByLabel(words.address, { exact: true });
		await address.fill('Triftstrasse 15');
		await other.getByRole('button', { name: words.saveProject }).click();
		await expect(
			other.locator('.sc-project-heading').getByRole('status')
		).toContainText(words.savedState, { timeout: 30_000 });

		// The stale tab edits the same field and saves into a conflict: the
		// revision it knew is gone, its change is kept alongside it.
		const stale = first
			.locator('#sc-project')
			.getByLabel(words.address, { exact: true });
		await stale.fill('Triftstrasse 25');
		await first.getByRole('button', { name: words.saveProject }).click();
		await expect(
			first.getByText(words.keptOpen, { exact: true })
		).toBeVisible({ timeout: 30_000 });

		// Returning to the saved revision is one explicit gesture.
		await first.getByRole('button', { name: words.useSaved }).click();
		await expect(
			first.getByText(words.keptOpen, { exact: true })
		).toBeHidden({ timeout: 30_000 });
		await expect(stale).toHaveValue('Triftstrasse 15');
		await other.close();
	});

	test(`${lang}: a guest project transfers to the account that signs in`, async ({
		page,
	}) => {
		// An approved account exists to receive the guest's project.
		const stamp = `${Date.now()}`.slice(-9);
		const login = `e2e-brief-claim-${stamp}`;
		const password = 'e2e-Account-2026!';
		const userId = wp([
			'user',
			'create',
			login,
			`${login}@example.test`,
			'--role=customer',
			`--user_pass=${password}`,
			'--porcelain',
		]).trim();
		if (!/^\d+$/.test(userId)) {
			throw new Error(`user create failed: ${userId}`);
		}
		wp([
			'user',
			'meta',
			'update',
			userId,
			'linker_approval_status',
			'approved',
		]);

		// Create in the guest browser and use its real account links. Jumping back to
		// a saved URL would hide a lost project after the account form.
		const title = 'Guest ' + stamp;
		const mobile = lang === 'de';
		await page.emulateMedia({ reducedMotion: 'reduce' });
		await page.setViewportSize({
			width: mobile ? 390 : 1440,
			height: mobile ? 844 : 930,
		});
		await page.goto(instance().url + words.configurator);
		const planner = page.locator('[data-linker-planner]');
		await planner
			.getByRole('button', { name: words.details, exact: true })
			.click();
		await planner.locator('[name=project_title]').fill(title);
		await planner.locator('[name=country]').selectOption('DE');
		await planner.locator('[name=location_label]').fill('Berlin');
		await planner
			.locator('[name=system_scope]')
			.selectOption('storage_only');
		await planner
			.getByRole('button', { name: words.compare, exact: true })
			.click();
		await expect(page).toHaveURL(/[?&]project=[a-f0-9]{32}/, {
			timeout: 60000,
		});
		const id = new URL(page.url()).searchParams.get('project');
		const target = instance().url + words.configurator + '?project=' + id;
		await expect(
			planner.getByRole('heading', { name: title, exact: true, level: 1 })
		).toBeVisible();
		await expect(
			planner
				.getByRole('button', {
					name: mobile ? 'Auswählen' : 'Select',
					exact: true,
				})
				.first()
		).toBeVisible();
		const header = page.locator('#tv-header-v2');
		await header
			.locator(mobile ? '#tv-mobile-toggle' : '.tv-b2b-acct-btn')
			.click();
		const signin = header.locator(
			mobile
				? 'a.tv-b2b-mobile-portal-link:visible'
				: '.tv-b2b-acct-menu a.tv-b2b-acct-link:visible'
		);
		for (const link of [
			signin,
			header.locator('a.linker-create-account:visible'),
		]) {
			await expect(link).toBeVisible();
			const entry = new URL(
				(await link.getAttribute('href'))!,
				page.url()
			);
			expect(entry.searchParams.get('redirect_to')).toBe(target);
		}
		await signin.click();
		await page.fill('#username', login);
		await page.fill('#password', password);
		await page.locator('button[name="login"]').click();
		await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);
		await expect(page).toHaveURL(target);
		await expect(
			page.getByRole('heading', {
				name: title,
				exact: true,
				level: 1,
			})
		).toBeVisible({ timeout: 60_000 });
		await openSection(page, lang, 'site');
		await page
			.locator('.sc-project-heading')
			.getByRole('button', { name: words.projects, exact: true })
			.click();
		await expect(
			page
				.getByRole('listitem')
				.getByRole('heading', { name: title, exact: true })
		).toBeVisible({ timeout: 30_000 });
	});
}

test('the staged brief survives refresh and the language switch (English root)', async ({
	page,
}) => {
	const briefId = await stageBrief(page, 'en', NOTE);
	const edited = NOTE + ', EV charging from 2027';
	await page.getByRole('textbox', { name: WORDS.en.noteLabel }).fill(edited);
	await page
		.getByRole('button', { name: WORDS.en.save, exact: true })
		.click();
	await expect(
		page
			.getByRole('region', { name: WORDS.en.noteLabel, exact: true })
			.getByRole('status')
	).toContainText(WORDS.en.saved);

	// A cold reload re-reads the staged source by its id: the edited note,
	// not the original entry text, comes back.
	await page.reload();
	await expect(
		page.getByRole('textbox', { name: WORDS.en.noteLabel })
	).toHaveValue(edited);

	// The language switch carries the same brief id to the German
	// configurator; customer text and the entry link follow.
	await page.getByRole('link', { name: 'DE', exact: true }).click();
	await expect(page).toHaveURL(
		/de\/loesungskonfigurator\/\?.*brief=[a-f0-9]{32}/,
		{ timeout: 30_000 }
	);
	const germanNote = page.locator('.sc-project-brief-start textarea');
	await expect(germanNote).toHaveValue(edited);
	await expect(
		page.locator('.sc-project-brief-start a', {
			hasText: 'Zurück zur Eingabe',
		})
	).toHaveAttribute('href', /\/de\/fuer-installateur\/$/);
});
