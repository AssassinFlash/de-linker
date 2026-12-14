/** Fake only the two WordPress conversation boundaries. The page, loader, SDK and shadow components run unmodified. */
import { createHash } from 'node:crypto';
import { expect, type Page } from '@playwright/test';
import { instance } from './instance';
import { seedConsentCookies } from './consent';

export type Lang = 'en' | 'de';
export const matrix = (['en', 'de'] as const).flatMap((lang) =>
	[1440, 390].map((width) => ({
		lang,
		width,
		tag: lang + '-' + width,
		home: lang === 'de' ? '/de/' : '/',
		workspace: lang === 'de' ? '/de/genie/' : '/genie/',
		viewport: { width, height: width === 390 ? 844 : 900 },
	}))
);
export interface Part {
	type: string;
	text?: string;
	filename?: string;
	mediaType?: string;
	url?: string;
	toolCallId?: string;
	state?: string;
	input?: object;
	output?: object;
}
export interface Message {
	id: string;
	role: 'user' | 'assistant';
	parts: Part[];
}
export interface Body {
	id: string;
	messages: Message[];
	locale: Lang;
	page_context: {
		type: string;
		product_id?: number;
		solution_id?: number;
		planning_project_id?: string;
		planning_run_ids?: string[];
		planning_revision?: number;
	};
}
export type Tool = { name: string; output: object };
export const item = (id = 4107) => ({
	product_id: id,
	model: 'CHS2-50K-T6',
	title: 'SAJ CHS2-50K-T6',
	sku: 'CHS2-50K-' + id,
	brand: 'SAJ',
	url: '/product/' + id + '/',
	datasheet_url: '/document.pdf',
	image_url: '',
	key_specs: [{ label: 'AC', value: '50 kW' }],
	price_visible: false,
	in_stock: true,
	draft_action_payload: { product_id: id, quantity: 1 },
});
export const productTool = (lang: Lang): Tool => ({
	name: 'search_ci_products',
	output: {
		items: [item(), item(4108), item(4109)],
		follow_ups: [
			lang === 'de'
				? 'Integrierter Ersatzstrom (4-Pol-STS)'
				: 'Built-in backup',
		],
	},
});
export const comparison: Tool = {
	name: 'compare_ci_products',
	output: {
		models: ['CHS2', 'CB2', 'CHS3'].map((model) => ({
			model,
			canonical_url: '/product/' + model + '/',
		})),
		rows: [
			{ parameter: 'STS', values: { CHS2: '4P', CB2: '—', CHS3: '3P' } },
		],
	},
};
export const documents: Tool = {
	name: 'check_compatibility_and_docs',
	output: {
		citations: [
			{
				chunk_id: 'doc1',
				title: 'SAJ CHS2',
				page: 7,
				page_url: '/manual.pdf#page=7',
			},
		],
	},
};
export const partsTool: Tool = {
	name: 'match_bom_or_nameplate',
	output: {
		items: [
			{ ...item(), quantity: 3 },
			{ ...item(4108), quantity: 2 },
		],
		unmatched: ['unknown-SKU'],
	},
};

export function committedId(conversation: number, question: string) {
	return (
		'genie-' +
		createHash('sha256')
			.update(conversation + ':' + question)
			.digest('hex')
			.slice(0, 32)
	);
}

export function completed(id: string, text: string, tools: Tool[]): Message {
	return {
		id,
		role: 'assistant',
		parts: [
			{ type: 'text', text },
			...tools.map(({ name, output }, i) => ({
				type: 'tool-' + name,
				state: 'output-available',
				input: {},
				toolCallId: id + '-' + i,
				output,
			})),
		],
	};
}
export function stream(message: Message, cut = false) {
	const frames: object[] = [{ type: 'start', messageId: message.id }];
	for (const part of message.parts) {
		if (part.type === 'text') {
			frames.push(
				{ type: 'text-start', id: 't' },
				{ type: 'text-delta', id: 't', delta: part.text },
				{ type: 'text-end', id: 't' }
			);
		} else {
			frames.push(
				{
					type: 'tool-input-available',
					toolName: part.type.slice(5),
					toolCallId: part.toolCallId,
					input: part.input,
				},
				{
					type: 'tool-output-available',
					toolCallId: part.toolCallId,
					output: part.output,
				}
			);
		}
	}
	if (!cut)
		frames.push({ type: 'finish', messageMetadata: { turn_id: 101 } });
	return (
		frames
			.map((frame) => 'data: ' + JSON.stringify(frame) + '\n\n')
			.join('') + (cut ? '' : 'data: [DONE]\n\n')
	);
}

