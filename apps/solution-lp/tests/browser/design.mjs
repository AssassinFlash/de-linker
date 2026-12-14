// Run after the landing build and the locked tests/e2e install.
// node --test tests/browser/design.mjs (from apps/solution-lp)
import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.mjs";

for (const lang of ["en", "de"])
	for (const width of [390, 1440]) {
		test(
			"The sliders agree with the selected sample in " + lang + " at " + width,
			async () => {
				await openPage(lang, width, async (page) => {
					const tool = page.locator("#vorabcheck");
					const ranges = tool.getByRole("slider");
					const observed = [];
					for (const profile of [
						/NL .*250 kVA/,
						/AT .*630 kVA/,
						/DE .*1[.,]250 kVA/,
					]) {
						await tool.getByRole("button", { name: profile }).click();
						observed.push(
							await ranges.evaluateAll((items) =>
								items.map((input) => Number(input.value)),
							),
						);
					}
					assert.deepEqual(observed, [
						[250, 470, 90],
						[630, 740, 320],
						[1250, 1860, 650],
					]);
				});
			},
		);
	}

test("A sample marks only the matching site and a required UPS constraint cannot be toggled off", async () => {
	await openPage("en", 390, async (page) => {
		const tool = page.locator("#vorabcheck");
		const cold = tool.getByRole("button", { name: /Cold-Chain UPS/ });
		const metal = tool.getByRole("button", { name: /Metal Plant/ });
		await cold.click();
		assert.equal(
			await tool
				.getByRole("button", { name: "≤ 20 ms 4-Pole STS", exact: true })
				.isDisabled(),
			true,
		);
		assert.equal(await cold.getAttribute("aria-pressed"), "true");
		await tool.getByRole("button", { name: "NL", exact: true }).click();
		assert.equal(await cold.getAttribute("aria-pressed"), "false");
		await metal.click();
		assert.equal(await metal.getAttribute("aria-pressed"), "true");
		await page
			.locator('form[data-lp-form="hero"] select')
			.first()
			.selectOption("ev");
		assert.equal(await metal.getAttribute("aria-pressed"), "false");
	});
});

for (const lang of ["en", "de"])
	for (const width of [390, 1024, 1440]) {
		test(
			"Scenario markers leave descriptions and equipment labels readable in " +
				lang +
				" at " +
				width,
			async () => {
				await openPage(lang, width, async (page) => {
					const scenes = page.locator("#einsatzfelder");
					await page.evaluate(() => document.fonts.ready);
					const errors = [];
					for (let i = 0; i < 4; i++) {
						await scenes
							.locator("button")
							.filter({ has: page.locator("circle") })
							.nth(i)
							.click();
						const overlap = await scenes.evaluate((node) => {
							const caption = node
								.querySelector("h3")
								.parentElement.getBoundingClientRect();
							const markers = [
								...node.querySelectorAll('[data-testid^="scene-hotspot"]'),
							];
							return markers.some((b) => {
								const r = b.getBoundingClientRect();
								return (
									r.left < caption.right &&
									r.right > caption.left &&
									r.top < caption.bottom &&
									r.bottom > caption.top
								);
							});
						});
						if (overlap) errors.push(i + ": marker covers caption");
						const clipped = await scenes
							.locator("button strong, [data-testid^='scene-hw-card'] span")
							.evaluateAll((items) =>
								items
									.filter(
										(n) =>
											n.clientWidth > 0 && n.scrollWidth - n.clientWidth > 1,
									)
									.map((n) => n.textContent),
							);
						if (clipped.length) errors.push(i + ": " + clipped.join(", "));
					}
					assert.deepEqual(errors, []);
				});
			},
		);
	}

test("Unavailable site films can be enlarged as their own stills without opening a broken player", async () => {
	await openPage(
		"en",
		390,
		async (page) => {
			for (const [section, file] of [
				["#einsatzfelder", "v2-de-din-control-wiring"],
				["#praxis", "v5-pylontech-l2200-crane"],
			]) {
				const area = page.locator(section);
				await area
					.getByRole("button", { name: /Expand/ })
					.first()
					.scrollIntoViewIfNeeded();
				const preview = area.locator('img[src$="' + file + '-poster.jpg"]');
				await preview.waitFor();
				await area
					.getByRole("button", { name: /Expand/ })
					.first()
					.click();
				await page
					.locator('img[src$="' + file + '-poster.jpg"]')
					.nth(1)
					.waitFor();
				await page.keyboard.press("Escape");
			}
		},
		{ offlineVideo: true },
	);
});

