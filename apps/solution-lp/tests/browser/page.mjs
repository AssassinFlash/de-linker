import assert from "node:assert/strict";
import { createRequire } from "node:module";
import { fileURLToPath } from "node:url";
import { after, before } from "node:test";

const { chromium } = createRequire(
	new URL("../../../../tests/e2e/package.json", import.meta.url),
)("@playwright/test");
const assets = new URL(
	"../../../../plugins/linker-commerce/assets/solution-lp/",
	import.meta.url,
);
const origin = "https://example.test";
let browser;

before(async () => {
	browser = await chromium.launch({ headless: true });
});
after(async () => {
	await browser?.close();
});

export async function openPage(
	lang,
	width,
	run,
	{ offlineVideo = false, motion = "reduce", noAerial = false } = {},
) {
	const context = await browser.newContext({
		locale: lang === "de" ? "de-DE" : "en-GB",
		viewport: { width, height: width === 390 ? 844 : 900 },
		reducedMotion: motion,
		serviceWorkers: "block",
	});
	const page = await context.newPage();
	const issues = [];
	const path =
		lang === "de"
			? "/de/gewerbespeicher-systeme/"
			: "/commercial-energy-storage/";
	const config = {
		lang,
		assetBaseUrl: "/media/",
		arrivalUrl: "/arrival",
		inquiryUrl: "/inquiry",
		turnstileEnabled: false,
	};
	try {
		await context.route("**/*", (route) => {
			const req = route.request();
			const url = new URL(req.url());
			if (url.origin === origin) {
				if (url.pathname === "/arrival" && req.method() === "POST")
					return route.fulfill({ status: 204 });
				if (req.method() === "GET" && url.pathname === path)
					return route.fulfill({
						contentType: "text/html",
						body:
							'<!doctype html><html lang="' +
							lang +
							'"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/app.css"></head><body><div id="root"></div><script>window.linkerSolutionLpConfig=' +
							JSON.stringify(config) +
							'</script><script type="module" src="/app.js"></script></body></html>',
					});
				if (noAerial && url.pathname.includes("eibelstadt"))
					return route.abort();
				if (offlineVideo && url.pathname.endsWith(".mp4"))
					return route.fulfill({ status: 404, body: "" });
				if (
					req.method() === "GET" &&
					/^\/(app\.(js|css)|media\/[\w./-]+)$/.test(url.pathname)
				)
					return route.fulfill({
						path: fileURLToPath(new URL(url.pathname.slice(1), assets)),
					});
			}
			issues.push(req.method() + " " + url.pathname);
			return route.abort();
		});
		page.on("pageerror", (err) => issues.push(err.message));
		page.setDefaultTimeout(6000);
		await page.goto(origin + path, { waitUntil: "domcontentloaded" });
		await page.locator("#vorabcheck").waitFor();
		await run(page);
		assert.deepEqual(issues, []);
	} finally {
		await context.close();
	}
}
