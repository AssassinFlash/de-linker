// Use the two published template layouts. Only read site resources. No real submission.
import { createRequire } from "node:module";
import { existsSync, renameSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const review = process.argv.includes("--review");
const site = review ? "http://127.0.0.1:8900" : "https://de-linker.com";
const require = createRequire(
	existsSync(join(here, "node_modules/playwright-core"))
		? import.meta.url
		: join(here, "../../tests/e2e/package.json"),
);
const { chromium } = require("playwright-core");
const results = {};
const browser = await chromium.launch({ headless: true, timeout: 30000 });
try {
	for (const lang of ["en", "de"]) {
		const de = lang === "de";
		const context = await browser.newContext({
			viewport: { width: de ? 390 : 1440, height: 900 },
			reducedMotion: "reduce",
			serviceWorkers: "block",
		});
		try {
			await context.route("**/*", async (route) => {
				const req = route.request();
				if (
					new URL(req.url()).origin !== site ||
					!["GET", "HEAD"].includes(req.method()) ||
					["font", "image", "media"].includes(req.resourceType())
				)
					return route.abort();
				return route.continue({
					headers: { ...req.headers(), "x-linker-probe": "1" },
				});
			});
			const page = await context.newPage();
			page.setDefaultTimeout(24000);
			const response = await page.goto(
				site +
					(de ? "/de/gewerbespeicher-systeme/" : "/commercial-energy-storage/"),
				{ waitUntil: "domcontentloaded", timeout: 45000 },
			);
			if (response?.status() !== 200) throw Error("document");
			const tool = page.locator("#vorabcheck");
			await tool.waitFor();
			const prefix = de
				? "linker-vorlage-lastgang-15min-de"
				: "linker-load-profile-template-15min-en";
			const template = await context.request.get(
				site + "/downloads/engineering-toolkit/" + prefix + ".csv",
				{ headers: { "X-Linker-Probe": "1" }, maxRedirects: 0 },
			);
			if (template.status() !== 200) throw Error("download");
			const sep = de ? ";" : ",";
			const rows = (await template.text()).trim().split(/\r?\n/);
			if (rows.length !== 97 || !/(Import|Bezug)/i.test(rows[0].split(sep)[2]))
				throw Error("template");
			const csv = rows
				.map((row, i) =>
					i
						? [
								...row.split(sep).slice(0, 2),
								i >= 69 && i <= 77 ? 600 : 120,
								0,
								"",
							].join(sep)
						: row,
				)
				.join("\n");
			const filename = "buyer-meter-600.csv";
			await tool
				.locator("input[type=file]")
				.setInputFiles({
					name: filename,
					mimeType: "text/csv",
					buffer: Buffer.from(csv),
				});
			await page.waitForFunction(
				(n) =>
					document.querySelector("#vorabcheck")?.innerText.includes(n) ||
					!!document.querySelector("#vorabcheck [role=alert]"),
				filename,
			);
			const meter = tool.locator("input[type=range]").nth(1);
			const apply = tool.getByRole("button", {
				name: de
					? /Eckdaten in Anfrage übernehmen/
					: /Attach Estimate to Inquiry/,
			});
			if (+(await meter.inputValue()) !== 600 || !(await apply.isVisible())) {
				results[lang] = "mismatch";
				continue;
			}
			await page
				.locator('[data-cky-tag="reject-button"]')
				.first()
				.click({ timeout: 1800 })
				.catch(() => {});
			await apply.click();
			const summary = page
				.locator('form[data-lp-form="desk"] span:has(strong)')
				.filter({ hasText: "600 kW" })
				.first();
			results[lang] = (await summary.count()) ? "ok" : "mismatch";
		} catch {
			results[lang] = "unavailable";
		} finally {
			await context.close();
		}
	}
} finally {
	await browser.close();
}
const data = JSON.stringify({
	time: Math.floor(Date.now() / 1000),
	result: results,
});
if (process.argv.includes("--record") && !review) {
	const file = join(here, "meter.json");
	writeFileSync(file + ".tmp", data, { mode: 0o600 });
	renameSync(file + ".tmp", file);
}
console.log(data);
if (Object.values(results).some((s) => s !== "ok")) process.exitCode = 1;
