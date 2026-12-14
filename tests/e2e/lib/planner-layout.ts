import { expect, type Page } from '@playwright/test';

/** Check the rendered controls after fonts settle. Page width alone misses collisions. */
export async function expectPlannerLayout(
	page: Page,
	view: 'entry' | 'review'
) {
	await page.evaluate(() => document.fonts.ready.then(() => undefined));
	const issues = await page.evaluate((stage) => {
		const results: string[] = [];
		const find = (selector: string, node: ParentNode = document) =>
			[...node.querySelectorAll<HTMLElement>(selector)].filter(
				(element) => element.getClientRects().length
			);
		const root = find(
			stage === 'entry'
				? '.sc-direction-fields'
				: '.sc-preliminary-review'
		)[0];
		if (!root) return ['missing visible ' + stage];
		const visible = (selector: string) => find(selector, root);
		const rect = (node: Element) => node.getBoundingClientRect();
		if (document.documentElement.scrollWidth > innerWidth)
			results.push('viewport overflow');

		if (stage === 'entry') {
			const fields = visible('.sc-fields > .sc-field');
			if (!fields.length) results.push('missing entry fields');
			const rows = new Map<number, number>();
			for (const field of fields) {
				const input = find('input:not([type=hidden]),select', field)[0];
				const label = find('span', field)[0];
				if (!input || !label) continue;
				const box = rect(input);
				const row = Math.round(rect(field).top);
				const previous = rows.get(row);
				if (box.top - rect(label).bottom < 5)
					results.push('label touches ' + input.getAttribute('name'));
				if (previous !== undefined && Math.abs(previous - box.top) > 2)
					results.push('controls in a row are misaligned');
				rows.set(row, box.top);
				if (innerWidth <= 430 && box.width < innerWidth - 110)
					results.push('narrow mobile control');
			}
		} else {
			for (const button of visible(
				'.linker-inquiry-stepper button, .sc-inquiry-contacts a, .sc-review-actions button'
			)) {
				const box = rect(button);
				if (box.width < 44 || box.height < 44)
					results.push('undersized inquiry action');
			}
			for (const code of visible('.linker-inquiry-sku')) {
				const name = code.previousElementSibling;
				if (name && rect(code).top - rect(name).bottom < 3)
					results.push('model and identifier touch');
			}
			const alert = visible('.sc-inquiry-fields > [role="alert"]')[0];
			const form = visible('form.linker-inquiry-form')[0];
			if (
				form &&
				alert &&
				Math.max(
					rect(alert).top - rect(form).bottom,
					rect(form).top - rect(alert).bottom
				) < 16
			)
				results.push('recovery message touches the form');
		}
		const launcher = find('.linker-genie-open[aria-expanded="false"]').find(
			(node) => getComputedStyle(node).visibility === 'visible'
		);
		if (launcher) {
			const dock = rect(launcher);
			const buttons = visible(
				'button,input:not([type=hidden]),select,textarea,summary'
			);
			if (
				buttons.some((node) => {
					const box = rect(node);
					return (
						box.left < dock.right &&
						box.right > dock.left &&
						box.top < dock.bottom &&
						box.bottom > dock.top
					);
				})
			)
				results.push('Genie covers a control');
		}
		return results;
	}, view);
	expect(issues).toEqual([]);
}
