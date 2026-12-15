import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { test, expect, type Page } from '@playwright/test';
import { instance, REPO_ROOT, wp } from '../lib/instance';
import { seedConsentCookies } from '../lib/consent';
import { challengeRequests } from '../lib/turnstile';

const fixture = join(REPO_ROOT, 'tests/e2e/fixtures/public-inquiry.php');
const run = (...args: string[]) => wp(['eval-file', fixture, ...args]);

async function checkContactReceipt(
	page: Page,
	source: string,
	topic: string,
	orderId: number,
	mobile: boolean
) {
	const detail = page.locator(
		'.linker-contact-receipt a.linker-form-primary'
	);
	await detail.click();
	expect(new URL(page.url()).pathname).toMatch(
		new RegExp('/' + orderId + '/$')
	);
	const origin = page.locator('a[data-inquiry-source]');
	await expect(origin).toHaveAttribute('href', source);
	expect((await origin.boundingBox())!.height).toBeGreaterThanOrEqual(44);
	const follow = page.locator('a[data-previous-inquiry]');
	if (topic !== 'support') {
		const service = new URL(
			(await follow.last().getAttribute('href'))!,
			page.url()
		);
		expect(service.searchParams.get('intent')).toBe('support');
		expect(service.searchParams.has('source')).toBe(false);
	}
	if (mobile) {
		await expect(
			page.locator('.linker-account-topic .linker-form-assistant')
		).toBeVisible();
		await expect(page.locator('.linker-genie-open')).toBeHidden();
	}
	await follow.first().click();
	const contact = page.locator('form.linker-contact-form');
	await expect(contact.locator('[name=regarding]')).toHaveValue(
		String(orderId)
	);
	await expect(contact.locator('[name=intent]')).toHaveValue(topic);
	await expect(
		contact.locator('.linker-contact-selection__summary a')
	).toHaveAttribute('href', source);
	const include = contact.locator('[name=linker_contact_selection]');
	await expect(include).toBeChecked();
	await include.uncheck();
	await expect(
		contact.locator('.linker-contact-selection__summary')
	).toBeHidden();
}

