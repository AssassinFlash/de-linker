import { expect, test, type Locator, type Page } from '@playwright/test';

/** The provider puts its signed response in the native form field. */
export async function waitForTurnstile(form: Locator): Promise<void> {
	const marker = form.locator('[data-linker-turnstile]');
	if (await marker.count()) {
		await marker.scrollIntoViewIfNeeded();
	}
	const response = form.locator('input[name="cf-turnstile-response"]');
	const retry = form
		.locator('[role="status"]:visible + button:visible')
		.filter({
			hasText: /^(Try again|Erneut versuchen)$/,
		});
	await expect
		.poll(
			async () =>
				Boolean(
					(await response.count()) &&
					(await response.first().inputValue())
				) || (await retry.isVisible()),
			{ timeout: 60_000 }
		)
		.toBe(true);
	if (await retry.isVisible()) {
		test.info().annotations.push({
			type: 'widget retry',
			description:
				'Used the displayed retry after the provider reported a loading error.',
		});
		await retry.click();
	}
	await expect(response).toHaveValue(/\S/, { timeout: 60_000 });
}

/** Submit the real registration and follow the site's recovery for a provider outage. */
export async function submitRegistration(page: Page, accountUrl: string) {
	const form = page.locator('form[data-linker-register]');
	const registerUrl = page.url();
	async function submit() {
		await waitForTurnstile(form);
		await Promise.all([
			page.waitForResponse(
				(response) =>
					response.url() === registerUrl &&
					response.request().method() === 'POST',
				{ timeout: 120_000 }
			),
			form.locator('button[name="register"]').click(),
		]);
	}
	await submit();
	const unavailable = page
		.getByRole('alert')
		.filter({
			hasText:
				/Verification is temporarily unavailable\. No request has been sent in this attempt\.|Die Sicherheitsprüfung ist vorübergehend nicht verfügbar\. Bei diesem Versuch wurde noch keine Anfrage gesendet\./,
		})
		.first();
	await expect
		.poll(
			async () =>
				page.url() === accountUrl || (await unavailable.isVisible()),
			{ timeout: 60_000 }
		)
		.toBe(true);
	if (await unavailable.isVisible()) {
		test.info().annotations.push({
			type: 'verification retry',
			description:
				'The form confirmed that the previous attempt sent no request.',
		});
		await submit();
	}
	await expect(page).toHaveURL(accountUrl, { timeout: 60_000 });
}

/** Observe third-party traffic before navigating or opening a Genie transfer. */
export function challengeRequests(page: Page): string[] {
	const requests: string[] = [];
	page.on('request', (request) => {
		const url = new URL(request.url());
		if (url.hostname === 'challenges.cloudflare.com')
			requests.push(url.pathname);
	});
	return requests;
}