test("An automatic scene change starts on the new scene's first equipment item", async () => {
	await openPage(
		"en",
		1440,
		async (page) => {
			const scenes = page.locator("#einsatzfelder");
			await scenes.evaluate((node) =>
				node.scrollIntoView({ block: "center", behavior: "instant" }),
			);
			const marker = page.getByTestId("scene-hotspot-2");
			await marker.press("Enter");
			assert.equal(await marker.getAttribute("aria-pressed"), "true");
			await marker.blur();
			await scenes
				.locator('button[aria-pressed="true"]')
				.filter({ hasText: "EV" })
				.waitFor({ timeout: 12500 });
			assert.equal(
				await page.getByTestId("scene-hotspot-0").getAttribute("aria-pressed"),
				"true",
			);
			assert.equal(await marker.getAttribute("aria-pressed"), "false");
		},
		{ motion: "no-preference" },
	);
});

test("Unrelated equipment opens its own image and never claims a different installation point", async () => {
	await openPage("en", 390, async (page) => {
		const area = page.locator("#einsatzfelder");
		const known = page.getByTestId("scene-hw-card-0");
		await page.getByTestId("scene-hotspot-1").click();
		await known.click();
		assert.equal(
			await page.getByTestId("scene-hotspot-0").getAttribute("aria-pressed"),
			"true",
		);
		await area.getByRole("button", { name: /Island Backup/ }).click();
		await page.getByTestId("scene-hotspot-1").click();
		await known.click();
		assert.equal(
			await page.getByTestId("scene-hotspot-1").getAttribute("aria-pressed"),
			"true",
		);
		await page
			.locator('img[src$="gw-sts-125.png"][alt="GoodWe STS-G10"]')
			.nth(1)
			.waitFor();
	});
});

test("The fifth eligible option reaches the estimate and is detached after a site change", async () => {
	await openPage("en", 390, async (page) => {
		const tool = page.locator("#vorabcheck");
		await tool
			.getByRole("slider")
			.nth(1)
			.evaluate((input) => {
				input.valueAsNumber = 350;
				input.dispatchEvent(new Event("input", { bubbles: true }));
			});
		await tool
			.getByRole("heading", { name: /Matched 3-Brand Systems \(5\)/ })
			.waitFor();
		const last = tool.getByRole("button", { name: /GW50K-ET-10/ });
		assert.equal(await last.count(), 1);
		await last.click();
		await tool.getByRole("button", { name: /Attach Estimate/ }).click();
		const form = page.locator('form[data-lp-form="desk"]');
		await form.getByText(/GW50K-ET-10/).waitFor();
		await tool.getByRole("button", { name: "NL", exact: true }).click();
		assert.equal(await form.getByText(/GW50K-ET-10/).count(), 0);
	});
});

test("Site plan and chart controls fit a German phone viewport after CSV import", async () => {
	await openPage("de", 390, async (page) => {
		const tool = page.locator("#vorabcheck");
		const file = tool.locator("input[type=file]");
		const csv = [
			"Time;Import_kW",
			...Array.from(
				{ length: 96 },
				(_, i) =>
					String(Math.floor(i / 4)).padStart(2, "0") +
					":" +
					String((i % 4) * 15).padStart(2, "0") +
					";" +
					(i === 34 ? 420 : 230),
			),
		].join("\n");
		await file.setInputFiles({
			name: "day.csv",
			mimeType: "text/csv",
			buffer: Buffer.from(csv),
		});
		await tool.getByText("18:00", { exact: true }).waitFor();
		await page.evaluate(() => document.fonts.ready);
		const clipped = await tool
			.locator("button,span,div")
			.evaluateAll((items) =>
				items
					.filter((n) => n.clientWidth > 0 && n.scrollWidth > n.clientWidth + 2)
					.map((n) => n.innerText.slice(0, 40)),
			);
		assert.deepEqual(clipped, []);
		await file.setInputFiles({
			name: "invalid.csv",
			mimeType: "text/csv",
			buffer: Buffer.from("none"),
		});
		await tool.getByRole("alert").waitFor();
		assert.equal(
			await tool.getByRole("button", { name: /Eckdaten/ }).count(),
			0,
		);
		await tool.getByRole("button", { name: /NL .*250 kVA/ }).click();
		await tool.getByRole("button", { name: /Eckdaten/ }).waitFor();
	});
});

test("Every chart tick reads its own quarter-hour, including both end labels", async () => {
	await openPage("en", 1440, async (page) => {
		const tool = page.locator("#vorabcheck");
		await tool.getByRole("button", { name: "96-Slot RLM Curve" }).click();
		const labels = ["00:00", "06:00", "12:00", "18:00", "23:45"];
		const read = [];
		for (const label of labels) {
			const tick = tool.locator("svg text").filter({ hasText: label });
			await tick.hover();
			const value = tool.locator("strong").filter({ hasText: /^\d\d:\d\d$/ });
			read.push(await value.innerText());
		}
		assert.deepEqual(read, labels);
	});
});

