import { expect, test, type Locator, type Page } from '@playwright/test';
import { applyTurnstileProfile } from './instance';

type Language = 'en' | 'de';

export async function launchHomepageConfigurator(
	page: Page,
	language: Language
) {
	await page
		.locator('#configurator-showcase')
		.getByRole('link', {
			name:
				language === 'en'
					? 'Launch Configurator'
					: 'Konfigurator starten',
			exact: true,
		})
		.click();
	await page
		.getByRole('button', {
			name:
				language === 'en'
					? 'Enter project details'
					: 'Projektdaten eingeben',
			exact: true,
		})
		.click();
	return page.locator('[data-linker-planner]').getByRole('form', {
		name:
			language === 'en'
				? 'Compare project options'
				: 'Projektoptionen vergleichen',
		exact: true,
	});
}

export async function compareSavedFromHome(
	page: Page,
	language: Language,
	projectId: string
) {
	const shortcut = page.locator(
		'#configurator-showcase a[href$="?projects=1"]'
	);
	if (await shortcut.isVisible()) {
		await shortcut.click();
	} else {
		await page.locator('[data-linker-planner-entry="home-hero"] a').click();
		await page
			.locator('[data-linker-planner]')
			.getByRole('button', {
				name: language === 'en' ? 'Projects' : 'Projekte',
				exact: true,
			})
			.click();
	}
	const row = page
		.getByRole('listitem')
		.filter({ has: page.locator('[id="sc-project-' + projectId + '"]') });
	await row
		.getByRole('link', {
			name:
				language === 'en' ? 'Compare options' : 'Varianten vergleichen',
			exact: true,
		})
		.click();
	await expect(page).toHaveURL(new RegExp('[?&]project=' + projectId));
}

/** The inline inquiry is ready to send with its report once the native form binds that run. */
export function reportedInquiryForm(page: Page) {
	return page.waitForResponse(
		(response) => {
			const request = response.request();
			return (
				request.method() === 'POST' &&
				new URL(response.url()).pathname.endsWith('/inquiry/form') &&
				typeof request.postDataJSON()?.report_run_id === 'string'
			);
		},
		{ timeout: 120_000 }
	);
}

export interface ReviewLine {
	label: string;
	sku: string;
	quantity: number;
}

export async function draftLines(draft: Locator): Promise<ReviewLine[]> {
	return draft.locator('.linker-inquiry-line').evaluateAll((rows) =>
		rows.map((row) => {
			const label = row.querySelector(
				'.linker-inquiry-identity strong'
			)?.textContent;
			const sku = row
				.querySelector('.linker-inquiry-sku')
				?.textContent?.trim();
			const controls = row.querySelector('.linker-inquiry-line-controls');
			const text = controls?.querySelector(
				'.linker-inquiry-stepper span, :scope > span:last-child'
			)?.textContent;
			const match = text?.match(/^(?:× )?(\d+)$/);
			if (!label || !sku || !match)
				throw new Error('Expected the product name, SKU and quantity');
			return { label, sku, quantity: Number(match[1]) };
		})
	);
}

export function expectReviewedProducts(
	reviewed: ReviewLine[],
	ordered: ReviewLine[]
) {
	const identity = ({ sku, quantity }: ReviewLine) => ({ sku, quantity });
	const bySku = (a: { sku: string }, b: { sku: string }) =>
		a.sku.localeCompare(b.sku);
	expect(ordered.map(identity).sort(bySku)).toEqual(
		reviewed.map(identity).sort(bySku)
	);
	for (const line of reviewed) {
		const published = ordered.find((item) => item.sku === line.sku)!;
		for (const part of line.label.split(/\s+/)) {
			expect(published.label).toContain(part);
		}
	}
}

export function useGuestInquiryVerification() {
	let restore: (() => void) | undefined;
	test.beforeAll(() => {
		restore = applyTurnstileProfile();
	});
	test.afterAll(() => restore?.());
}
