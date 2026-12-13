import { test, expect } from '@playwright/test';
import { matrix, mockGenie, send } from '../lib/genieMock';
import { instance } from '../lib/instance';

for (const { tag, lang, viewport, workspace } of matrix) {
	test(
		tag + ' separates the same equipment across project revisions',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			const prompt =
				lang === 'de' ? 'Anfrage vorbereiten' : 'Prepare inquiry';
			state.tools = [
				{
					name: 'open_b2b_handoff_or_draft_inquiry',
					output: { kind: 'inquiry', summary: prompt },
				},
			];
			const projects = ['Halle Nord · R3', 'Halle Süd · R7'];
			const base = instance().url;
			await page.route(
				'**/wp-json/linker-ai/v1/genie/inquiry?*',
				(route) => {
					expect(route.request().method()).toBe('GET');
					return route.fulfill({
						json: {
							source: '51:2',
							conversation: state.id,
							account: null,
							lines: projects.map((project, index) => ({
								line_id: 'project-line-' + index,
								project,
								product_id: 4107,
								name: 'SAJ H2-10K-T3',
								sku: 'H2-10K-T3',
								quantity: index + 1,
								price_html: '',
								url: base + '/product/4107/',
							})),
							lines_digest: 'reviewed-project-lines',
							message: prompt,
							summary: prompt,
							sent: null,
							page_url: base + '/proforma-request/',
						},
					});
				}
			);
			await page.goto(base + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, prompt);
			const lines = page.locator('.linker-genie-inquiry__line:visible');
			await expect(lines).toHaveCount(2);
			await expect(lines.first()).toBeInViewport({
				ratio: 0.95,
				timeout: 3500,
			});
			await expect(lines.last()).toBeInViewport({
				ratio: 0.95,
				timeout: 3500,
			});
			for (const [index, project] of projects.entries()) {
				const row = lines.nth(index);
				await expect(
					row.getByText(project, { exact: true })
				).toBeVisible();
				await expect(row.locator('a')).toHaveAttribute(
					'href',
					base + '/product/4107/'
				);
				await expect(row).toContainText('× ' + (index + 1));
				expect(
					await row.evaluate((el) => el.scrollWidth - el.clientWidth)
				).toBeLessThanOrEqual(1);
			}
		}
	);
}
