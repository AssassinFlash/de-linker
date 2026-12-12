import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import { matrix, mockGenie, completed, send } from '../lib/genieMock';

for (const { tag, workspace, viewport } of matrix) {
	test(
		tag +
			' safe Markdown remains readable across long replies and restores without replaying the model',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.text =
				'## SAJ\n\n- **50 kW**\n- [Manual](/manual.pdf#page=7)\n- [Model](https://de-linker.com/product/chs2/)\n\n[tracking](https://third-party.example/a) [campaign](/commercial-energy-storage/) [unsafe](javascript:alert) ![pixel](https://third-party.example/pixel)';
			const remote: string[] = [];
			await page.route('https://third-party.example/**', (route) => {
				remote.push(route.request().url());
				return route.abort();
			});
			await page.emulateMedia({ reducedMotion: 'reduce' });
			await page.goto(instance().url + workspace, {
				waitUntil: 'domcontentloaded',
			});
			await send(page, 'SAJ');
			const reply = page.locator('.g-turn-ai').first();
			await expect(reply.locator('h2')).toHaveText('SAJ');
			await expect(reply.locator('li')).toHaveCount(3);
			await expect(reply.locator('strong')).toHaveText('50 kW');
			await expect(reply.locator('a')).toHaveCount(2);
			await expect(
				reply.getByRole('link', { name: 'Manual' })
			).toHaveAttribute('href', '/manual.pdf#page=7');
			await expect(
				reply.getByRole('link', { name: 'Model' })
			).toHaveAttribute('rel', 'noopener noreferrer');
			await expect(reply.locator('a').first()).toHaveCSS(
				'text-decoration-line',
				'underline'
			);
			expect(remote).toHaveLength(0);
			state.messages.push(
				{
					id: 'new-user',
					role: 'user',
					parts: [{ type: 'text', text: 'details' }],
				},
				completed(
					'long',
					Array.from(
						{ length: 48 },
						(_, i) => '### Section ' + i + '\n\n' + state.text
					).join('\n\n'),
					[]
				)
			);
			await page.reload({ waitUntil: 'domcontentloaded' });
			await expect(page.locator('.g-turn-ai h3')).toHaveCount(48);
			const stream = page.locator('.g-stream');
			await stream.evaluate((node) => {
				node.scrollTop = 0;
			});
			await expect(reply.locator('h2')).toBeInViewport();
			await expect(page.locator('.g-comp-in')).toBeInViewport();
			expect(state.requests).toHaveLength(1);
			expect(remote).toHaveLength(0);
		}
	);
}
