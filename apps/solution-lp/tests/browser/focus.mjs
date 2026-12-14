// Run after the landing build and locked tests/e2e install.
// node --test tests/browser/focus.mjs (from apps/solution-lp)
import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.mjs";

async function expectFocus(target) {
	await target.waitFor();
	assert.ok(
		await target.evaluate((el) => el === document.activeElement),
		"focus should return to the opener",
	);
}

async function expectInside(modal) {
	const result = await modal.evaluate((el) => {
		const active = document.activeElement;
		const box = active.matches('input[type="file"]')
			? active.parentElement
			: active;
		const rect = box.getBoundingClientRect();
		if (!el.contains(active)) return "outside " + active.outerHTML.slice(0, 96);
		const hit = document.elementFromPoint(
			rect.x + rect.width / 2,
			rect.y + rect.height / 2,
		);
		if (!box.contains(hit)) return "covered " + active.outerHTML.slice(0, 96);
		return "inside";
	});
	assert.equal(result, "inside");
}

async function exercise(
	page,
	opener,
	returnTo = opener,
	closeWithButton = false,
) {
	await opener.press("Enter");
	const modal = page.locator('[aria-modal="true"]');
	await modal.waitFor();
	await page.waitForTimeout(520);
	await expectInside(modal);
	assert.equal(await page.getByRole("dialog", { name: /\S/ }).count(), 1);
	// A script trying to recover an old field must not steal focus.
	await page.locator("#hero-work-email").focus();
	await expectInside(modal);
	for (const key of ["Shift+Tab", "Tab", "Tab", "Shift+Tab"]) {
		await page.keyboard.press(key);
		await expectInside(modal);
	}
	if (closeWithButton)
		await modal
			.getByRole("button", { name: /^(Close|Schließen)$/ })
			.first()
			.click();
	else await page.keyboard.press("Escape");
	await modal.waitFor({ state: "detached" });
	await expectFocus(returnTo);
}

for (const lang of ["en", "de"])
	for (const width of [390, 1440]) {
		test(`Drawer keeps focus and returns it in ${lang} at ${width}px`, async () => {
			await openPage(
				lang,
				width,
				async (page) => {
					const opener = page.locator("header button").last();
					await exercise(page, opener);
					await exercise(page, opener, opener, true);
				},
				{ motion: "no-preference" },
			);
		});
		test(`Hero and dossier fields have visible labels in ${lang} at ${width}px`, async () => {
			await openPage(lang, width, async (page) => {
				const hero = page.locator('form[data-lp-form="hero"]');
				assert.equal(
					await hero.getByRole("combobox", { name: /^0[123] \/ / }).count(),
					3,
				);
				const bubble = page.getByTestId("concierge-bubble");
				await bubble.click();
				const opener = page.getByRole("button", {
					name: /Open VDE 4110 Dossier Modal|VDE-4110-Dossier Popup öffnen/,
				});
				await exercise(page, opener, bubble, true);
				await bubble.click();
				await opener.press("Enter");
				const modal = page.getByTestId("smart-exit-modal");
				await modal.waitFor();
				assert.equal(
					await modal
						.getByRole("textbox", { name: /^2\. .*email|^2\. .*E-Mail/ })
						.count(),
					1,
				);
				assert.equal(
					await modal.getByRole("textbox", { name: /^Name \/ / }).count(),
					1,
				);
				const country = modal.getByRole("group", { name: /^3\. / });
				await country.getByRole("button", { name: "AT" }).click();
				assert.equal(
					await country
						.getByRole("button", { name: "AT", pressed: true })
						.count(),
					1,
				);
				await page.keyboard.press("Escape");
				await modal.waitFor({ state: "detached" });
				await expectFocus(bubble);
			});
		});
	}

test("A nonmodal card leaves the page usable and its expanded dossier returns to the dock", async () => {
	await openPage("de", 390, async (page) => {
		const dock = page.getByTestId("smart-docked-tab");
		await dock.click();
		const card = page.getByTestId("smart-side-card");
		await card.waitFor();
		const header = page.locator("header button").last();
		await header.focus();
		await expectFocus(header);
		await card.waitFor({ state: "detached" });
		await dock.click();
		await card.waitFor();
		await exercise(page, card.getByTitle("Vollansicht öffnen"), dock);
	});
});

test("Exit intent restores the last active control and still allows manual reopening", async () => {
	await openPage("en", 1440, async (page) => {
		const manual = page.getByTestId("header-dossier-trigger");
		await exercise(page, manual);
		await page
			.locator("#systemportfolio")
			.evaluate((el) => el.scrollIntoView({ behavior: "instant" }));
		const matrix = page.getByRole("button", { name: "Sizing Matrix" });
		await matrix.focus();
		await page.waitForTimeout(4050);
		await page.evaluate(() =>
			document.dispatchEvent(new MouseEvent("mouseout", { clientY: 2 })),
		);
		const modal = page.getByTestId("smart-exit-modal");
		await modal.waitFor();
		await page.waitForTimeout(500);
		await expectInside(modal);
		await page.keyboard.press("Escape");
		await modal.waitFor({ state: "detached" });
		await expectFocus(matrix);
		await exercise(page, manual);
	});
});

