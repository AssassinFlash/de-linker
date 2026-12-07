/**
 * Photos and PDFs in the Genie dock (#236, docs/specs/13-genie.md "附件与铭牌"),
 * through the real proxy, the real service and deepseek-flash, EN and DE at
 * 1440 and 390:
 *
 * - opened for a nameplate photo (the home preview card's suggestion), the dock
 *   offers the picker;
 * - a nameplate of one of our models: the card, its product, and the
 *   confirmation sending a message that names the model;
 * - a nameplate whose model cannot be read: another photo or the model typed;
 * - a datasheet PDF and a question about it, answered from the reading;
 * - a file Genie does not read is refused before it is sent.
 *
 * With LINKER_E2E_SHOTS set, every state is saved as a screenshot
 * (docs/acceptance/2026-10-18/236/).
 */

/**
 * External dependencies
 */
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { instance, REPO_ROOT, wp } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';

type Lang = 'en' | 'de';

const HOME: Record<Lang, string> = { en: '/', de: '/de/' };
const SHOTS = process.env.LINKER_E2E_SHOTS ?? '';
const PHOTOS = join(REPO_ROOT, 'services/genie/eval/attachments/photos');
/** The research's synthetic label of a model we carry (SAJ H2-10K-T3). */
const EXACT = join(
	REPO_ROOT,
	'docs/research/2026-10-17-deepseek-flash-vision/raw/nameplate-probe.png'
);
const DATASHEET =
	process.env.LINKER_E2E_DATASHEET ??
	join(
		process.env.HOME ?? '',
		'de-linker-data/20261105-1208/uploads/2026/09/H2-10-30K-T2T3-datasheet-EN-BEU.pdf'
	);

const WORDS: Record<
	Lang,
	{
		choose: string;
		inRange: RegExp;
		works: string;
		typeModel: string;
		unreadable: string;
		outOfRange: string;
		refused: string;
		question: string;
		sent: RegExp;
	}
> = {
	en: {
		choose: 'Choose a photo',
		inRange: /In our range: SAJ H2-10K-T3\. Is this your device\?/,
		works: 'Yes, what works with it?',
		typeModel: 'Type the model',
		unreadable: 'The model could not be read.',
		outOfRange: 'outside our current product range',
		refused:
			'This file type cannot be sent. Genie reads photos (JPEG, PNG, WebP or HEIC), PDFs and parts lists (CSV or .xlsx).',
		question:
			'What is the maximum PV array power of the H2-10K-T3 in this datasheet?',
		sent: /Yes, it's the SAJ H2-10K-T3\. What works with it\?/,
	},
	de: {
		choose: 'Foto auswählen',
		inRange: /In unserem Sortiment: SAJ H2-10K-T3\. Ist das Ihr Gerät\?/,
		works: 'Ja, was passt dazu?',
		typeModel: 'Modell eingeben',
		unreadable: 'Das Modell konnte nicht gelesen werden.',
		outOfRange: 'nicht zu unserem Produktangebot',
		refused:
			'Dieser Dateityp kann nicht gesendet werden. Genie liest Fotos (JPEG, PNG, WebP oder HEIC), PDFs und Teilelisten (CSV oder .xlsx).',
		question:
			'Welche maximale PV-Leistung hat der H2-10K-T3 laut diesem Datenblatt?',
		sent: /Ja, es ist das Modell SAJ H2-10K-T3\. Was passt dazu\?/,
	},
};

async function shot(page: Page, name: string): Promise<void> {
	if (!SHOTS) {
		return;
	}
	mkdirSync(SHOTS, { recursive: true });
	await page.screenshot({
		path: join(SHOTS, `${name}.png`),
		animations: 'disabled',
	});
}

/**
 * Opens the dock the way a visitor does: on the desktop, by the home preview
 * card's nameplate suggestion (#236's fourth suggestion); on a phone the design
 * has no card (genie-preview.spec: "only a mark on the Genie button"), so the
 * dock opens as it does after the mark's click.
 */
async function arriveForPhoto(
	page: Page,
	lang: Lang,
	tag: string
): Promise<void> {
	const desktop = (page.viewportSize()?.width ?? 0) >= 1024;
	if (desktop) {
		// The card's 8-second wait runs on the page's own clock, as in
		// genie-preview.spec; the model's real time starts when it is clicked.
		await page.clock.install({ time: new Date('2026-10-18T09:00:00Z') });
	}
	await page.goto(instance().url + HOME[lang]);
	if (desktop) {
		await page.evaluate(() => document.fonts.ready);
		await page.evaluate(() =>
			window.scrollTo(0, document.body.scrollHeight)
		);
		await page.clock.runFor(8_500);
		const card = page.locator('[data-linker-genie-peek]');
		const suggestion = page.locator('[data-linker-genie-peek-attach]');
		await expect(
			card,
			'the home card with its fourth suggestion'
		).toBeVisible();
		await expect(suggestion).toBeVisible();
		await shot(page, `${tag}-0-card`);
		await page.clock.resume();
		await suggestion.click();
		await expect(card).toBeHidden();
	} else {
		await page.evaluate(() =>
			window.dispatchEvent(
				new CustomEvent('linker-genie-ask', {
					detail: { attach: true },
				})
			)
		);
	}
	await expect(page.locator('.linker-genie-app__composer')).toBeVisible({
		timeout: 30_000,
	});
}

