import { expect, test, type Page } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { expectDirectInquiryLayout } from '../lib/direct-inquiry-layout';
import { instance, wp } from '../lib/instance';

const powerExchangeAllowance =
	/(?:(?:EPEX\s+Spot|SMARD|day-ahead|intraday|negative|negativen?|half-hourly|min-to-max|spot)\b[^.!?\n]{0,45}\b(?:wholesal\w*|gro(?:ß|ss)handel\w*)|\b(?:wholesal\w*|gro(?:ß|ss)handel\w*)[^.!?\n]{0,40}\b(?:day-ahead|intraday|spot|spreads?|power|electricity|stunden|markt|märkten|strom\w*|vs\.\s*(?:retail|endkunden)))/gi;
const blacklist = [
	/Silent Lazy-Load/i,
	/Veo 3/i,
	/Silkscreen/i,
	/RGBA cutouts?/i,
	/\bwholesal\w*/i,
	/gro(?:ß|ss)h[aä]nd\w*/i,
];

function cssBlocks(text: string): string[] {
	return (
		text.match(
			/(?:@[\w-]+|[:.#*][\w-]+|[a-z][\w-]*)[^{}\n]*\{[^{}]*:[^{}]*\}/g
		) ?? []
	);
}

function expectCleanText(text: string): void {
	expect(cssBlocks(text), 'raw CSS blocks in visible text').toEqual([]);
	const cleaned = text.replace(powerExchangeAllowance, ' ');
	for (const pattern of blacklist) {
		expect(cleaned, `blacklist term "${pattern}"`).not.toMatch(pattern);
	}
}

function headingMismatches(html: string): string[] {
	const clean = html
		.replace(/<script\b[^>]*>[\s\S]*?<\/script\s*>/gi, '')
		.replace(/<style\b[^>]*>[\s\S]*?<\/style\s*>/gi, '')
		.replace(/<!--[\s\S]*?-->/g, '');
	const open: string[] = [];
	const issues: string[] = [];
	for (const match of clean.matchAll(/<(\/?)h([1-6])\b[^>]*>/gi)) {
		const level = match[2]!;
		if (match[1] === '/') {
			const expected = open.pop();
			if (expected !== level) {
				issues.push(`</h${level}> closes <h${expected ?? '?'}>`);
			}
		} else {
			open.push(level);
		}
	}
	return issues.concat(open.map((level) => `<h${level}> unclosed`));
}

async function expectVisibleWithoutEllipsis(
	page: Page,
	selector: string
): Promise<void> {
	const element = page.locator(selector);
	await expect(element).toBeVisible();
	expect(
		await element.evaluate((node) => getComputedStyle(node).textOverflow),
		`${selector} uses ellipsis`
	).not.toBe('ellipsis');
}

test('EN and DE blog singles render clean text, related cards and tabs', async ({
	page,
	context,
}) => {
	const paths = JSON.parse(
		wp([
			'eval',
			`$out = array(); foreach ( array( 'en' => 'best-solar-inverter-europe', 'de' => 'bester-solarwechselrichter-vergleich' ) as $lang => $slug ) {
	$post = get_page_by_path( $slug, OBJECT, 'post' );
	if ( ! $post || 'publish' !== $post->post_status || $lang !== pll_get_post_language( $post->ID ) ) {
		$ids = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1, 'lang' => $lang, 'fields' => 'ids' ) );
		$post = $ids ? get_post( $ids[0] ) : null;
	}
	$out[ $lang ] = $post ? wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) : '';
} echo wp_json_encode( $out );`,
		])
	) as Record<'en' | 'de', string>;
	await seedConsentCookies(context);
	await page.setViewportSize({ width: 1440, height: 900 });
	for (const lang of ['en', 'de'] as const) {
		expect(paths[lang], `published ${lang} post`).toBeTruthy();
		await page.goto(instance().url + paths[lang]);
		await expect(page.locator('#tv-blog-single-v1')).toBeVisible();
		const cards = page.locator('.tv-blog-single-related-card');
		await expect(cards.first()).toBeVisible();
		expect(await cards.count()).toBeGreaterThanOrEqual(1);
		expectCleanText(await page.locator('body').innerText());
		const tabs = page.locator('.lk-inv-tab');
		expect(await tabs.count()).toBeGreaterThanOrEqual(2);
		expect(await page.locator('.lk-inv-panel:visible').count()).toBe(1);
		const visiblePanels = () =>
			page
				.locator('.lk-inv-panel:visible')
				.evaluateAll((panels) =>
					panels.map((panel) => panel.textContent ?? '')
				);
		const before = (await visiblePanels()).join('\n');
		await tabs.nth(1).click();
		await expect
			.poll(async () => (await visiblePanels()).join('\n'))
			.not.toBe(before);
		expect(await page.locator('.lk-inv-panel:visible').count()).toBe(1);
	}
});

test('solution pages keep headings balanced, text clean and graph schema', async ({
	page,
}) => {
	for (const path of ['/solution/', '/de/loesung/']) {
		const response = await page.goto(instance().url + path);
		expect(response?.status(), path).toBe(200);
		const raw = await response!.text();
		expect(headingMismatches(raw), path).toEqual([]);
		const text = await page.locator('body').innerText();
		expectCleanText(text);
		expect(text, `${path} shortcodes`).not.toContain('[linker_');
		const scripts = await page
			.locator('script[type="application/ld+json"]')
			.allTextContents();
		expect(scripts.length, path).toBeGreaterThan(0);
		const graphs = scripts.map(
			(value) => JSON.parse(value) as Record<string, unknown>
		);
		expect(
			graphs.some((data) => Array.isArray(data?.['@graph'])),
			`${path} @graph schema`
		).toBe(true);
	}
});

test('CookieYes stays readable on both viewports without pre-consent RUM', async ({
	page,
	context,
}) => {
	const rum: string[] = [];
	page.on('request', (request) => {
		if (request.url().includes('cloudflareinsights.com')) {
			rum.push(request.url());
		}
	});
	for (const lang of ['en', 'de'] as const) {
		const path = lang === 'de' ? '/de/' : '/';
		for (const [width, height] of [
			[1440, 900],
			[390, 844],
		] as const) {
			await context.clearCookies();
			rum.length = 0;
			await page.setViewportSize({ width, height });
			await page.goto(instance().url + path);
			for (const selector of [
				'.cky-consent-container',
				'.cky-notice-des',
			]) {
				await expectVisibleWithoutEllipsis(page, selector);
			}
			const reader = page.locator('.cky-notice-des');
			if (width === 1440) {
				await expect
					.poll(() =>
						reader.evaluate(
							(el) => el.scrollHeight - el.clientHeight
						)
					)
					.toBeLessThanOrEqual(2);
			} else {
				await reader.focus();
				await page.keyboard.press('End');
				await expect
					.poll(() =>
						reader.evaluate(
							(el) =>
								el.scrollHeight - el.scrollTop - el.clientHeight
						)
					)
					.toBeLessThan(2);
			}
			await page.waitForTimeout(900);
			expect(rum, `${path} at ${width}px`).toEqual([]);
		}
	}
});

test('the inquiry dialog fits 1440x900 from home and product CTAs', async ({
	page,
	context,
}) => {
	await seedConsentCookies(context);
	await page.setViewportSize({ width: 1440, height: 900 });
	for (const [path, selector] of [
		['/', '#tv-header-v2 .tv-header-cta:not(.tv-mobile-cta)'],
		['/product/saj-h2-10k-t3/', '.pdp-purchase .pdp-btn-dark'],
	] as const) {
		await page.goto(instance().url + path);
		const entry = page.locator(selector).first();
		await expect(entry).toBeVisible();
		await entry.click();
		const dialog = page.locator('#lk-direct-inquiry-dialog[open]');
		await expect(dialog).toBeVisible();
		await expectDirectInquiryLayout(page);
		const box = (await dialog.boundingBox())!;
		expect(box.y, path).toBeGreaterThanOrEqual(0);
		expect(box.y + box.height, path).toBeLessThanOrEqual(900);
		const teamPhoto = dialog.locator('.lk-inq-team-photo');
		await expect(teamPhoto).toBeVisible();
		const photoWidth = await teamPhoto.evaluate(
			(image) => (image as HTMLImageElement).naturalWidth
		);
		expect(photoWidth, path).toBeGreaterThan(0);
		const desks = dialog.locator('.lk-inq-desks a');
		await desks
			.last()
			.evaluate((element) =>
				element.scrollIntoView({ block: 'end', behavior: 'instant' })
			);
		const linkBoxes = await desks.evaluateAll((links) =>
			links.map((link) => {
				const { y, height } = link.getBoundingClientRect();
				return { y, height };
			})
		);
		expect(linkBoxes.length, path).toBeGreaterThan(0);
		for (const linkBox of linkBoxes) {
			const inside =
				linkBox.y >= box.y &&
				linkBox.y + linkBox.height <= box.y + box.height + 1;
			expect(inside, `${path} inquiry desk link`).toBe(true);
		}
		await expect
			.poll(() =>
				dialog.locator('img:visible').evaluateAll((images) =>
					images
						.filter((image) => {
							const img = image as HTMLImageElement;
							return !img.complete || img.naturalWidth <= 0;
						})
						.map((image) => image.getAttribute('src'))
				)
			)
			.toEqual([]);
	}
});
