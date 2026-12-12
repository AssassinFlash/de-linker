/** Live behaviour-panel checks against the WordPress UI message stream. */

import { expect, type Browser, type Page } from '@playwright/test';

import { seedConsentCookies } from './consent';
import { observeChat } from './chatStream';
import { instance } from './instance';

interface Product {
	product_id: number;
	title: string;
	model: string;
	url: string;
	price_visible: boolean;
	price?: string;
	price_line?: string;
}
interface Output {
	items?: Product[];
	models?: { product_id: number }[];
	follow_ups?: string[];
	summary?: string;
	kind?: string;
}
export interface Turn {
	stream: string;
	conversationId: number;
	turnId: number;
	text: string;
	outputs: Output[];
}

export async function sendDockTurn(page: Page): Promise<Turn> {
	const readStream = await observeChat(page);
	const [reply] = await Promise.all([
		page.waitForResponse(
			(response) =>
				response.request().method() === 'POST' &&
				new URL(response.url()).pathname ===
					'/wp-json/linker/v1/genie/chat',
			{ timeout: 180000 }
		),
		page.locator('.g-comp-btn:visible').click(),
	]);
	expect(reply.ok(), 'Genie HTTP ' + reply.status()).toBe(true);
	expect(reply.headers()['content-type']).toContain('text/event-stream');
	const body = reply.request().postDataJSON();
	expect(reply.request().headers()['x-linker-chat-cap']).toBeTruthy();
	const stream = await readStream();
	const result = parseStream(stream);
	await expect(page.locator('.g-turn-ai').last()).toBeVisible();
	expect(body.messages.at(-1).role).toBe('user');
	return { ...result, stream, conversationId: Number(body.id) };
}

export function parseStream(stream: string) {
	let text = '';
	let turnId = 0;
	const pending = new Set<string>();
	const outputs: Output[] = [];
	for (const line of stream.split(/\r?\n/)) {
		if (!line.startsWith('data:') || line.slice(5).trim() === '[DONE]')
			continue;
		const event = JSON.parse(line.slice(5));
		expect(event.type, 'the stream did not fail').not.toBe('error');
		if (event.type === 'text-delta') text += event.delta;
		if (event.type === 'tool-input-available')
			pending.add(event.toolCallId);
		if (event.type === 'tool-output-available') {
			expect(pending.delete(event.toolCallId)).toBe(true);
			outputs.push(event.output);
		}
		if (event.type === 'finish')
			turnId = Number(event.messageMetadata?.turn_id);
	}
	expect(turnId, 'a committed ledger turn').toBeGreaterThan(0);
	expect(pending.size, 'every announced tool has a result').toBe(0);
	expect(stream).toContain('[DONE]');
	return { text, turnId, outputs };
}

export function answerText(result: Turn) {
	return result.text;
}
export function cards(result: Turn) {
	return result.outputs.flatMap((output) =>
		(output.items ?? output.models ?? []).map((item) => item.product_id)
	);
}
export function asks(result: Turn) {
	return result.outputs.filter((output) => output.follow_ups?.length);
}
export type PageContext =
	| { type: 'category' | 'account' }
	| { type: 'draft'; draft_ids: number[] }
	| { type: 'product'; product_id: number };

/**
 * The ids the product data itself classifies as a device class (and,
 * optionally, an application).
 *
 * Used to build a row's *superset* — which products are home inverters, which
 * are batteries — from the site's own engineering feed (`linker/v1/
 * engineering-feed`, the same data the configurator sizes against). What a
 * row is judged on (which of those were the right ones) stays in the row's
 * expectation and with the cascade judge.
 */
export async function productIds(query: {
	device_class: string;
	application?: string;
	application_not?: string;
}): Promise<number[]> {
	const target = instance();
	const response = await fetch(
		`${target.url}/wp-json/linker/v1/engineering-feed`
	);
	if (!response.ok) {
		throw new Error(`the engineering feed answered ${response.status}`);
	}
	const feed = (await response.json()) as {
		products?: Array<{
			id: number;
			device_class?: string;
			application?: string | null;
		}>;
	};
	return (feed.products ?? [])
		.filter((product) => product.device_class === query.device_class)
		.filter(
			(product) =>
				query.application === undefined ||
				product.application === query.application
		)
		.filter(
			(product) =>
				query.application_not === undefined ||
				product.application !== query.application_not
		)
		.map((product) => product.id);
}

