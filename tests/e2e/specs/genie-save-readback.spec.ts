/** A native addition must survive navigation from the assistant to the actual Woo draft. */
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { instance, loginLink, wp } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { sendDockTurn } from '../lib/genie';
import { matrix } from '../lib/genieMock';
for (const { viewport, lang, tag, workspace } of matrix) {
	test(
		tag +
			' approved customer reopens confirmed equipment from their stored conversation and Woo draft',
		async ({ page }) => {
			const email = 'genie-draft-' + randomUUID() + '@example.test';
			const id = Number(
				wp([
					'eval',
					`
 if ('local' !== wp_get_environment_type() || !defined('LINKER_LOCAL_MAIL_DIR')) throw new RuntimeException('Local sink required');
 $id=wp_insert_user(['user_login'=>'${email}','user_email'=>'${email}','user_pass'=>wp_generate_password(),'role'=>'customer']);
 if(is_wp_error($id))throw new RuntimeException('Cannot create local customer');
 update_user_meta($id,'linker_approval_status','approved'); echo $id;
 `,
				]).trim()
			);
			expect(id).toBeGreaterThan(0);
			try {
				await seedConsentCookies(page.context());
				await page.setViewportSize(viewport);
				await page.goto(loginLink(undefined, email));
				await page.goto(instance().url + workspace);
				await page.locator('.g-comp-in').fill('SAJ H2-10K-T3');
				const result = await sendDockTurn(page);
				const product = result.outputs
					.flatMap((output) => output.items ?? [])
					.find((row) => row.product_id === 4107);
				expect(product).toBeDefined();
				const card = page
					.locator('.g-pcard')
					.filter({ hasText: 'H2-10K-T3' })
					.first();
				const [write] = await Promise.all([
					page.waitForResponse((response) =>
						new URL(response.url()).pathname.endsWith(
							'/genie/draft'
						)
					),
					card.locator('.g-pcard-draft').click(),
				]);
				expect(write.ok()).toBe(true);
				expect(write.request().postDataJSON()).toMatchObject({
					conversation_id: result.conversationId,
					product_id: 4107,
				});
				expect((await write.json()).items).toEqual(
					expect.arrayContaining([
						expect.objectContaining({ id: 4107, quantity: 1 }),
					])
				);
				await expect(card.locator('.g-pcard-draft')).toContainText('✓');
				await page.reload();
				await expect(card.locator('.g-pcard-draft')).toBeDisabled();
				if (viewport.width === 390)
					await page.locator('.g-head .g-ws-rail-btn').click();
				await expect(page.locator('.g-draft-row')).toContainText(
					'H2-10K-T3'
				);
				await page.locator('.g-draft-box a').click();
				await expect(page).toHaveURL(
					instance().url +
						(lang === 'de' ? '/de/loesungsentwurf/' : '/cart/')
				);
				await expect(page.locator('#tv-storefront-cart')).toContainText(
					'H2-10K-T3'
				);
			} finally {
				wp(['user', 'delete', String(id), '--yes']);
			}
		}
	);
}
