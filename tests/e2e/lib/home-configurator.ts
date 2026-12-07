import { expect, test, type Page } from '@playwright/test';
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

export function useGuestInquiryVerification() {
	let restore: (() => void) | undefined;
	test.beforeAll(() => {
		restore = applyTurnstileProfile();
	});
	test.afterAll(() => restore?.());
}