export async function mockGenie(
	page: Page,
	viewport: { width: number; height: number }
) {
	await page.setViewportSize(viewport);
	await seedConsentCookies(page.context());
	const state = {
		requests: [] as Body[],
		caps: [] as { page: Body['page_context']; locale: Lang }[],
		messages: [] as Message[],
		mode: 'ok' as 'ok' | 'cut' | 'offline' | 'denied' | 'blocked',
		tools: [] as Tool[],
		text: '[SAJ CHS2](/product/chs2/) · **50 kW**',
		draft: [] as { product_id: number; name: string; quantity: number }[],
		writes: [] as {
			conversation_id: number;
			tool_call_id: string;
			product_id?: number;
		}[],
		approved: false,
		nonce: '',
		plannerNonce: '',
		id: 51,
	};
	await page.route('**/wp-json/linker/v1/genie/session-cap', (route) => {
		const req = route.request();
		const payload = req.postDataJSON();
		state.caps.push(payload);
		state.nonce = req.headers()['x-wp-nonce'] ?? '';
		state.plannerNonce = req.headers()['x-linker-planner-nonce'] ?? '';
		if (state.mode === 'denied')
			return route.fulfill({ status: 403, json: { code: 'forbidden' } });
		return route.fulfill({
			json: {
				conversation_id: state.id,
				cap: 'test-capability',
				email: state.approved ? 'buyer@example.test' : '',
				expires_at: Math.floor(Date.now() / 1000) + 600,
				stream_url: instance().url + '/wp-json/linker/v1/genie/chat',
				messages: state.messages,
				draft: state.draft,
			},
		});
	});
	await page.route('**/wp-json/linker/v1/genie/chat', (route) => {
		const req = route.request();
		expect(req.method()).toBe('POST');
		expect(req.headers()['x-linker-chat-cap']).toBe('test-capability');
		expect(req.headers()['x-linker-planner-nonce']).toBeUndefined();
		const body = req.postDataJSON() as Body;
		expect(body.id).toBe(String(state.id));
		state.requests.push(body);
		if (state.mode === 'offline')
			return route.fulfill({ status: 502, body: 'offline' });
		const reply = completed(
			state.mode === 'cut'
				? committedId(state.id, body.messages.at(-1)!.id)
				: 'answer-' + state.requests.length,
			state.text,
			state.tools
		);
		if (state.mode !== 'cut')
			state.messages.push(body.messages.at(-1)!, reply);
		return route.fulfill({
			contentType: 'text/event-stream',
			headers: { 'x-vercel-ai-ui-message-stream': 'v1' },
			body: stream(reply, state.mode === 'cut'),
		});
	});
	await page.route('**/wp-json/linker-ai/v1/genie/conversations', (route) =>
		route.fulfill({
			json: {
				current_id: state.id,
				conversations: [
					{ id: state.id, title: 'SAJ', updated: '2026-12-13' },
				],
			},
		})
	);
	await page.route('**/wp-json/wc/store/v1/cart', (route) =>
		route.fulfill({ json: { items: [] }, headers: { Nonce: 'woo-nonce' } })
	);
	await page.route('**/wp-json/linker/v1/genie/draft', (route) => {
		expect(route.request().headers().nonce).toBe('woo-nonce');
		const body = route.request().postDataJSON();
		state.writes.push(body);
		if (state.mode === 'blocked')
			return route.fulfill({
				status: 409,
				json: { code: 'linker_solution_changed' },
			});
		state.draft = body.product_id
			? [{ product_id: body.product_id, name: 'SAJ CHS2', quantity: 1 }]
			: [
					{ product_id: 4107, name: 'SAJ CHS2', quantity: 3 },
					{ product_id: 4108, name: 'SAJ CB2', quantity: 2 },
				];
		return route.fulfill({
			json: {
				items: state.draft.map((line) => ({
					...line,
					id: line.product_id,
				})),
			},
		});
	});
	return state;
}

export async function homeAsk(page: Page, text: string) {
	await page.locator('.hero-cinematic .hero-prompt').fill(text);
	await page.locator('.hero-cinematic .hero-send').click();
}
export async function send(page: Page, text: string) {
	await page.locator('.g-comp-in').fill(text);
	await page.locator('.g-comp-btn').click();
}
export async function expectNoStorage(page: Page) {
	expect(
		await page.evaluate(() => [localStorage.length, sessionStorage.length])
	).toEqual([0, 0]);
}
