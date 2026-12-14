/** Check the first readable line before a click can scroll a hidden card into view. */
import { expect, test, type Page } from '@playwright/test';
import { instance } from '../lib/instance';
import { item, matrix, mockGenie, send } from '../lib/genieMock';

function pending() {
	let release!: () => void;
	const wait = new Promise<void>((done) => {
		release = done;
	});
	return { wait, release };
}

for (const { lang, tag, workspace, viewport } of matrix) {
	for (const surface of ['workspace', 'dock']) {
		test(
			tag + ' ' + surface + ' opens long answers at the first model',
			async ({ page }) => {
				const state = await mockGenie(page, viewport);
				const dock = surface === 'dock';
				const contact = lang === 'de' ? '/de/kontakt/' : '/contact/';
				const open = async () => {
					await page.goto(
						instance().url + (dock ? contact : workspace),
						{
							waitUntil: 'domcontentloaded',
						}
					);
					if (dock)
						await page
							.locator('a.linker-form-assistant')
							.first()
							.click();
				};
				const image = pending();
				await page.route('**/test-model.svg', async (route) => {
					await image.wait;
					await route.fulfill({
						contentType: 'image/svg+xml',
						body: '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="120"><rect x="8" y="8" width="64" height="104" rx="6" fill="#bacdc6"/></svg>',
					});
				});
				state.text =
					'### ' +
					(lang === 'de' ? 'Passende Modelle' : 'Matching models');
				state.tools = [
					{
						name: 'search_ci_products',
						output: {
							items: Array.from({ length: 9 }, (_, index) => ({
								...item(index + 4107),
								title: 'Model ' + (index + 1),
								image_url: '/test-model.svg',
							})),
							follow_ups: [
								'Compare these systems',
								'Ask an engineer',
							],
						},
					},
				];
				const reply = page.locator('.g-turn-ai').last();
				const heading = reply.locator('h3');
				const beginning = async () => {
					await expect(reply.locator('.g-pcard')).toHaveCount(9);
					await page.evaluate(() => document.fonts.ready);
					await expect(heading).toBeInViewport({ ratio: 1 });
					await expect(
						page.locator('.g-turn-user').last()
					).not.toBeInViewport();
					await expect(
						reply.locator('.g-pcard-title').first()
					).toBeInViewport({ ratio: 1 });
				};
				await open();
				try {
					await send(page, 'Compare models');
					await beginning();
				} finally {
					image.release();
				}
				await reply
					.locator('img')
					.first()
					.evaluate((el: HTMLImageElement) => el.decode());
				await beginning();
				await open();
				await beginning();
				expect(state.requests).toHaveLength(1);
				await page.setViewportSize({ width: 568, height: 320 });
				await expect(heading).toBeInViewport({ ratio: 1 });
				await page.locator('.g-stream').evaluate((stream) => {
					stream.scrollTop = stream.scrollHeight;
				});
				const follow = reply.locator('.g-opt-btn').last();
				await expect(follow).toBeInViewport({ ratio: 1 });
				state.text = 'Short answer';
				state.tools = [];
				await follow.click();
				await expect(reply).toHaveText('Short answer');
				await expect(reply).toBeInViewport({ ratio: 1 });
				expect(state.requests).toHaveLength(2);
				expect(state.writes).toEqual([]);
			}
		);
	}
}

test('a late reply leaves the reader on the earlier answer', async ({
	page,
}) => {
	const state = await mockGenie(page, { width: 390, height: 844 });
	await page.goto(instance().url + '/genie/', {
		waitUntil: 'domcontentloaded',
	});
	state.text = Array.from({ length: 40 }, (_, i) => '### Section ' + i).join(
		'\n\n'
	);
	await send(page, 'Explain each step');
	const stream = page.locator('.g-stream');
	await expect(stream.locator('h3')).toHaveCount(40);
	const delayed = pending();
	await page.route('**/wp-json/linker/v1/genie/chat', async (route) => {
		await delayed.wait;
		await route.fallback();
	});
	try {
		await send(page, 'Show details');
		await expect(page.locator('.g-grounding')).toBeInViewport();
		await stream.hover();
		await page.mouse.wheel(0, -400);
		await expect
			.poll(() =>
				stream.evaluate(
					(el) => el.scrollHeight - el.clientHeight - el.scrollTop
				)
			)
			.toBeGreaterThan(100);
	} finally {
		delayed.release();
	}
	await expect(stream.locator('h3')).toHaveCount(80);
	await expect(stream.locator('.g-turn-ai').last()).not.toBeInViewport();
	await expect(stream.locator('.g-turn-ai').first()).toBeInViewport();
});

