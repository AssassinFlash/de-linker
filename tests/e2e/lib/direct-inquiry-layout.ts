import { expect, type Page } from '@playwright/test';

/** Exercise the long panel after its last contact is in view. A page can
 * have zero horizontal overflow and still hide its only close action. */
export async function expectDirectInquiryLayout(page: Page) {
	const dialog = page.locator('#lk-direct-inquiry-dialog[open]');
	await expect(dialog).toBeVisible();
	await page.evaluate(() => document.fonts.ready.then(() => undefined));
	await dialog
		.locator('.lk-inq-desks a')
		.last()
		.evaluate((e) =>
			e.scrollIntoView({ block: 'end', behavior: 'instant' })
		);
	const result = await dialog.evaluate((d) => {
		const errors: string[] = [];
		const box = (e: Element) => e.getBoundingClientRect();
		const bounds = box(d);
		const controls = [
			...d.querySelectorAll<HTMLElement>(
				'button, .lk-inq-consent, .lk-inq-desks a, [data-inq-wa-launch]'
			),
		].filter((e) => e.getClientRects().length);
		const close = d.querySelector('[data-inq-close]')!;
		const cross = box(close);
		if (
			bounds.left < 0 ||
			bounds.right > innerWidth ||
			d.scrollWidth > d.clientWidth + 1
		)
			errors.push('outside dialog');
		if (
			cross.top < 0 ||
			cross.bottom > innerHeight ||
			!close.contains(
				document.elementFromPoint(
					cross.x + cross.width / 2,
					cross.y + cross.height / 2
				)
			)
		)
			errors.push('close hidden');
		if (controls.some((e) => box(e).width < 44 || box(e).height < 44))
			errors.push('small target');
		const chips = [...d.querySelectorAll('[data-inq-scope]')];
		for (let i = 1; i < chips.length; i++) {
			const a = box(chips[i - 1]!),
				b = box(chips[i]!);
			if (
				a.width &&
				b.width &&
				Math.max(b.top - a.bottom, b.left - a.right) < 7
			)
				errors.push('choices crowded');
		}
		const choices = d.querySelectorAll('.lk-inq-choice');
		if (
			d.querySelector('[data-inq-panel="wa"]:not([hidden])') &&
			choices.length !== 2
		)
			errors.push('missing native picker labels');
		for (const select of d.querySelectorAll<HTMLSelectElement>(
			'.lk-inq-choice select'
		)) {
			if (!select.getClientRects().length) continue;
			const text = select.nextElementSibling;
			if (
				!text ||
				text.textContent !== select.value ||
				text.scrollWidth > text.clientWidth + 1 ||
				text.scrollHeight > text.clientHeight + 1 ||
				box(select).height < box(text).height - 1
			) {
				errors.push('selected code is clipped');
			}
		}
		const actions = [...d.querySelectorAll('.lk-inq-actions button')];
		if (
			innerWidth <= 430 &&
			actions.length === 2 &&
			box(actions[0]!).height
		) {
			const a = box(actions[0]!);
			const b = box(actions[1]!);
			if (
				b.top - a.bottom < 10 ||
				a.width < bounds.width - 52 ||
				b.width < bounds.width - 52
			)
				errors.push('actions squeezed');
		}
		return errors;
	});
	expect(result).toEqual([]);
}
