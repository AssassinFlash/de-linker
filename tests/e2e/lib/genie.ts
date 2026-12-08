/** Genie behaviour-panel turns and completed WordPress dock jobs. */

import { expect, type Browser, type Page } from '@playwright/test';

import { seedConsentCookies } from './consent';
import { instance } from './instance';

/** Send through the dock and read the completed native job. */
export async function sendDockTurn(
	page: Page
): Promise<{ conversation_id: number; stream: string }> {
	const jobs = instance().url + '/wp-json/linker-ai/v1/genie/turn/';
	const [result] = await Promise.all([
		page.waitForResponse(
			async (reply) => {
				if (
					reply.request().method() !== 'GET' ||
					!reply.url().startsWith(jobs)
				)
					return false;
				return !reply.ok() || (await reply.json()).status !== 'running';
			},
			{ timeout: 180_000 }
		),
		page.locator('.linker-genie-app__send').click(),
	]);
	expect(result.ok(), 'Genie job response ' + result.status()).toBe(true);
	const payload = await result.json();
	expect(payload.status).toBe('completed');
	return payload;
}

/** A text block; its `{fact:ID}` placeholders are already filled. */
export interface TextBlock {
	type: 'text';
	text: string;
	refs: string[];
}

export interface AskBlock {
	type: 'ask';
	field: string;
	options: string[];
}

export interface CardsBlock {
	type: 'cards';
	product_ids: number[];
	quantities?: Record<string, number>;
}

export interface CompareBlock {
	type: 'compare';
	product_ids: number[];
}

export interface ActionBlock {
	type: 'action';
	name: string;
	args: Record<string, unknown>;
}

export interface HandoffBlock {
	type: 'handoff';
	summary: string;
}

export type Block =
	| TextBlock
	| AskBlock
	| CardsBlock
	| CompareBlock
	| ActionBlock
	| HandoffBlock;

export interface TurnMeta {
	turn_id?: number;
	grounded: boolean;
	fallback: boolean;
	attempts: number;
	failures: string[];
	language: string;
}

export interface Turn {
	/** The raw SSE text, as the archived panel rows keep it. */
	stream: string;
	meta: TurnMeta | null;
	blocks: Block[];
	/** The conversation the turn belongs to. */
	conversationId: number;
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
				: page.locator('.linker-genie-open:visible');
		await opener.click();
		await page.locator('.linker-genie-app__input').fill(question);
		const result = await sendDockTurn(page);
		const conversations = await app.getAttribute('data-conversations-url');
		if (!conversations)
			throw new Error('The guest page has no conversation endpoint');
		const removed = await page.request.delete(
			conversations + '/' + result.conversation_id
		);
		expect(
			removed.ok(),
			'the guest can remove their own test conversation'
		).toBe(true);
		return {
			stream: result.stream,
			...parseStream(result.stream),
			conversationId: result.conversation_id,
		};
	} finally {
		await page.close();
	}
}

/** The service's SSE text -> meta and blocks. */
export function parseStream(stream: string): {
	meta: TurnMeta | null;
	blocks: Block[];
} {
	let meta: TurnMeta | null = null;
	const blocks: Block[] = [];
	for (const event of stream.split('\n\n')) {
		const data = /^data: (.+)$/m.exec(event);
		if (!data) {
			continue;
		}
		const payload = JSON.parse(data[1] ?? '{}') as Record<string, unknown>;
		if (typeof payload.turn_id === 'number') {
			meta = payload as unknown as TurnMeta;
		} else if (typeof payload.type === 'string') {
			blocks.push(payload as unknown as Block);
		}
	}
	return { meta, blocks };
}

/** The text the customer reads: text and handoff blocks, in order. */
export function answerText(turnResult: Turn): string {
	return blocksOf(turnResult, 'text')
		.map((block) => (block as TextBlock).text)
		.concat(
			blocksOf(turnResult, 'handoff').map(
				(block) => (block as HandoffBlock).summary
			)
		)
		.join('\n');
}

/** The product ids offered in the turn's cards. */
export function cards(turnResult: Turn): number[] {
	return blocksOf(turnResult, 'cards').flatMap(
		(block) => (block as CardsBlock).product_ids
	);
}

/** The turn's decisive questions. */
export function asks(turnResult: Turn): AskBlock[] {
	return blocksOf(turnResult, 'ask') as AskBlock[];
}

/** The turn's comparison blocks. */
export function compares(turnResult: Turn): CompareBlock[] {
	return blocksOf(turnResult, 'compare') as CompareBlock[];
}

/** The turn's actions. */
export function actions(turnResult: Turn): ActionBlock[] {
	return blocksOf(turnResult, 'action') as ActionBlock[];
}

/** The turn's handoff blocks. */
export function handoffs(turnResult: Turn): HandoffBlock[] {
	return blocksOf(turnResult, 'handoff') as HandoffBlock[];
}

function blocksOf(turnResult: Turn, type: string): Block[] {
	return turnResult.blocks.filter((block) => block.type === type);
}

/**
 * The item one archived row hands the cascade judge: the question, the answer
 * as rendered (text plus the products offered) and — where the row offers
 * candidates — the mechanically built wrong-pick variant, so `better_pick`
 * has a real choice.
 */
export interface JudgeItem {
	question: string;
	answer: string;
	reference: unknown;
	cards: number[];
	answer_a?: string;
	answer_b?: string;
}

/** `text\n\nProducts offered: 1, 2` — the pilot's rendering of a turn. */
export function renderedAnswer(
	turnResult: Turn,
	swap?: { from: number; to: number }
): string {
	const offered = cards(turnResult);
	const variant = swap
		? offered.map((id) => (id === swap.from ? swap.to : id))
		: offered;
	return `${answerText(turnResult)}\n\nProducts offered: ${variant.join(', ')}`;
}
