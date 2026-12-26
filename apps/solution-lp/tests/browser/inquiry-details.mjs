import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.mjs";

for (const lang of ["en", "de"]) {
	for (const width of [390, 1440]) {
		test(`${lang} ${width} quick inquiry shows the company and country it submits`, async () => {
			await openPage(lang, width, async (page) => {
				await page.locator("#desk-name").fill("Harbour Engineering GmbH");
				await page.locator("#desk-country").selectOption("AT");
				await page.locator("#desk-email").fill("buyer@example.test");
				await page.evaluate(() =>
					window.scrollTo({ top: 0, behavior: "instant" }),
				);
				await page.getByTestId("smart-docked-tab").click();
				await page.getByTestId("smart-side-cta").click();
				const card = page.locator('[data-lp-form="side_card"]');
				await card.waitFor();
				const name = card.getByLabel(/Name.*(company|Unternehmen)/i);
				const country = card.getByLabel(/Project country|Projektland/i);
				for (const field of [name, country]) {
					assert.ok(await field.isVisible());
					assert.ok(await field.evaluate((el) => el.offsetHeight >= 44));
				}
				assert.equal(await name.inputValue(), "Harbour Engineering GmbH");
				assert.equal(await country.inputValue(), "AT");
				await name.fill("Energy Systems GmbH");
				await country.selectOption("NL");
				assert.equal(await page.locator("#desk-country").inputValue(), "NL");
				assert.equal(
					await page.locator("#desk-name").inputValue(),
					"Energy Systems GmbH",
				);
				await card.locator("input[name=gdpr]").check();
				const ref = "DLK-LP-20261217-H123";
				await page.route("**/inquiry", (route) =>
					route.fulfill({ json: { ok: true, reference: ref } }),
				);
				const request = page.waitForRequest("**/inquiry");
				await card.locator('[type="submit"]').click();
				const body = (await request).postDataBuffer().toString();
				assert.match(
					body,
					/name="name_company"\r\n\r\nEnergy Systems GmbH\r\n/,
				);
				assert.match(body, /name="country"\r\n\r\nNL\r\n/);
				assert.ok(!body.includes("Harbour Engineering GmbH"));
				await page.getByText(ref, { exact: true }).first().waitFor();
				assert.equal(
					await page.evaluate(
						() => document.documentElement.scrollWidth - innerWidth,
					),
					0,
				);
			});
		});
	}
}