/** Release the second mocked HTTP response in steps, through the real SDK. */
async function streamedReply(page: Page) {
	const emit = await page.evaluateHandle(() => {
		const send = window.fetch;
		const bytes = new TextEncoder();
		const channel = new TransformStream<Uint8Array, Uint8Array>();
		const writer = channel.writable.getWriter();
		window.fetch = async (...args) => {
			const response = await send(...args);
			if (!response.url.endsWith('/genie/chat')) return response;
			window.fetch = send;
			return new Response(channel.readable, {
				headers: response.headers,
			});
		};
		return async (frames: { type: string; [key: string]: unknown }[]) => {
			for (const part of frames)
				await writer.write(
					bytes.encode('data: ' + JSON.stringify(part) + '\n\n')
				);
			if (frames.at(-1)?.type === 'finish') {
				await writer.write(bytes.encode('data: [DONE]\n\n'));
				await writer.close();
			}
		};
	});
	return (...frames: { type: string; [key: string]: unknown }[]) =>
		emit.evaluate((push, parts) => push(parts), frames);
}

test('handoff keeps its introduction visible until the confirmation form is ready', async ({
	page,
}) => {
	await mockGenie(page, { width: 390, height: 844 });
	await page.goto(instance().url + '/genie/', {
		waitUntil: 'domcontentloaded',
	});
	await page.locator('.g-comp-in').waitFor();
	const push = await streamedReply(page);
	await send(page, 'Ask an engineer');
	const summary = 'Would you like us to review your project?';
	await push(
		{ type: 'start', messageId: 'offer' },
		{
			type: 'tool-input-available',
			toolCallId: 'review',
			toolName: 'open_b2b_handoff_or_draft_inquiry',
			input: {},
		},
		{
			type: 'tool-output-available',
			toolCallId: 'review',
			output: { kind: 'handoff', summary },
		}
	);
	const text = page.getByText(summary, { exact: true });
	await expect(text).toBeInViewport();
	await expect(page.locator('.g-handoff-form')).toHaveCount(0);
	await push({ type: 'finish', messageMetadata: { turn_id: 102 } });
	await expect(page.locator('.g-handoff-form')).toBeVisible();
	await expect(text).toHaveCount(1);
});