for (const role of ['pending', 'approved']) {
	for (const lang of ['en', 'de']) {
		for (const width of [1440, 390]) {
			test(`${role} ${lang} ${width} sends contact and product inquiries in the signed-in session`, async ({
				context,
				page,
			}) => {
				const name = 'qa-native-' + randomUUID();
				const email = name + '@example.test';
				const password = randomUUID();
				const site = instance();
				const de = lang === 'de';
				const where = (en: string, german: string) =>
					site.url + (de ? german : en);
				const customer = wp([
					'user',
					'create',
					name,
					email,
					'--role=customer',
					'--user_pass=' + password,
					'--porcelain',
				]).trim();
				if (!/^\d+$/.test(customer))
					throw new Error('Test customer creation failed');
				try {
					wp([
						'user',
						'meta',
						'update',
						customer,
						'linker_approval_status',
						role,
					]);
					wp([
						'user',
						'meta',
						'update',
						customer,
						'billing_first_name',
						'Alex',
					]);
					wp([
						'user',
						'meta',
						'update',
						customer,
						'billing_last_name',
						'Example',
					]);
					run('setup', email);
					await seedConsentCookies(context);
					await page.setViewportSize({
						width,
						height: width === 390 ? 844 : 900,
					});
					const challenges = challengeRequests(page);
					await page.goto(where('/my-account/', '/de/mein-konto/'));
					await page.locator('#username').fill(email);
					await page.locator('#password').fill(password);
					await page.locator('[name=login][type=submit]').click();
					await expect(page.locator('body')).toHaveClass(
						/\blogged-in\b/
					);
					let selected = 0;
					const partner = role === 'approved';
					const source = partner
						? where('/for-epc/', '/de/fuer-epc/')
						: where('/faq-download/', '/de/faq-dokumente/');
					const topic = partner ? 'partnership' : 'support';
					for (const door of ['contact', 'inquiry']) {
						if (door === 'contact') {
							await page.goto(source);
							if (partner) {
								await page
									.locator(
										'a[href*="intent=project"][href*="source="]:visible'
									)
									.first()
									.click();
								await page
									.locator('#linker-contact-intent')
									.selectOption(topic);
							} else {
								await page
									.locator('#linker-library-tab-faq')
									.click();
								const warranty = page
									.locator('details.linker-library-qa')
									.filter({
										has: page.locator(
											'a[href*="intent=support"]'
										),
									});
								await warranty.locator('summary').click();
								await warranty.getByRole('link').click();
							}
						} else {
							await page.goto(
								where(
									'/product/saj-bu2-5-0-hv1/',
									'/de/produkt/saj-bu2-5-0-hv1/'
								)
							);
							const add = page
								.locator('a[href*="add-to-cart="]:visible')
								.first();
							selected = Number(
								new URL(
									(await add.getAttribute('href')) ?? '',
									page.url()
								).searchParams.get('add-to-cart')
							);
							expect(selected).toBeGreaterThan(0);
							await add.click();
							const quantity = page
								.locator(
									'form.woocommerce-cart-form input.qty:visible'
								)
								.first();
							await quantity.fill('3');
							await page
								.locator(
									'.wc-proceed-to-checkout button[name=proceed]:visible'
								)
								.first()
								.click();
						}
						const form = page.locator(
							door === 'contact'
								? 'form.linker-contact-form'
								: 'form.linker-inquiry-form'
						);
						await expect(form).toBeVisible();
						await expect(
							form.locator(
								'[data-linker-turnstile], [name="cf-turnstile-response"]'
							)
						).toHaveCount(0);
						const person = form.locator('[name=name]');
						const reply = form.locator('[name=email]');
						if (door === 'contact') {
							await expect(person).toHaveValue('Alex Example');
							await expect(reply).toHaveValue(email);
							await expect(
								form.locator('[name=consent]')
							).not.toBeChecked();
							await expect(
								form.locator('[name=linker_contact_selection]')
							).toBeChecked();
						} else {
							if (await person.isVisible())
								await person.fill('Alex Example');
							if (await reply.isVisible())
								await reply.fill(email);
						}
						await form
							.locator('textarea[name=message]')
							.fill(
								de
									? 'Bitte kontaktieren Sie mich zum Speicher.'
									: 'Please contact me about storage.'
							);
						const consent = form.locator('[name=consent]');
						if (await consent.isVisible()) await consent.check();
						await form.locator('[type=submit]').first().click();
						const receipt =
							door === 'contact'
								? page.locator('.linker-contact-receipt')
								: page.getByRole('region', {
										name: de
											? 'Anfrage eingegangen'
											: 'Inquiry received',
									});
						await expect(receipt).toBeVisible();
						const rows = JSON.parse(run('read')).orders.filter(
							(entry: { source: string }) => entry.source === door
						);
						expect(rows).toHaveLength(1);
						expect(rows[0]).toMatchObject({
							customer: Number(customer),
							status: 'inquiry-received',
							items: door === 'contact' ? 0 : 1,
						});
						await expect(receipt).toContainText(
							String(rows[0].number)
						);
						if (door === 'contact') {
							await checkContactReceipt(
								page,
								source,
								topic,
								Number(rows[0].id),
								width === 390
							);
						} else {
							const qty = wp([
								'eval',
								`$order=wc_get_order(${Number(rows[0].id)});$items=array_values($order->get_items());echo wp_json_encode([ $items[0]->get_quantity(), (int)pll_get_post($items[0]->get_product_id(),'en') === (int)pll_get_post(${selected},'en') ]);`,
							]);
							expect(JSON.parse(qty)).toEqual([3, true]);
						}
					}
					expect(challenges).toEqual([]);
				} finally {
					try {
						run('cleanup');
					} finally {
						wp(['user', 'delete', customer, '--yes']);
					}
				}
			});
		}
	}
}