/** Open the published Woo product in the requested language, preserving its canonical ID. */
async function openProduct(page: Page, id: number, locale: 'en' | 'de') {
	await page.goto(instance().url + '/?post_type=product&p=' + id);
	if (locale === 'de') {
		const alternate = await page
			.locator('a[hreflang="de"]')
			.first()
			.getAttribute('href');
		if (!alternate) throw new Error(`Product ${id} has no German page`);
		await page.goto(alternate);
	}
	const raw = await page
		.locator('[data-linker-app="genie"]')
		.getAttribute('data-page');
	const product = JSON.parse(raw ?? '{}') as {
		product_id?: number;
		post_id?: number;
	};
	expect(
		product.product_id,
		'the published page identifies the protocol product'
	).toBe(id);
	expect(product.post_id).toBeGreaterThan(0);
	return product.post_id!;
}

/** Ask as a new guest on the row's real page and read that guest's completed job. */
export async function turn(
	browser: Browser,
	question: string,
	locale: 'en' | 'de',
	entry: PageContext
): Promise<Turn> {
	const base = instance().url;
	const page = await browser.newPage();
	try {
		await seedConsentCookies(page.context(), base);
		if (entry.type === 'product') {
			await openProduct(page, entry.product_id, locale);
		} else if (entry.type === 'draft') {
			for (const id of entry.draft_ids) {
				const post = await openProduct(page, id, locale);
				await page
					.locator(`a.pdp-btn[href$="add-to-cart=${post}"]`)
					.click();
			}
			await page.goto(
				base + (locale === 'de' ? '/de/loesungsentwurf/' : '/cart/')
			);
			const cart = await page.request.get(
				base + '/wp-json/wc/store/v1/cart'
			);
			expect(cart.ok(), 'the guest can read their own Woo cart').toBe(
				true
			);
			const { items } = (await cart.json()) as {
				items: Array<{ id: number; quantity: number }>;
			};
			expect(
				items
					.map(({ id, quantity }) => ({ id, quantity }))
					.sort((a, b) => a.id - b.id)
			).toEqual(
				[...entry.draft_ids]
					.sort((a, b) => a - b)
					.map((id) => ({ id, quantity: 1 }))
			);
		} else if (entry.type === 'account') {
			await page.goto(
				base + (locale === 'de' ? '/de/mein-konto/' : '/my-account/')
			);
		} else {
			await page.goto(
				base + (locale === 'de' ? '/de/produkte/' : '/products/')
			);
		}
		const app = page.locator('[data-linker-app="genie"]');
		await expect(app).toHaveAttribute('data-page-type', entry.type);
		await expect(app).toHaveAttribute('data-locale', locale);
		await expect(app).toHaveAttribute('data-signed-in', '0');
		const opener =
			entry.type === 'category'
				? page.locator(
						'#linker-products .wb-acts .linker-genie-chip:visible'
					)
				: page.locator('.linker-genie-open');
		if (await opener.first().isVisible()) await opener.first().click();
		else
			await page.evaluate(() =>
				window.dispatchEvent(
					new CustomEvent('linker-genie-ask', {
						detail: { refresh: true },
					})
				)
			);
		await page.locator('.g-comp-in').fill(question);
		const result = await sendDockTurn(page);
		const conversations = await app.getAttribute('data-conversations-url');
		if (!conversations)
			throw new Error('The guest page has no conversation endpoint');
		const removed = await page.request.delete(
			conversations + '/' + result.conversationId
		);
		expect(
			removed.ok(),
			'the guest can remove their own test conversation'
		).toBe(true);
		return result;
	} finally {
		await page.close();
	}
}