for (const lang of ["en", "de"]) {
	for (const width of [390, 1440]) {
		test(`Inquiry controls remain usable after scrolling in ${lang} at ${width}px`, async () => {
			await openPage(lang, width, async (page) => {
				await page.evaluate(() => document.fonts.ready);
				const tab = (name) => page.getByTestId(name);
				const form = (name) => page.locator(`form[data-lp-form="${name}"]`);
				const defects = [];
				async function targets(root, selector) {
					for (const control of await root.locator(selector).all()) {
						if (!(await control.isVisible())) continue;
						const rect = await control.boundingBox();
						if (rect.width < 44 || rect.height < 44)
							defects.push(
								"short target " +
									(await control.evaluate((el) => el.outerHTML.slice(0, 65))),
							);
					}
				}
				async function inspectEnd(root, close) {
					const checkbox = root.locator("[type=checkbox]");
					await checkbox.check();
					await root.locator("[type=submit]").scrollIntoViewIfNeeded();
					await targets(
						root,
						"label:has([type=checkbox]), button, input[type=email]",
					);
					const visible = await close.evaluate((el) => {
						const r = el.getBoundingClientRect();
						return el.contains(
							document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2),
						);
					});
					if (!visible) defects.push("inaccessible close action");
					await close.click();
					await root.waitFor({ state: "detached" });
				}
				await targets(form("hero"), "input, select, button");
				await page.locator("header button").last().click();
				const drawer = form("drawer");
				await drawer.waitFor();
				const issues = await drawer.evaluate((el) => [
					el.scrollHeight > el.clientHeight + 1,
					[...el.querySelectorAll("label[for]")].some(
						(label) =>
							label.control.getBoundingClientRect().top -
								label.getBoundingClientRect().bottom <
							6,
					),
					[...el.querySelectorAll("span")].some(
						(label) =>
							label.clientWidth > 0 &&
							label.scrollWidth > label.clientWidth + 2,
					),
				]);
				if (issues.some(Boolean))
					defects.push(["form spill, label spacing, clipping", issues]);
				await inspectEnd(
					drawer,
					page.getByRole("dialog").locator("button").first(),
				);
				await tab("smart-docked-tab").click();
				await tab("smart-side-cta").click();
				await inspectEnd(form("side_card"), tab("smart-side-minimize"));
				const quickDossier = page.getByRole("button", {
					name: /Open VDE 4110 Dossier Modal|VDE-4110-Dossier Popup öffnen/,
				});
				await tab("concierge-bubble").click();
				await quickDossier.waitFor();
				const quickClose = page.getByRole("button", {
					name: lang === "de" ? "Schließen" : "Close",
					exact: true,
				});
				assert.equal(
					await quickClose.count(),
					1,
					"quick contact needs one named close control",
				);
				await quickClose.click();
				await quickDossier.waitFor({ state: "detached" });
				await tab("concierge-bubble").click();
				await quickDossier.click();
				await inspectEnd(form("concierge_popover"), tab("smart-exit-close"));
				const clipped = await page
					.locator("#systemportfolio button strong")
					.evaluateAll((items) =>
						items
							.filter((item) => item.scrollWidth > item.clientWidth + 1)
							.map((item) => item.innerText),
					);
				if (clipped.length) defects.push(clipped);
				assert.deepEqual(defects, []);
			});
		});
	}
}

for (const lang of ["en", "de"]) {
	test(
		"The " + lang + " header and first action survive a missing aerial photo",
		async () => {
			await openPage(
				lang,
				390,
				async (page) => {
					const logo = page.locator('header img[alt="Linker"]').first();
					await logo.evaluate((im) => im.decode());
					const state = await page.evaluate(() => {
						const image = document.querySelector('img[src*="eibelstadt"]');
						const header = document.querySelector('header img[alt="Linker"]');
						const photoContainer = getComputedStyle(image.parentElement);
						const entries = performance
							.getEntriesByType("resource")
							.map((r) => r.name);
						return {
							logo: header.currentSrc,
							size: header.naturalWidth,
							original: entries.some((n) =>
								n.endsWith("/linker-logo-light.png"),
							),
							color: photoContainer.backgroundColor,
							priority: image.fetchPriority,
							video: entries.some((n) =>
								n.includes("v5-pylontech-l2200-crane.mp4"),
							),
							visible: document.documentElement.scrollWidth === innerWidth,
						};
					});
					assert.equal(state.color, "rgb(6, 21, 15)");
					assert.equal(state.priority, "high");
					assert.match(state.logo, /linker-logo-wordmark\.webp$/);
					assert.equal(state.size, 248);
					assert.equal(state.original, false);
					assert.equal(state.video, false);
					assert.equal(state.visible, true);
				},
				{ noAerial: true },
			);
		},
	);
}