const followUps = matrix.flatMap((device) =>
	device.tag === 'en-390'
		? [
				{ ...device, reading: false },
				{ ...device, reading: true },
			]
		: [{ ...device, reading: false }]
);
for (const { lang, tag, workspace, viewport, reading } of followUps) {
	test(
		reading
			? 'scrolling up during a follow-up keeps the previous card in view'
			: tag +
					' follow-up keeps the first paragraph visible after delayed results',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const model = 'GW120K-HT';
			const field = page.locator('.g-comp-in');
			const lookup =
				lang === 'de'
					? 'Wie hoch ist die AC-Nennleistung dieses Geräts?'
					: 'What is the rated AC output of this model?';
			state.text =
				(lang === 'de'
					? 'Hier finden Sie die Angaben zu '
					: 'Here are the details for ') +
				'[GW120K-HT](/product/gw120k-ht/).';
			state.tools = [
				{
					name: 'search_ci_products',
					output: {
						items: [
							{
								...item(),
								model,
								title: 'GoodWe ' + model,
								sku: 'DLK-GOODWE-GW120KHT',
								key_specs: [
									{ label: 'AC output', value: '120 kW' },
									{ label: 'PV input', value: '180 kW' },
									{ label: 'Phases', value: '3' },
								],
							},
						],
						follow_ups: [
							lang === 'de'
								? 'Technikteam fragen'
								: 'Ask an engineer',
						],
					},
				},
			];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await field.fill(model);
			await field.press('Enter');
			const product = page.locator('.g-pcard').last();
			await expect(product).toBeVisible();
			await page.evaluate(() => document.fonts.ready);
			await product.evaluate((el) => {
				const stream = el.closest('.g-stream')!;
				stream.scrollTop +=
					el.getBoundingClientRect().bottom -
					stream.getBoundingClientRect().bottom +
					14;
			});
			await expect(product).toBeInViewport({ ratio: 1 });
			const input = pending();
			await page.route(
				'**/wp-json/linker/v1/genie/chat',
				async (route) => {
					await input.wait;
					await route.fallback();
				}
			);
			const chunk = await streamedReply(page);
			await field.fill(lookup);
			await field.press('Enter');
			const thinking = page.locator('.g-stream-inner > .g-grounding');
			try {
				await expect(thinking).toBeInViewport();
			} finally {
				input.release();
			}
			await chunk(
				{ type: 'start', messageId: 'follow-up' },
				{ type: 'start-step' }
			);
			const reply = page.locator('.g-turn-ai').last();
			if (lang === 'en') {
				const toolCallId = 'source';
				const toolName = 'check_compatibility_and_docs';
				await chunk(
					{ type: 'tool-input-start', toolName, toolCallId },
					{
						type: 'tool-input-available',
						toolName,
						toolCallId,
						input: {},
					}
				);
				await expect(thinking).toBeHidden();
				const citations = [
					'GoodWe HT 1100V Series 100–120 kW Datasheet V1.1 (EMEA, EN)',
					'GoodWe HT 100–136K Series User Manual V1.7 (EN)',
					'GoodWe HT 1100V Serie 100–120 kW Datenblatt V1.1 (EMEA, DE)',
				].map((title, i) => ({
					chunk_id: 'ref' + i,
					page: i === 1 ? 53 : 2,
					title,
					page_url: '/source-' + i + '.pdf',
				}));
				await chunk(
					{
						type: 'tool-output-available',
						toolCallId,
						output: { citations },
					},
					{ type: 'finish-step' },
					{ type: 'start-step' }
				);
				await expect(reply.locator('.g-doc')).toHaveCount(3);
			}
			const first =
				lang === 'de'
					? 'Die AC-Nennleistung des GoodWe GW120K-HT beträgt 120 kW (dreiphasig), bei einer maximalen PV-Eingangsleistung von 180 kW.'
					: 'The GW120K-HT has a nominal (rated) AC output of 120 kW.';
			await chunk({ type: 'text-start', id: 't' });
			await expect(thinking).toBeHidden();
			await chunk({ type: 'text-delta', id: 't', delta: first });
			const lead = reply.locator('p').first();
			await expect(lead).toHaveText(first);
			if (reading) {
				await page.locator('.g-stream').hover();
				// Deliver the rest immediately. Waiting for a scroll event would
				// miss the race between a reader gesture and a layout change.
				await page.mouse.wheel(0, -330);
			}
			const more =
				lang === 'de'
					? 'Wenn Sie bestimmte Kennwerte wie den Wirkungsgrad oder den MPPT-Bereich benötigen, sagen Sie mir bitte, welche Angaben ich im Datenblatt prüfen soll.'
					: 'Check the datasheet for the output current, power factor, and operating limits for the selected installation.';
			await chunk(
				{
					type: 'text-delta',
					id: 't',
					delta: ('\n\n' + more).repeat(lang === 'de' ? 1 : 12),
				},
				{ type: 'text-end', id: 't' },
				{ type: 'finish-step' },
				{ type: 'finish' }
			);
			await expect(reply.locator('p').last()).toHaveText(more);
			expect(state.requests).toHaveLength(2);
			expect(state.writes).toEqual([]);
			if (reading) {
				await expect(product).toBeInViewport();
				await expect(lead).not.toBeInViewport();
				return;
			}
			await expect(lead).toBeInViewport({ ratio: 1 });
			if (lang === 'de') await expect(reply).toBeInViewport({ ratio: 1 });
			else
				await expect(reply.locator('.g-doc').first()).toBeInViewport({
					ratio: 1,
				});
		}
	);
}
