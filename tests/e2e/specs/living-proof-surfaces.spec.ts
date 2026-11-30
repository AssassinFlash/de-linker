import { expect, test, type Locator } from '@playwright/test';
import { instance } from '../lib/instance';

declare global {
	interface Window {
		livingProofShifts: number[];
	}
}

const retired =
	/Stefan Hartmann|Dirk van de Berg|Lena Hofmann|Jonas Richter|Mira van Dijk|NordSolar|GridVolt|HofSolar|Westfalen Stromtechnik|VoltMeet|EcoFlow|sales@de-linker\.com|Trustpilot|4\.6\/5|proforma/i;

async function playing(video: Locator) {
	await expect
		.poll(() =>
			video.evaluate(
				(el: HTMLVideoElement) =>
					el.readyState >= 2 && el.currentTime > 0 && !el.paused
			)
		)
		.toBe(true);
}

for (const [language, path] of [
	['en', '/'],
	['de', '/de/ueber-uns/'],
] as const) {
	for (const width of [1440, 390]) {
		test(
			language +
				' ' +
				width +
				' loads only visible films and opens partner films on demand',
			async ({ page, baseURL }, testInfo) => {
				await page.setViewportSize({
					width,
					height: width === 390 ? 844 : 900,
				});
				const videoRequests: string[] = [];
				const youtubeRequests: string[] = [];
				page.on('request', (request) => {
					const url = new URL(request.url());
					if (/\.(webm|mp4)$/i.test(url.pathname))
						videoRequests.push(url.pathname);
					if (
						/(^|\.)(youtube(-nocookie)?\.com|youtu\.be)$/.test(
							url.hostname
						)
					)
						youtubeRequests.push(url.href);
				});
				await page.addInitScript(() => {
					const shifts: number[] = [];
					window.livingProofShifts = shifts;
					new PerformanceObserver((list) => {
						for (const entry of list.getEntries() as (PerformanceEntry & {
							hadRecentInput: boolean;
							value: number;
						})[]) {
							if (!entry.hadRecentInput) shifts.push(entry.value);
						}
					}).observe({ type: 'layout-shift', buffered: true });
				});
				await page.goto(new URL(path, baseURL ?? instance().url).href, {
					waitUntil: 'load',
				});
				await page.evaluate(() => document.fonts.ready);
				const shorts = page.locator('#living-proof-shorts');
				const tools = page.locator('#living-proof-tools');
				const guides = page.locator('#living-proof-guides');
				await expect(shorts).toHaveCount(1);
				await expect(tools).toHaveCount(1);
				await expect(
					guides.locator('article h3 > a.lp-guide-link')
				).toHaveCount(3);
				expect(
					await page
						.locator('section[id^="living-proof-"]')
						.allTextContents()
				).not.toEqual(
					expect.arrayContaining([expect.stringMatching(retired)])
				);
				await expect(page.locator('#testimonials')).toHaveCount(0);
				await expect(
					page.locator(
						'.lp-surface video source[src], .lp-oem-dialog iframe'
					)
				).toHaveCount(0);
				expect(videoRequests).toEqual([]);
				expect(youtubeRequests).toEqual([]);
				const initialShift = await page.evaluate(() =>
					window.livingProofShifts.reduce((a, b) => a + b, 0)
				);
				expect(initialShift).toBeLessThanOrEqual(0.005);
				const dismiss = page.locator(
					'[data-cky-tag="reject-button"]:visible'
				);
				if (await dismiss.isVisible()) await dismiss.click();
				const hiddenLayout =
					width === 390 ? '.lp-desktop-only' : '.lp-mobile-only';
				await shorts.scrollIntoViewIfNeeded();
				const first = shorts.locator('video:visible').first();
				await playing(first);
				if (width === 390) {
					const thumbs = shorts.locator(
						'button[data-lp-short]:visible'
					);
					await expect(thumbs).toHaveCount(4);
					await thumbs.nth(1).click();
					await expect(thumbs.nth(1)).toHaveAttribute(
						'aria-pressed',
						'true'
					);
					await playing(shorts.locator('video:visible').first());
					await thumbs.nth(3).click();
				}
				const trigger = shorts
					.locator('.lp-oem-trigger:visible')
					.first();
				const filmId = await trigger.getAttribute('data-yt-id');
				expect(youtubeRequests).toEqual([]);
				await trigger.click();
				const dialog = page.locator('dialog.lp-oem-dialog');
				await expect(dialog).toBeVisible();
				await expect(dialog.locator('iframe')).toHaveAttribute(
					'src',
					'https://www.youtube-nocookie.com/embed/' +
						filmId +
						'?autoplay=1&rel=0'
				);
				await page.keyboard.press('Escape');
				await expect(dialog).toBeHidden();
				await expect(dialog.locator('iframe')).toHaveCount(0);
				await tools.scrollIntoViewIfNeeded();
				const steps = tools.locator('button[data-lp-step]:visible');
				await expect(steps).toHaveCount(4);
				await expect(
					steps.nth(language === 'de' ? 3 : 0)
				).toHaveAttribute('aria-pressed', 'true');
				for (const index of [0, 1, 2, 3]) {
					await steps.nth(index).click();
					await expect(steps.nth(index)).toHaveAttribute(
						'aria-pressed',
						'true'
					);
					const current = tools.locator('video:visible').first();
					await playing(current);
					expect(
						await current.evaluate(
							(el: HTMLVideoElement) => el.currentSrc
						)
					).toMatch(
						new RegExp(
							'step' +
								(index + 1) +
								'-[^/]+-' +
								language +
								'\\.(webm|mp4)$'
						)
					);
				}
				await expect(
					page.locator('.lp-surface ' + hiddenLayout + ' source[src]')
				).toHaveCount(0);
				await testInfo.attach('network', {
					contentType: 'application/json',
					body: JSON.stringify({
						initialVideoRequests: 0,
						initialVideoBytes: 0,
						initialYouTubeRequests: 0,
						initialShift,
						hiddenHydratedSources: 0,
						videoRequests,
						youtubeRequests,
					}),
				});
			}
		);
	}
}
