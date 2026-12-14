import { type Page } from '@playwright/test';

/** Open the localized account through the desktop menu or mobile drawer. */
export async function openHeaderAccount(page: Page, accountPath: string) {
	const header = page.locator('#tv-header-v2');
	const accountButton = header.locator('.tv-b2b-acct-btn');
	if (await accountButton.isVisible()) {
		await accountButton.click();
		await header
			.locator(`.tv-b2b-acct-menu a[href$="${accountPath}"]`)
			.click();
	} else {
		await header.locator('#tv-mobile-toggle').click();
		const menu = header.locator('details.tv-mobile-account');
		if (await menu.count()) {
			if ((await menu.getAttribute('open')) === null) {
				await menu.locator('summary').click();
			}
			await menu.locator(`a[href$="${accountPath}"]`).click();
		} else {
			await header
				.locator(`.tv-b2b-mobile-portal-link[href$="${accountPath}"]`)
				.click();
		}
	}
}