/** Sends the composer and waits for the answer (its vote buttons). */
async function send(page: Page): Promise<void> {
	const votes = page.locator('.linker-genie-app__votes');
	const before = await votes.count();
	await expect(page.locator('.linker-genie-app__send')).toBeEnabled({
		timeout: 15_000,
	});
	await page.locator('.linker-genie-app__send').click();
	await expect
		.poll(async () => votes.count(), { timeout: 120_000 })
		.toBeGreaterThan(before);
}

async function newConversation(page: Page, lang: Lang): Promise<void> {
	await page
		.getByRole('button', {
			name: lang === 'de' ? 'Neues Gespräch' : 'New conversation',
		})
		.click();
	await expect(page.locator('.linker-genie-app__message')).toHaveCount(0);
}

// Each run starts with a fresh hourly upload allowance (Attachments::LIMIT, 20
// files an hour per connection): the suite sends 8 files a test, and a second
// run within the hour would meet the limit it does not test.
test.beforeEach(() => {
	wp([
		'db',
		'query',
		"DELETE FROM wp_options WHERE option_name LIKE 'linker\\_tools\\_limit\\_genie\\_upload.%'",
	]);
});

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

for (const lang of ['en', 'de'] as Lang[]) {
	for (const width of [1440, 390]) {
		test(`attachments ${lang} ${width}`, async ({ page }) => {
			const words = WORDS[lang];
			const tag = `${lang}-${width}`;
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			await arriveForPhoto(page, lang, tag);
			const picker = page.locator('.linker-genie-app input[type="file"]');
			// Opened for a nameplate photo: the picker is one click away.
			await expect(
				page.getByRole('button', { name: words.choose })
			).toBeVisible();
			await shot(page, `${tag}-1-photo-prompt`);

			// A file Genie does not read never leaves the browser.
			await picker.setInputFiles({
				name: 'notes.docx',
				mimeType:
					'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				buffer: Buffer.from('not a photo'),
			});
			await expect(page.getByRole('alert')).toHaveText(words.refused);
			await shot(page, `${tag}-2-refused`);
			await page.locator('.linker-genie-app__attachment-remove').click();

			// A nameplate of one of our models: the card and its product.
			await picker.setInputFiles(EXACT);
			await expect(
				page.locator('.linker-genie-app__attachment-name')
			).toHaveText('nameplate-probe.jpg');
			await shot(page, `${tag}-3-picked`);
			await send(page);
			await expect(
				page.locator('.linker-genie-attachment__status')
			).toHaveText(words.inRange);
			await expect(page.locator('.linker-card').first()).toBeVisible({
				timeout: 30_000,
			});
			await shot(page, `${tag}-4-nameplate-exact`);
			await page
				.locator('.linker-genie-attachment')
				.screenshot(
					SHOTS
						? { path: join(SHOTS, `${tag}-4-nameplate-card.png`) }
						: {}
				);

			// Confirming sends a message that names the model.
			const votes = page.locator('.linker-genie-app__votes');
			const before = await votes.count();
			await page.getByRole('button', { name: words.works }).click();
			await expect(
				page.locator('.linker-genie-app__message--user').last()
			).toHaveText(words.sent);
			await expect
				.poll(async () => votes.count(), { timeout: 120_000 })
				.toBeGreaterThan(before);
			await shot(page, `${tag}-5-confirmed`);

			// A nameplate whose model is borderline: the vision sometimes
			// reads US3000C (not carried) and the out-of-range script answers
			// instead. Both are the product's answers; only the unreadable
			// branch continues with the type-the-model flow.
			await newConversation(page, lang);
			await picker.setInputFiles(
				join(PHOTOS, 'pylontech-us3000c-thumbnail.jpg')
			);
			await send(page);
			const unreadableStatus = page.locator(
				'.linker-genie-attachment__status'
			);
			const outOfRange = page.getByText(words.outOfRange);
			await expect(unreadableStatus.or(outOfRange.first())).toBeVisible({
				timeout: 30_000,
			});
			if (await unreadableStatus.isVisible()) {
				await expect(unreadableStatus).toHaveText(words.unreadable);
				await expect(
					page.getByRole('button', { name: words.typeModel })
				).toBeVisible();
				await shot(page, `${tag}-6-nameplate-unreadable`);
				await page
					.getByRole('button', { name: words.typeModel })
					.click();
				await expect(page.locator('#linker-genie-input')).toBeFocused();
				await shot(page, `${tag}-7-type-the-model`);
			} else {
				await shot(page, `${tag}-6-nameplate-out-of-range`);
			}

			// A datasheet PDF and a question about it.
			await newConversation(page, lang);
			await picker.setInputFiles(DATASHEET);
			await page.fill('#linker-genie-input', words.question);
			await send(page);
			await expect(
				page.locator('.linker-genie-attachment__status')
			).toContainText(
				lang === 'de' ? 'Gelesen: H2-10-30K' : 'Read: H2-10-30K'
			);
			const datasheetAnswer = page
				.locator('.linker-genie-app__message--assistant')
				.last();
			await expect(datasheetAnswer).toContainText('H2-10K-T3');
			await expect(datasheetAnswer).toContainText(/20[.,\s]?000\s*Wp/);
			await expect(datasheetAnswer).toContainText(
				lang === 'de' ? /\bSeite\s+2\b/ : /\bpage\s+2\b/i
			);
			await shot(page, `${tag}-8-datasheet`);
		});
	}
}
