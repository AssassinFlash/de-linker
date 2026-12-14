import { test, expect } from '@playwright/test';
import {
	matrix,
	mockGenie,
	item,
	productTool,
	send,
	comparison,
} from '../lib/genieMock';
import { instance } from '../lib/instance';
for (const { tag, viewport, lang, workspace } of matrix) {
	test(
		tag + ' contact card leaves room for consent and a legible action',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [
				{
					name: 'open_b2b_handoff_or_draft_inquiry',
					output: { kind: 'handoff', summary: 'Project review' },
				},
			];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'Ask an engineer');
			const card = page.locator('.g-handoff');
			const consent = card.getByRole('checkbox');
			const submit = card.locator('button[type=submit]');
			await expect(submit).toBeDisabled();
			await expect(submit).toHaveCSS('opacity', '1');
			const address = card.locator('.g-handoff-email');
			await expect(address).toBeVisible();
			await expect(address).toHaveText(
				lang === 'de'
					? 'Geschäftliche E-Mail-Adresse'
					: 'Business email'
			);
			await card.getByRole('textbox').fill('review@example.invalid');
			await expect(address).toBeVisible();
			for (const size of [viewport, { width: 320, height: 568 }]) {
				await page.setViewportSize(size);
				const fits = await card.evaluate((el) => {
					const box = (selector: string) =>
						el.querySelector(selector)!.getBoundingClientRect();
					const check = box('input[type=checkbox]');
					const email = box('input[type=email]');
					const label = box('.g-handoff-consent');
					const title = el.querySelector('.g-handoff-email')!;
					const titleBox = title.getBoundingClientRect();
					const action = box('button[type=submit]');
					return (
						title.textContent!.trim().length > 0 &&
						titleBox.height >= 16 &&
						titleBox.bottom + 5 <= email.top &&
						title.scrollWidth <= title.clientWidth &&
						check.width >= 20 &&
						check.height >= 20 &&
						label.height >= 44 &&
						label.top - email.bottom >= 12 &&
						action.top - label.bottom >= 12 &&
						action.height >= 44 &&
						Math.abs(action.left - email.left) < 1 &&
						Math.abs(action.right - email.right) < 1 &&
						el.scrollWidth <= el.clientWidth
					);
				});
				expect(fits).toBe(true);
			}
			await consent.check();
			await expect(submit).toBeEnabled();
			await consent.uncheck();
			await expect(submit).toBeDisabled();
		}
	);
	test(
		tag + ' product cards and comparison columns fit their workspace',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang), comparison];
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'saj');
			const cards = page.locator('.g-pcard');
			await expect(cards).toHaveCount(3);
			const rects = await cards.evaluateAll((nodes) =>
				nodes.map((node) => node.getBoundingClientRect())
			);
			expect(
				rects.every(
					(rect) => rect.left >= 0 && rect.right <= viewport.width
				)
			).toBe(true);
			if (viewport.width === 390) {
				expect(rects[1]!.top).toBeGreaterThanOrEqual(rects[0]!.bottom);
			} else {
				expect(rects[1]!.left).toBeGreaterThanOrEqual(rects[0]!.right);
				expect(rects[1]!.top).toBe(rects[0]!.top);
			}
			await expect(page.locator('.g-cmp-tbl thead th')).toHaveCount(4);
			await expect(page.locator('.g-cmp-tbl tbody td')).toHaveText([
				'4P',
				'—',
				'3P',
			]);
			expect(
				await page
					.locator('.g-stream')
					.evaluate((node) => node.scrollWidth <= node.clientWidth)
			).toBe(true);
		}
	);
}

test('German card keeps values together and actions readable on a narrow phone', async ({
	page,
}) => {
	const state = await mockGenie(page, { width: 320, height: 568 });
	const product = {
		...item(),
		title: 'SAJ CHS2-50K-T6-X',
		sku: 'DLK-SAJ-CHS250KT6X',
		image_url: '/genie-test/chs2.png',
		key_specs: [
			{ label: 'AC-Leistung', value: '50 kW' },
			{ label: 'PV-Eingangsleistung', value: '100 kW' },
			{ label: 'Phasen', value: '3' },
		],
	};
	state.tools = [
		{ name: 'search_ci_products', output: { items: [product] } },
	];
	await page.route('**/genie-test/chs2.png', (route) =>
		route.fulfill({
			path: '../../plugins/linker-commerce/assets/solution-lp/media/hardware/saj-chs2.png',
		})
	);
	await page.goto(instance().url + '/de/genie/', {
		waitUntil: 'domcontentloaded',
	});
	await send(page, 'saj');
	const card = page.locator('.g-pcard');
	await expect(card).toBeVisible();
	await page.evaluate(() => document.fonts.ready);
	const img = card.locator('img');
	await img.evaluate((el: HTMLImageElement) => el.decode());
	expect((await img.boundingBox())!.height).toBeGreaterThanOrEqual(68);
	const rows = card.locator('dl > div');
	await expect(rows.locator('dd')).toHaveText(['50 kW', '100 kW', '3']);
	const layout = await card.evaluate((node) => {
		const size = (selector: string) =>
			parseFloat(
				getComputedStyle(node.querySelector(selector)!).fontSize
			);
		const actions = Array.from(
			node.querySelectorAll('.g-pcard-acts > *'),
			(e) => e.getBoundingClientRect()
		);
		return {
			readable:
				size('.g-pcard-sku') >= 11 &&
				size('dt') >= 12 &&
				size('dd') >= 13 &&
				size('.g-pcard-cta') >= 12 &&
				size('.g-pcard-draft') >= 12,
			fits:
				node.scrollWidth <= node.clientWidth &&
				actions.length === 2 &&
				actions.every(
					(a) =>
						a.height >= 44 && a.left >= 0 && a.right <= innerWidth
				),
			spaced:
				actions[1]!.left - actions[0]!.right >= 7 ||
				actions[1]!.top - actions[0]!.bottom >= 7,
			rows: Array.from(node.querySelectorAll('dd')).every((value) => {
				const label =
						value.previousElementSibling!.getBoundingClientRect(),
					box = value.getBoundingClientRect();
				return (
					box.left - label.right >= 7 &&
					Math.abs(box.top - label.top) < 2 &&
					box.height <= 21
				);
			}),
		};
	});
	expect(layout).toEqual({
		readable: true,
		fits: true,
		spaced: true,
		rows: true,
	});
});