test("Product, matrix, photo and video dialogs share keyboard behavior", async () => {
	await openPage("de", 1440, async (page) => {
		await exercise(
			page,
			page
				.getByRole("button", { name: "SGS VDE-AR-N 4110", exact: true })
				.first(),
		);
		await exercise(page, page.getByTestId("hero-video-trigger"));
		await exercise(
			page,
			page.getByRole("button", { name: "Schwellentabelle" }),
		);
		const family = page
			.getByRole("button", { name: /Baustellenbild öffnen/ })
			.first();
		await exercise(page, family);
		await family.press("Enter");
		const detail = page.getByTestId("portfolio-detail-modal");
		const first = await detail.locator("h3").innerText();
		await page.keyboard.press("ArrowRight");
		assert.notEqual(await detail.locator("h3").innerText(), first);
		await page.keyboard.press("ArrowLeft");
		assert.equal(await detail.locator("h3").innerText(), first);
		await detail
			.getByRole("button", { name: /Mit dieser Systemlinie anfragen/ })
			.click();
		await page.locator("#desk-name:focus").waitFor();
	});
});

for (const lang of ["en", "de"]) {
	for (const width of [390, 1440]) {
		test(`Quick card capture keeps the keyboard and Escape returns to the dock in ${lang} at ${width}`, async () => {
			await openPage(lang, width, async (page) => {
				const dock = page.getByTestId("smart-docked-tab");
				const card = page.getByTestId("smart-side-card");
				for (let round = 0; round < 2; round++) {
					await dock.press("Enter");
					await card.waitFor();
					await page.keyboard.press("Tab");
					await page.keyboard.press("Tab");
					await expectFocus(page.getByTestId("smart-side-cta"));
					await page.keyboard.press("Enter");
					await expectFocus(card.locator("form button[aria-pressed]").first());
					if (round) {
						await card
							.getByRole("button", {
								name: lang === "de" ? "Zurück" : "Back",
								exact: true,
							})
							.press("Enter");
						await expectFocus(page.getByTestId("smart-side-cta"));
					}
					await page.keyboard.press("Escape");
					await card.waitFor({ state: "detached", timeout: 1800 });
					await expectFocus(dock);
				}
			});
		});
	}
}

for (const lang of ["en", "de"]) {
	for (const width of [320, 390, 768, 1440]) {
		test(`Quick desk uncovers the keyboard destination in ${lang} at ${width}`, async () => {
			await openPage(lang, width, async (page) => {
				const bubble = page.getByTestId("concierge-bubble");
				const panel = page.locator("#lk-quick-panel");
				await bubble.evaluate((el) =>
					el.scrollIntoView({ block: "center", behavior: "instant" }),
				);
				await bubble.press("Enter");
				await panel.waitFor();
				const controls = panel.locator("a[href]:visible,button:visible");
				const count = await controls.count();
				assert.ok(count >= 4);
				for (let i = 0; i < count; i++) {
					await expectFocus(controls.nth(i));
					await page.keyboard.press("Tab");
				}
				await expectFocus(bubble);
				assert.equal(await panel.count(), 0);
				await expectInside(bubble);
				await bubble.press("Enter");
				await expectFocus(controls.first());
				await page.keyboard.press("Shift+Tab");
				assert.equal(await panel.count(), 0);
				assert.equal(await bubble.getAttribute("aria-expanded"), "false");
			});
		});
	}
}

for (const lang of ["en", "de"]) {
	for (const [width, height] of [
		[390, 667],
		[1440, 900],
	]) {
		test(`Leaving the quick card exposes the next page control in ${lang} at ${width}`, async () => {
			await openPage(
				lang,
				width,
				async (page) => {
					await page.setViewportSize({ width, height });
					const dock = page.getByTestId("smart-docked-tab");
					const card = page.getByTestId("smart-side-card");
					await dock.evaluate((el) =>
						el.scrollIntoView({ block: "center", behavior: "instant" }),
					);
					await dock.press("Enter");
					await expectFocus(card.getByRole("button").first());
					if (width === 390) {
						await page.getByTestId("smart-side-cta").press("Enter");
						await card.getByRole("button", { name: /^(Back|Zurück)$/ }).focus();
						await page.keyboard.press("Tab");
					} else {
						await page.keyboard.press("Shift+Tab");
					}
					await card.waitFor({ state: "detached", timeout: 1500 });
					await page.waitForFunction(
						() => {
							const el = document.activeElement;
							if (!el?.matches("button, a[href], input, select")) return false;
							const b = el.getBoundingClientRect();
							return el.contains(
								document.elementFromPoint(
									b.x + b.width / 2,
									b.y + b.height / 2,
								),
							);
						},
						null,
						{ timeout: 1500 },
					);
				},
				{ motion: "no-preference" },
			);
		});
	}
}

