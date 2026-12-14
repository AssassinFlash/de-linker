/** Rendered line breaks matter even when the form has no horizontal overflow. */
import { expect, test, type Locator } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

const routes = [
	'/contact/',
	'/de/kontakt/',
	'/proforma-request/',
	'/de/proforma-anfrage/',
];

async function checkLines(fieldset: Locator, contact: boolean) {
	const failures = await fieldset.evaluate((root, hasNote) => {
		const errors: string[] = [];
		function checkWords(el: Element) {
			const text = el.firstChild;
			if (!text || text.nodeType !== Node.TEXT_NODE)
				throw new Error('Missing label text');
			const range = document.createRange();
			for (const hit of (text.textContent ?? '').matchAll(
				/\S+(?: \/(?= ))?/g
			)) {
				range.setStart(text, hit.index!);
				range.setEnd(text, hit.index! + hit[0].length);
				const lines = new Set(
					Array.from(range.getClientRects(), (r) => Math.round(r.top))
				);
				if (lines.size !== 1) errors.push(hit[0]);
			}
		}
		if (hasNote) {
			const note = root
				.closest('form')!
				.querySelector('.linker-contact-files')!;
			checkWords(note.querySelector('a[href^="mailto:"]')!);
			const link = note.querySelector('a:last-of-type')!;
			const lastLine = Array.from(link.getClientRects()).at(-1)!;
			const punctuation = document.createRange();
			punctuation.selectNodeContents(note.lastChild!);
			if (punctuation.getBoundingClientRect().top >= lastLine.bottom)
				errors.push('orphan punctuation');
		}
		const legend = root.querySelector('legend')!;
		checkWords(legend);
		const optional = legend.querySelector('small')!;
		checkWords(optional);
		const labels = root.querySelectorAll('label');
		const bounds = root.getBoundingClientRect();
		const heading = legend.getBoundingClientRect();
		for (const part of [heading, ...optional.getClientRects()]) {
			if (part.left < bounds.left - 1 || part.right > bounds.right + 1)
				errors.push('legend overflow');
		}
		const boxes: DOMRect[] = [];
		const rem = parseFloat(
			getComputedStyle(document.documentElement).fontSize
		);
		for (const label of labels) {
			checkWords(label.querySelector('span')!);
			const box = label.getBoundingClientRect();
			const copy = document.createRange();
			copy.selectNodeContents(label.querySelector('span')!);
			const ink = copy.getBoundingClientRect();
			if (ink.top < box.top - 1 || ink.bottom > box.bottom + 1)
				errors.push('clipped choice');
			// The shared form controls specify 8px gaps. Permit subpixel rounding.
			if (
				box.top - heading.bottom < 7 ||
				boxes.some(
					(peer) =>
						Math.max(
							box.top - peer.bottom,
							peer.top - box.bottom,
							box.left - peer.right,
							peer.left - box.right
						) < 7
				)
			)
				errors.push('crowded choices');
			boxes.push(box);
			// The discovery group uses a full row below its 23rem container breakpoint.
			if (bounds.width < 23 * rem && bounds.width - box.width > 1)
				errors.push('misaligned choice');
			// The common form control target is 44 CSS pixels.
			if (
				box.width < 44 ||
				box.height < 44 ||
				box.left < bounds.left - 1 ||
				box.right > bounds.right + 1 ||
				label.scrollWidth > label.clientWidth + 1
			)
				errors.push('target size');
		}
		if (document.documentElement.scrollWidth > window.innerWidth + 1)
			errors.push('page overflow');
		return errors;
	}, contact);
	expect(failures).toEqual([]);
}

function selection(fieldset: Locator) {
	return fieldset.evaluate((el) => {
		for (const radio of el.querySelectorAll<HTMLInputElement>(
			'input[type="radio"]'
		)) {
			if (radio.validity.valueMissing) {
				throw new Error(
					'The optional discovery question blocks submission'
				);
			}
		}
		return new FormData(el.closest('form')!).getAll('heard_from');
	});
}

for (const route of routes) {
	test(
		'Public form keeps the email and discovery labels readable on ' + route,
		async ({ context, page }) => {
			const contact =
				route.includes('contact') || route.includes('kontakt');
			await seedConsentCookies(context);
			await page.setViewportSize({ width: 390, height: 844 });
			await page.goto(instance().url + route);
			const fieldset = page.locator('.lk-heard-from');
			await expect(fieldset).toBeVisible();
			const options = fieldset.getByRole('radio');
			const ai = fieldset.locator('[value="ai_search"]');
			const other = fieldset.locator('[value="other"]');
			await expect(options).toHaveCount(6);
			await page.evaluate(() => document.fonts.ready);
			await expect(fieldset.locator('legend small')).toBeVisible();
			expect(await selection(fieldset)).toEqual([]);
			// Exercise the single/two-column boundary in both directions in the same tab.
			for (const width of [
				320, 360, 390, 430, 760, 761, 760, 801, 1440,
			]) {
				await page.setViewportSize({ width, height: 844 });
				if (width !== 320)
					expect(await selection(fieldset)).toEqual(['ai_search']);
				await checkLines(fieldset, contact);
				await other.press('Space');
				await expect(other).toBeFocused();
				await expect(other).toBeChecked();
				await checkLines(fieldset, contact);
				await ai.check();
				await expect(ai).toBeChecked();
				await expect(other).not.toBeChecked();
				expect(await selection(fieldset)).toEqual(['ai_search']);
				await checkLines(fieldset, contact);
			}
			await ai.click();
			await expect(ai).not.toBeChecked();
			expect(await selection(fieldset)).toEqual([]);
		}
	);
}
