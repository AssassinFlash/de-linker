import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { instance, loginLink, wp } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { matrix, mockGenie, productTool } from '../lib/genieMock';
import { sendDockTurn } from '../lib/genie';

for (const { tag, lang, viewport } of matrix) {
	test(
		tag +
			' PDP carries the canonical product and speaks the AI disclosure once',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang)];
			const url =
				instance().url +
				(lang === 'de'
					? '/de/produkt/saj-h2-10k-t3/'
					: '/product/saj-h2-10k-t3/');
			await page.goto(url, { waitUntil: 'domcontentloaded' });
			await expect(page.locator('[data-pdp-ask]')).toHaveCount(1);
			const opener = page.locator('[data-pdp-ask]');
			await opener.click();
			await expect(page.locator('.g-pcard')).toHaveCount(3);
			expect(state.requests).toHaveLength(1);
			expect(state.requests[0]?.page_context).toMatchObject({
				type: 'product',
				product_id: 4107,
			});
			expect(state.caps[0]?.page).toMatchObject({
				type: 'product',
				product_id: 4107,
			});
			const disclosure =
				lang === 'de'
					? /Sie chatten mit einem KI-System/
					: /You're chatting with an AI system/;
			await expect(
				page
					.locator('.g-stream .g-ai-card')
					.filter({ hasText: disclosure })
			).toHaveCount(1);
			const dialog = page.locator('.g-dialog');
			expect(
				await dialog.evaluate((node) => node.matches(':modal'))
			).toBe(viewport.width === 390);
			await page.locator('.g-comp-in').focus();
			if (viewport.width === 390) {
				for (let index = 0; index < 11; index++) {
					await page.keyboard.press('Tab');
					expect(
						await dialog.evaluate((node) =>
							node.contains(
								(node.getRootNode() as ShadowRoot).activeElement
							)
						)
					).toBe(true);
				}
			}
			await page.keyboard.press('Escape');
			await expect(dialog).toBeHidden();
			await expect(opener).toBeFocused();
			await page.reload({ waitUntil: 'domcontentloaded' });
			await page.evaluate(() =>
				window.dispatchEvent(
					new CustomEvent('linker-genie-ask', {
						detail: { refresh: true },
					})
				)
			);
			await expect(page.locator('.g-pcard')).toHaveCount(3);
			expect(state.requests).toHaveLength(1);
		}
	);
}

test('R7 identifies only the authenticated customer’s own inquiry', async ({
	page,
}) => {
	const email = 'genie-status-' + randomUUID() + '@example.test';
	const record = JSON.parse(
		wp([
			'eval',
			`
 if ('local' !== wp_get_environment_type() || !defined('LINKER_LOCAL_MAIL_DIR')) throw new RuntimeException('Local sink required');
 $id=wp_insert_user(['user_login'=>'${email}', 'user_email'=>'${email}', 'user_pass'=>wp_generate_password(), 'role'=>'customer']);
 if(is_wp_error($id))throw new RuntimeException('Test account failed');
 $order=wc_create_order(['customer_id'=>$id]);
 $order->set_status('inquiry-received'); $order->save();
 echo wp_json_encode(['id'=>$id,'order'=>$order->get_id(),'number'=>(string)$order->get_order_number()]);
 `,
		]).trim()
	) as { id: number; order: number; number: string };
	try {
		await seedConsentCookies(page.context());
		await page.goto(loginLink(undefined, email));
		await page.goto(instance().url + '/my-account/');
		await page.evaluate(() =>
			window.dispatchEvent(
				new CustomEvent('linker-genie-ask', {
					detail: { refresh: true },
				})
			)
		);
		await page.locator('.g-comp-in').fill('What is my inquiry status?');
		const answer = await sendDockTurn(page);
		expect(answer.text).toContain('#' + record.number);
		expect(answer.text).toMatch(/Inquiry received/i);
		expect(answer.text).not.toMatch(/log ?in|sign ?in/i);
	} finally {
		wp([
			'eval',
			`$order=wc_get_order(${record.order}); if($order)$order->delete(true);`,
		]);
		wp(['user', 'delete', String(record.id), '--yes']);
	}
});