test("A mobile certificate has a full touch target", async () => {
	await openPage("de", 390, async (page) => {
		const certificate = page
			.getByRole("button", { name: "SGS VDE-AR-N 4110", exact: true })
			.first();
		assert.ok(await certificate.evaluate((el) => el.offsetHeight >= 44));
	});
});

test("Mobile comparison tabs preserve a full touch target on short labels", async () => {
	await openPage("en", 390, async (page) => {
		await page.getByRole("button", { name: "Sizing Matrix" }).click();
		const buttons = page.locator('[aria-modal="true"] button[aria-pressed]');
		await buttons.first().waitFor();
		assert.equal(await buttons.count(), 2);
		for (const button of await buttons.all()) {
			assert.ok(await button.evaluate((el) => el.offsetHeight >= 44));
		}
	});
});

test("Nonmodal panels are keyboard reachable without stealing focus on automatic invitations", async () => {
	await openPage("de", 1440, async (page) => {
		const bubble = page.getByTestId("concierge-bubble");
		await bubble.press("Enter");
		const quick = page.getByRole("button", { name: "Schließen", exact: true });
		await expectFocus(quick);
		await page.keyboard.press("Tab");
		await expectFocus(
			page.getByRole("button", { name: /VDE-4110-Dossier Popup öffnen/ }),
		);
		await page.keyboard.press("Escape");
		await quick.waitFor({ state: "detached" });
		await expectFocus(bubble);
		const dock = page.getByTestId("smart-docked-tab");
		const card = page.getByTestId("smart-side-card");
		await dock.press("Enter");
		await expectFocus(card.getByTitle("Vollansicht öffnen"));
		await page.keyboard.press("Escape");
		await card.waitFor({ state: "detached" });
		await expectFocus(dock);
		const link = page.getByRole("button", { name: "Schwellentabelle" });
		await link.focus();
		await page.evaluate(() =>
			window.scrollTo({
				top: (document.documentElement.scrollHeight - innerHeight) * 0.58,
				behavior: "instant",
			}),
		);
		await card.waitFor();
		await expectFocus(link);
	});
});

test("Every drawer and dossier field is reachable in both directions and inert during dismissal", async () => {
	await openPage("en", 390, async (page) => {
		for (const name of ["drawer", "concierge_popover"]) {
			if (name === "drawer")
				await page.locator("header button").last().press("Enter");
			else {
				await page.getByTestId("concierge-bubble").press("Enter");
				await page
					.getByRole("button", { name: /Open VDE 4110 Dossier Modal/ })
					.press("Enter");
			}
			const form = page.locator(`form[data-lp-form="${name}"]`);
			const modal = page.locator('[aria-modal="true"]');
			await form.waitFor();
			await page.waitForTimeout(540);
			const first = modal.getByRole("button").first();
			for (const direction of ["Tab", "Shift+Tab"]) {
				const visited = new Set();
				for (let step = 0; step < 32; step++) {
					await page.keyboard.press(direction);
					await expectInside(modal);
					visited.add(
						await page.evaluate(() =>
							document.activeElement.getAttribute("type"),
						),
					);
					if (await first.evaluate((el) => document.activeElement === el))
						break;
				}
				await expectFocus(first);
				for (const field of ["email", "checkbox", "submit"])
					assert.ok(visited.has(field), direction + " skipped " + field);
			}
			await form.locator('[type="email"]').focus();
			await page.keyboard.press("Escape");
			await page.waitForFunction((name) => {
				const node = document.querySelector(`form[data-lp-form="${name}"]`);
				return !node || node.inert;
			}, name);
			await page.keyboard.press("Enter");
			await modal.waitFor({ state: "detached" });
			assert.equal(await page.locator('[aria-modal="true"]').count(), 0);
		}
	});
});

