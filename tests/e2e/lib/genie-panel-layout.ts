import { expect, type Page } from '@playwright/test';

/** Controls live in the Genie shadow root. A hit on the outer host alone
 * cannot distinguish a menu, a hidden composer, and the actual target. */
export async function expectGeniePanel(page: Page) {
	const shell = page.locator('.g-shell:visible');
	await expect(shell).toBeVisible();
	await page.evaluate(() => document.fonts.ready.then(() => undefined));
	const issues = await shell.evaluate((panel) => {
		const root = panel.getRootNode() as ShadowRoot;
		const errors: string[] = [];
		const box = (node: Element) => node.getBoundingClientRect();
		const welcome = panel.querySelector('.g-stream-inner > .g-ai-card');
		const stream = panel.querySelector('.g-stream');
		if (
			stream &&
			welcome &&
			!stream.querySelector('.g-turn-ai,.g-turn-user') &&
			box(welcome).top < box(stream).top - 1
		)
			errors.push('hidden welcome');
		const head = panel.querySelector('.g-head')!;
		const id = head.querySelector('.g-head-id')!;
		const actions = head.querySelector('.g-head-btns')!;
		if (
			actions.getClientRects().length &&
			Math.max(
				box(actions).left - box(id).right,
				box(actions).top - box(id).bottom
			) < 7
		)
			errors.push('title and actions touch');
		for (const el of root.querySelectorAll<HTMLElement>(
			'button, a[href], summary, textarea, input:not([type="hidden"],[type="file"],[type="checkbox"])'
		)) {
			if (
				!el.getClientRects().length ||
				getComputedStyle(el).visibility !== 'visible'
			)
				continue;
			const rect = box(el);
			const name = el.className || el.tagName;
			if (rect.width < 44 || rect.height < 44)
				errors.push('small ' + name);
			if (
				rect.left < -1 ||
				rect.right > innerWidth + 1 ||
				el.scrollWidth > el.clientWidth + 1
			)
				errors.push('wide ' + name);
			if (
				el.closest('.g-stream,.g-rail,.g-picks') ||
				(el.closest('.g-help nav') && root.activeElement !== el)
			)
				continue;
			const hit = root.elementFromPoint(
				rect.x + rect.width / 2,
				rect.y + rect.height / 2
			);
			if (!el.contains(hit)) errors.push('covered ' + name);
		}
		for (const el of root.querySelectorAll<HTMLElement>(
			'.g-shell,.g-stream,.g-help nav,.g-rail,.g-foot,.g-head'
		)) {
			if (el.scrollWidth > el.clientWidth + 1)
				errors.push('spill ' + el.className);
		}
		const input = panel.querySelector('.g-comp-in');
		if (input && box(input).width < 140) errors.push('narrow input');
		const error = panel.querySelector(':scope > .g-fault');
		if (error && box(error).top - box(head).bottom < 12)
			errors.push('error against header');
		return errors;
	});
	expect(issues).toEqual([]);
}
