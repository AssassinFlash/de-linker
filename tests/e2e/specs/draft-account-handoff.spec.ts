/** A quantity typed as a guest must reach the customer's own inquiry. */
import { expect, test, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { openHeaderAccount } from '../lib/account-entry';
import { seedConsentCookies } from '../lib/consent';
import {
	applyTurnstileProfile,
	instance,
	REPO_ROOT,
	wp,
} from '../lib/instance';
import { submitRegistration } from '../lib/turnstile';

const fixture = join(REPO_ROOT, 'tests/e2e/fixtures/pending-account.php');
const run = (...args: string[]) => wp(['eval-file', fixture, ...args]);
const read = () => JSON.parse(run('read'));
const password = 'Fixture-Solar-2026!x';
const output = join(REPO_ROOT, '.scratch/e2e-shots/draft-account');
let restore: (() => void) | undefined;
test.beforeAll(() => {
	restore = applyTurnstileProfile();
	mkdirSync(output, { recursive: true });
});
test.afterAll(() => restore?.());

async function register(page: Page, email: string, account: string) {
	await page.locator('#billing_company').fill('Solar Draft Example GmbH');
	await page
		.locator('label.radio[for="linker_customer_role_installer"]')
		.click();
	await page.selectOption('#billing_country', 'DE');
	await page.fill('#linker_company_website', 'solar-draft.example');
	await page.locator('[data-next]').click();
	await page.fill('#billing_first_name', 'Maria');
	await page.fill('#billing_last_name', 'Test');
	await page.fill('#reg_email', email);
	await page.fill('#reg_password', password);
	await submitRegistration(page, instance().url + account);
}

for (const flow of ['login', 'register'] as const) {
	const de = flow === 'register';
	const account = de ? '/de/mein-konto/' : '/my-account/';
	const cart = de ? '/de/loesungsentwurf/' : '/cart/';
	const product = de
		? '/de/produkt/saj-h2-10k-t3/'
		: '/product/saj-h2-10k-t3/';
	test(`guest draft survives ${flow} and arrives on one inquiry`, async ({
		page,
	}) => {
		const base = instance().url;
		const login = 'e2e-draft-' + flow + '-' + Date.now();
		const email = login + '@example.test';
		const shot = async (state: string) =>
			page.screenshot({
				path: join(output, flow + '-' + state + '.png'),
				animations: 'disabled',
			});
		await page.setViewportSize(
			de ? { width: 390, height: 844 } : { width: 1440, height: 900 }
		);
		page.setDefaultTimeout(18000);
		await seedConsentCookies(page.context());
		run('setup', email);
		try {
			if (flow === 'login') {
				const created = wp([
					'eval',
					`$id=wp_insert_user(['user_login'=>'${login}','user_email'=>'${email}','user_pass'=>'${password}','role'=>'customer']);` +
						"if(is_wp_error($id)) throw new RuntimeException('fixture customer');" +
						"update_user_meta($id,'linker_approval_status','pending');echo $id;",
				]);
				expect(Number(created)).toBeGreaterThan(0);
			}
			await page.goto(base + product);
			const add = page
				.locator('.pdp-purchase a[href*="add-to-cart="]')
				.first();
			const id = Number(
				new URL(
					await add.evaluate((el) => (el as HTMLAnchorElement).href)
				).searchParams.get('add-to-cart')
			);
			expect(id).toBeGreaterThan(0);
			await add.click();
			const qty = page.locator('.woocommerce-cart-form input.qty');
			await expect(qty).toHaveValue('1');
			await qty.fill('3');
			await qty.press('Tab');
			const controls = page.locator(
				'.cart_item .linker-price-entries:visible a'
			);
			await expect(controls).toHaveCount(2);
			await page.locator('.cart_item').scrollIntoViewIfNeeded();
			await page.evaluate(async () => {
				await document.fonts.ready;
			});
			await page
				.locator('.cart_item .product-thumbnail img')
				.evaluateAll((images) =>
					Promise.all(
						images.map((image) =>
							(image as HTMLImageElement).decode()
						)
					)
				);
			await shot('edit');
			const buttons = await controls.evaluateAll((nodes) =>
				nodes.map((node) => {
					const box = node.getBoundingClientRect();
					return {
						left: box.left,
						top: box.top,
						right: box.right,
						bottom: box.bottom,
						width: box.width,
						height: box.height,
					};
				})
			);
			const [first, second] = buttons;
			if (!first || !second)
				throw new Error('Guest draft actions missing');
			expect(
				Math.min(
					...buttons.map((box) => Math.min(box.width, box.height))
				)
			).toBeGreaterThanOrEqual(44);
			expect(
				Math.max(second.left - first.right, second.top - first.bottom)
			).toBeGreaterThanOrEqual(8);
			expect(
				await page.evaluate(() => document.documentElement.scrollWidth)
			).toBeLessThanOrEqual(page.viewportSize()!.width);
			if (flow === 'register') {
				await page
					.locator('.linker-login-box .linker-create-account')
					.click();
				await register(page, email, account);
			} else {
				await openHeaderAccount(page, account);
				await page.fill('#username', login);
				await page.fill('#password', password);
				await page.locator('button[name="login"]').click();
			}
			await expect(page.locator('.linker-account-main')).toBeVisible();
			const customer = read();
			expect(customer.user).toBeGreaterThan(0);
			expect(customer.orders).toHaveLength(0);
			const header = page.locator('#tv-header-v2');
			const cartLink = header.locator(
				`a.tv-header-cart-link[href$="${cart}"]:visible`
			);
			if (!(await cartLink.count()))
				await header.locator('#tv-mobile-toggle').click();
			await cartLink.click();
			await expect(page).toHaveURL(base + cart);
			await page.reload();
			await shot('returned');
			const item = page.locator('tr.cart_item');
			await expect(
				item.locator('.linker-price-note:visible')
			).toHaveCount(1);
			const quantityBox = await qty.boundingBox();
			const removeBox = await item
				.locator('.product-remove a')
				.boundingBox();
			expect(Math.abs(quantityBox!.y - removeBox!.y)).toBeLessThanOrEqual(
				3
			);
			expect(
				removeBox!.x - quantityBox!.x - quantityBox!.width
			).toBeGreaterThanOrEqual(8);
			await expect(qty).toHaveCount(1);
			await expect(qty).toHaveValue('3', { timeout: 2500 });
			await page
				.locator('.wc-proceed-to-checkout button[name="proceed"]')
				.click();
			const form = page.locator('form.linker-inquiry-form');
			await expect(form).toBeVisible();
			await expect(
				page.locator('.linker-inquiry-line input.qty')
			).toHaveValue('3');
			await form
				.locator('[name="message"]')
				.fill('Check three units on this test inquiry.');
			await form.locator('[name="consent"]').check();
			await form.locator('[type="submit"]').click();
			await expect(page.locator('.linker-form-success')).toBeVisible({
				timeout: 35000,
			});
			await shot('sent');
			const submitted = read();
			expect(submitted.orders).toEqual([
				{
					customer: customer.user,
					status: 'inquiry-received',
					items: 3,
				},
			]);
			// The German item has its own page ID. Woo stores the canonical product.
			const canonical = Number(
				wp(['eval', `echo (int) pll_get_post(${id},'en');`])
			);
			expect(canonical).toBeGreaterThan(0);
			const products = JSON.parse(
				wp([
					'eval',
					`$orders=wc_get_orders(['customer_id'=>${Number(customer.user)},'limit'=>2]);echo wp_json_encode(array_map(static fn($o)=>array_values(array_map(static fn($i)=>[$i->get_product_id(),$i->get_quantity()],$o->get_items())),$orders));`,
				])
			);
			expect(products).toEqual([[[canonical, 3]]]);
		} finally {
			run('cleanup');
		}
	});
}