for (const lang of ["en", "de"]) {
	for (const [width, height] of [
		[320, 568],
		[390, 667],
		[667, 390],
		[390, 844],
	]) {
		test(`Short phone drawer keeps the attachment and closing control visible in ${lang} at ${width}x${height}`, async () => {
			await openPage(lang, width, async (page) => {
				await page.setViewportSize({ width, height });
				if (height === 844) await selectAllFamilies(page);
				const opener = page.locator("header button").last();
				await opener.press("Enter");
				const dialog = page.locator('[aria-modal="true"]');
				await dialog.waitFor();
				await page.waitForTimeout(580);
				const close = dialog.getByRole("button").first();
				for (const key of ["Tab", "Shift+Tab"]) {
					let attachment = false;
					for (let i = 0; i < 32; i++) {
						await page.keyboard.press(key);
						await expectInside(dialog);
						await expectInsideAtClose(close);
						assert.equal(await dialog.evaluate((el) => el.scrollTop), 0);
						if (
							await dialog
								.locator("input[type=file]")
								.evaluate((el) => el === document.activeElement)
						)
							attachment = true;
						if (await close.evaluate((el) => el === document.activeElement))
							break;
					}
					assert.ok(attachment);
					await expectFocus(close);
				}
			});
		});
	}
}

async function expectInsideAtClose(close) {
	assert.ok(
		await close.evaluate((el) => {
			const rect = el.getBoundingClientRect();
			return (
				rect.top >= 0 &&
				rect.bottom <= innerHeight &&
				el.contains(
					document.elementFromPoint(
						rect.x + rect.width / 2,
						rect.y + rect.height / 2,
					),
				)
			);
		}),
		"Close button hidden by scrolling the outer dialog",
	);
}

test("Narrow German sizing matrix keeps all columns readable and close reachable", async () => {
	await openPage("de", 320, async (page) => {
		const opener = page.getByRole("button", { name: "Schwellentabelle" });
		await opener.click();
		const modal = page.locator('[aria-modal="true"]');
		const table = modal.getByRole("region", { name: /\S/ });
		await table.waitFor();
		await page.waitForTimeout(520);
		const close = modal.getByRole("button", { name: "Schließen" });
		async function visible() {
			assert.ok(
				await close.evaluate((el) => {
					const r = el.getBoundingClientRect();
					return (
						r.left >= 0 &&
						r.right <= innerWidth &&
						el.contains(
							document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2),
						)
					);
				}),
				"whole close button should remain available",
			);
		}
		await visible();
		const tabs = modal.getByRole("button", { name: /^0[12] \// });
		assert.equal(await tabs.count(), 2);
		for (const tab of await tabs.all()) {
			await tab.click();
			const state = await table.evaluate((el) => {
				const headers = [...el.querySelectorAll("th")].map(
					(h) => h.textContent,
				);
				const cells = [...el.querySelectorAll("tbody tr:first-child td")];
				return {
					clipped:
						el.scrollWidth > el.clientWidth + 1 ||
						cells.some((td) => td.scrollWidth > td.clientWidth + 1),
					labelled:
						headers.length > 1 &&
						headers.every((label, i) => cells[i]?.innerText.includes(label)),
				};
			});
			assert.deepEqual(state, { clipped: false, labelled: true });
		}
		await table.evaluate((el) => {
			const panel = el.parentElement;
			panel.scrollTo({ top: panel.scrollHeight, behavior: "instant" });
		});
		assert.ok(
			await table.evaluate((el) => {
				const panel = el.parentElement;
				return (
					panel.scrollTop > 0 &&
					Math.abs(panel.scrollTop + panel.clientHeight - panel.scrollHeight) <
						1
				);
			}),
		);
		await visible();
		await close.click();
		await modal.waitFor({ state: "detached" });
		await expectFocus(opener);
	});
});

for (const [lang, width] of [
	["en", 390],
	["de", 1440],
]) {
	test(`Rapid catalog handoff keeps contact fields separate in ${lang} at ${width}px`, async () => {
		await openPage(lang, width, async (page) => {
			await selectAllFamilies(page);
			const name = page.locator("#desk-name");
			const email = page.locator("#desk-email");
			await name.fill("Sample");
			const attach = page
				.getByRole("button", {
					name: /Attach Selection to Inquiry|Auswahl in Anfrage übernehmen/,
				})
				.first();
			// Autofill can select the next input before the next animation frame.
			// Enter the characters using the real focused field, without repairing focus.
			await attach.evaluate(async (el) => {
				el.focus();
				el.click();
				await Promise.resolve();
				document.getElementById("desk-email").focus();
				await new Promise((done) =>
					requestAnimationFrame(() => requestAnimationFrame(done)),
				);
			});
			await page.keyboard.insertText("installer@example.test");
			assert.equal(await name.inputValue(), "Sample");
			assert.equal(await email.inputValue(), "installer@example.test");
			await expectFocus(email);
		});
	});
}

async function selectAllFamilies(page) {
	await page
		.getByRole("button", {
			name: /Expand All 24 System Lines|Alle 24 Systemlinien vollständig/,
		})
		.click();
	const choices = page.locator(
		'button[title="Shortlist for project inquiry"], button[title="Für Projektanfrage vormerken"]',
	);
	assert.equal(await choices.count(), 24);
	for (const choice of await choices.all())
		await choice.evaluate((el) => el.click());
}
