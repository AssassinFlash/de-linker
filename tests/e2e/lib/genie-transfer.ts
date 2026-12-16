import {
	expect,
	test as base,
	type Locator,
	type Page,
} from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import {
	applyTurnstileProfile,
	isolateMailBudgets,
	loginLink,
	REPO_ROOT,
	wp,
} from './instance';
import { seedConsentCookies } from './consent';
import { since } from './mail';
import { waitForTurnstile } from './turnstile';
import { sendDockTurn } from './genie';

export type Role = 'guest' | 'approved' | 'pending';
export type Transfer = 'contact' | 'inquiry';
interface Record {
	id: number;
	status: string;
	locale: string;
	source: Transfer;
	transfer: string | null;
	summary: boolean;
	lines: { name: string; quantity: number }[];
	message: string;
}
interface Customer {
	email: string;
	read: () => Record[];
	login: (role: Exclude<Role, 'guest'>) => Promise<void>;
	mail: (order: number, sinceMs: number) => Promise<void>;
}

export const test = base.extend<{ customer: Customer }, { officialKeys: void }>(
	{
		officialKeys: [
			async ({}, use) => {
				const restore = applyTurnstileProfile();
				try {
					await use();
				} finally {
					restore();
				}
			},
			{ scope: 'worker', auto: true },
		],
		customer: async ({ page }, use) => {
			const restoreMailBudget = isolateMailBudgets(true);
			const email = `e2e-transfer-${randomUUID()}@example.test`;
			const fixture = (command: string, ...args: string[]) =>
				wp([
					'eval-file',
					join(REPO_ROOT, 'tests/e2e/fixtures/genie-transfer.php'),
					command,
					email,
					...args,
				]).trim();
			const turns = new Set<number>();
			const read = (): Record[] =>
				JSON.parse(fixture('read', String([...turns][0] ?? 0)));
			page.on('response', async (response) => {
				if (
					response.ok() &&
					new URL(response.url()).pathname.endsWith(
						'/genie/session-cap'
					)
				) {
					const result = await response.json().catch(() => ({}));
					if (result.conversation_id)
						turns.add(result.conversation_id);
				}
				if (
					response.ok() &&
					response.request().method() === 'GET' &&
					/\/genie\/(?:inquiry|contact)(?:\?|$)/.test(response.url())
				) {
					const { source } = await response.json().catch(() => ({}));
					const id = Number(String(source).split(':')[0]);
					if (Number.isSafeInteger(id) && id > 0) turns.add(id);
				}
			});
			await seedConsentCookies(page.context());
			try {
				await use({
					email,
					read,
					login: async (role) => {
						expect(fixture('account', role)).toBe(role);
						await page.goto(
							loginLink(undefined, email.split('@')[0])
						);
					},
					mail: async (id, at) => {
						const customer = new RegExp(
							`^(Your inquiry #|Ihre Anfrage #)${id}\\b`
						);
						const team = new RegExp(`^New inquiry #${id}\\b`);
						await expect
							.poll(
								() => {
									fixture('tick');
									return [
										since(at, customer).length,
										since(at, team).length,
									];
								},
								{ timeout: 90_000, intervals: [3000, 5000] }
							)
							.toEqual([1, 1]);
					},
				});
			} finally {
				try {
					fixture('cleanup', String([...turns][0] ?? 0));
				} finally {
					restoreMailBudget();
				}
			}
		},
	}
);

export async function ask(page: Page, question: string): Promise<void> {
	const answers = page.locator('.g-turn-ai');
	const before = await answers.count();
	await page.locator('.g-comp-in').fill(question);
	await sendDockTurn(page);
	await expect(answers).toHaveCount(before + 1);
}

export async function checkReceipt(
	page: Page,
	card: Locator,
	id: number,
	role: Role,
	lang: 'en' | 'de',
	open = false
): Promise<void> {
	const link = card.getByRole('link', {
		name: lang === 'de' ? 'Anfrage ansehen' : 'View your inquiry',
	});
	await expect(link).toBeVisible();
	await link.click({ trial: true });
	if (
		await card.evaluate((el) =>
			el.classList.contains('linker-genie-inquiry--sent')
		)
	) {
		await expect(link).toHaveCSS('color', 'rgb(255, 255, 255)');
	}
	const url = new URL((await link.getAttribute('href'))!, page.url());
	expect(url.origin).toBe(new URL(page.url()).origin);
	expect(url.pathname).toContain('/' + id + '/');
	expect(url.pathname.startsWith('/de/')).toBe(lang === 'de');
	expect(url.searchParams.has('key')).toBe(role === 'guest');
	if (!open) return;
	await link.click();
	await expect(page.locator('html')).toHaveAttribute(
		'lang',
		new RegExp('^' + lang)
	);
	if (role !== 'guest') {
		await expect(
			page.locator('a[data-previous-inquiry]').first()
		).toHaveAttribute(
			'href',
			new RegExp('[?&]regarding=' + id + '(?:&|$)')
		);
	} else {
		await expect(page.locator('.linker-receipt-number')).toContainText(
			String(id)
		);
	}
}

function endpoint(action: Transfer) {
	return action === 'contact' ? 'handoff' : 'inquiry';
}
function submit(card: Locator, action: Transfer) {
	return card.locator(
		action === 'contact' ? '.g-handoff-sub' : '.linker-genie-inquiry__send'
	);
}

/** Give the local HTTP workers their configured interval to reload wp-config.php. */
async function waitForProfileReload(): Promise<void> {
	const seconds = Number(
		wp(['eval', "echo (int) ini_get('opcache.revalidate_freq');"])
	);
	await new Promise((resolve) => setTimeout(resolve, (seconds + 1) * 1000));
}

/** A failure from the official always-reject secret, followed by the passing key. */
export async function rejected(
	page: Page,
	card: Locator,
	action: Transfer
): Promise<void> {
	await waitForTurnstile(card);
	const restore = applyTurnstileProfile(undefined, 'fail');
	try {
		await waitForProfileReload();
		const [response] = await Promise.all([
			page.waitForResponse(
				(r) =>
					r.url().includes(`/genie/${endpoint(action)}`) &&
					r.request().method() === 'POST'
			),
			submit(card, action).click(),
		]);
		expect(response.status()).toBe(400);
		expect((await response.json()).code).toBe('linker_admission_proof');
		expect(
			Boolean(response.request().postDataJSON()['cf-turnstile-response'])
		).toBe(true);
		expect(response.request().headers()['x-wp-nonce']).toBeUndefined();
		await expect(card.getByRole('alert')).toBeVisible();
	} finally {
		restore();
		await waitForProfileReload();
	}
}

/** Drop only the browser's acknowledgement after the native Woo handler succeeded. */
export async function loseAcknowledgement(
	page: Page,
	card: Locator,
	action: Transfer
): Promise<void> {
	const routePattern = new RegExp(`/genie/${endpoint(action)}(?:\\?|$)`);
	await page.route(
		routePattern,
		async (route) => {
			const saved = await route.fetch();
			expect(
				saved.status(),
				'the real submit must commit before its acknowledgement is lost'
			).toBe(200);
			await route.abort('failed');
		},
		{ times: 1 }
	);
	await submit(card, action).click();
	await expect(card.getByRole('alert')).toBeVisible();
}
