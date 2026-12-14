/** Read all model values without scrolling sideways inside the conversation. */
import { expect, test } from '@playwright/test';
import { mockGenie, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

function alignmentErrors(node: Element) {
	const wrapper = node.closest('.g-cmp-wrap')!;
	const bounds = wrapper.getBoundingClientRect();
	const errors = new Set<string>();
	const header = [...node.querySelectorAll('thead th')].slice(1);
	const paired = header.length === 4 && wrapper.clientWidth <= 420;
	const columns = paired ? 2 : header.length;
	for (const element of node.querySelectorAll<HTMLElement>(
		'caption,th,td,a'
	)) {
		const box = element.getBoundingClientRect();
		if (box.width === 0 && element.matches('thead th:first-child'))
			continue;
		if (
			!box.width ||
			box.left < bounds.left - 1 ||
			box.right > bounds.right + 1 ||
			element.scrollWidth > element.clientWidth + 1 ||
			element.scrollHeight > element.clientHeight + 1
		)
			errors.add('clipped ' + element.tagName);
		if (element.tagName !== 'A') continue;
		if (box.width < 44 || box.height < 44) errors.add('link target');
		const text = document.createRange();
		text.selectNodeContents(element);
		if (text.getClientRects().length > 3) errors.add('broken model number');
	}
	for (const row of node.querySelectorAll('tbody tr')) {
		const cells = [...row.querySelectorAll('td')];
		for (const [i, cell] of cells.entries()) {
			const name = header[i]!;
			const h = name.getBoundingClientRect(),
				b = cell.getBoundingClientRect();
			if (Math.abs(b.x - h.x) > 1 || Math.abs(b.width - h.width) > 1)
				errors.add('wrong column');
			const first = cells[i - (i % columns)]!.getBoundingClientRect();
			if (
				Math.abs(b.y - first.y) > 1 ||
				Math.abs(b.bottom - first.bottom) > 1
			)
				errors.add('different baselines');
			if (
				paired &&
				(!getComputedStyle(cell, '::before').content.includes(
					name.textContent!.trim()
				) ||
					b.width < 125)
			)
				errors.add('ambiguous value');
		}
	}
	if (bounds.left < 0 || bounds.right > innerWidth) errors.add('beyond page');
	return [...errors];
}

// Stop midway through the first parameter, while the header is pinned.
function headerGap(node: Element) {
	const stream = node.closest('.g-stream')!;
	const header = node.querySelector('thead')!;
	const row = node.querySelector('tbody tr')!;
	const top = stream.getBoundingClientRect().top;
	const bottom = header.getBoundingClientRect().height;
	stream.scrollTop += row.getBoundingClientRect().top - top - bottom + 32;
	return Math.abs(header.getBoundingClientRect().top - top);
}

const models = [
	'GW125/261-ESA-LCN-G10',
	'CHS2-50K-T6-X',
	'GW100K-ET-G10',
	'CB2-100.3-HV5',
];
for (const lang of ['en', 'de'] as const)
	for (const count of [2, 3, 4]) {
		test(
			lang +
				' comparison of ' +
				count +
				' models keeps headers aligned with values',
			async ({ page }) => {
				const de = lang === 'de',
					dock = count === 2;
				const used = models.slice(0, count);
				const state = await mockGenie(page, {
					width: 390,
					height: 844,
				});
				state.text = '';
				const labels = de
					? [
							'Anwendung',
							'Maximale PV-Eingangsleistung (kW)',
							'Energiebereich (kWh)',
						]
					: [
							'Application',
							'Maximum PV input power (kW)',
							'Energy range (kWh)',
						];
				labels.push(...labels, de ? 'Phasen' : 'Phases');
				const rows = labels.map((parameter, j) => ({
					parameter,
					values: Object.fromEntries(
						used.map((model, i) => [
							model,
							j === 0
								? de
									? 'Gewerbe'
									: 'Commercial'
								: j === 1
									? i === 1
										? '—'
										: String(120 + i)
									: de
										? '57,3–100,3'
										: '57.3–100.3',
						])
					),
				}));
				state.tools = [
					{
						name: 'compare_ci_products',
						output: {
							models: used.map((model, i) => ({
								model,
								canonical_url: '/product/model-' + i + '/',
							})),
							rows,
						},
					},
				];
				const path = dock
					? de
						? '/de/kontakt/'
						: '/contact/'
					: de
						? '/de/genie/'
						: '/genie/';
				await page.goto(instance().url + path, {
					waitUntil: 'domcontentloaded',
				});
				if (dock)
					await page
						.locator('a.linker-form-assistant')
						.first()
						.click();
				await send(page, de ? 'Vergleichen' : 'Compare');
				const table = page.locator('.g-cmp-tbl');
				await expect(table).toBeVisible();
				await expect(
					page.getByText(
						de ? 'Technischer Vergleich' : 'Technical comparison',
						{ exact: true }
					)
				).toHaveCount(1);
				await expect(table.locator('thead a')).toHaveText(used);
				await expect(table.locator('tbody th')).toHaveText(labels);
				await expect(table.locator('tbody td')).toHaveText(
					rows.flatMap((row) =>
						used.map((model) => row.values[model]!)
					)
				);
				await page.evaluate(() => document.fonts.ready);
				for (const [width, height] of [
					[390, 844],
					[320, 568],
					[568, 320],
					[768, 960],
					[980, 740],
					[1440, 900],
				] as const) {
					await page.setViewportSize({ width, height });
					await expect.soft
						.poll(() => table.evaluate(alignmentErrors), {
							timeout: 1400,
							message: width + 'px comparison columns',
						})
						.toEqual([]);
					if (width === 320 && count !== 4)
						await expect
							.poll(() => table.evaluate(headerGap), {
								timeout: 1200,
							})
							.toBeLessThanOrEqual(1);
				}
			}
		);
	}
