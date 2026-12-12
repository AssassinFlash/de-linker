import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import {
	matrix,
	mockGenie,
	expectNoStorage,
	partsTool,
} from '../lib/genieMock';
for (const { tag, viewport, home } of matrix) {
	test(
		tag +
			' photo, BOM and PDF share a single stripped upload turn and stay out of later requests',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [partsTool];
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await page
				.locator(
					'.hero-cinematic [data-linker-assistant-open="nameplate"]'
				)
				.click();
			const picker = page.locator(
				'[data-linker-app="genie"] input[type=file]'
			);
			await expect(picker).toHaveCount(1);
			const png = await page.evaluate(() => {
				const canvas = document.createElement('canvas');
				canvas.width = 12;
				canvas.height = 16;
				return canvas.toDataURL().split(',')[1]!;
			});
			const photo = Buffer.concat([
				Buffer.from(png, 'base64'),
				Buffer.from('EXIF_GPS_TEST'),
			]);
			await picker.setInputFiles([
				{ name: 'photo.png', mimeType: 'image/png', buffer: photo },
				{
					name: 'bom.csv',
					mimeType: 'text/csv',
					buffer: Buffer.from('model,quantity\nCHS2,3'),
				},
				{
					name: 'diagram.pdf',
					mimeType: 'application/pdf',
					buffer: Buffer.from('%PDF-1.4'),
				},
			]);
			await expect(page.locator('.g-foot .g-opt-btn')).toHaveCount(3);
			expect(state.requests).toHaveLength(0);
			await page.locator('.g-comp-btn').click();
			await expect(page.locator('.g-parts')).toContainText('unknown-SKU');
			const files = state.requests[0]!.messages[0]!.parts.filter(
				(part) => part.type === 'file'
			);
			expect(files.map((file) => file.mediaType)).toEqual([
				'image/jpeg',
				'text/csv',
				'application/pdf',
			]);
			const jpeg = Buffer.from(files[0]!.url!.split(',')[1]!, 'base64');
			expect(jpeg[0]).toBe(0xff);
			expect(jpeg.includes('EXIF_GPS_TEST')).toBe(false);
			await picker.setInputFiles({
				name: 'invalid.pdf',
				mimeType: 'application/pdf',
				buffer: Buffer.from('other'),
			});
			await expect(page.locator('.g-foot [role=alert]')).toBeVisible();
			await expect(page.locator('.g-comp-btn')).toBeDisabled();
			state.tools = [];
			await page.locator('.g-comp-in').fill('Compare');
			await page.locator('.g-comp-btn').click();
			await expect(page.locator('.g-turn-ai')).toHaveCount(2);
			expect(JSON.stringify(state.requests[1])).not.toContain('base64,');
			await expect(page.locator('.g-parts')).toHaveCount(1);
			await expectNoStorage(page);
		}
	);
	test(
		tag + ' unsupported dictation keeps the source editable without asking',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			await page.addInitScript(() => {
				for (const key of [
					'SpeechRecognition',
					'webkitSpeechRecognition',
				])
					Object.defineProperty(window, key, { value: undefined });
			});
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			await page.locator('.hero-prompt').fill('SAJ CHS2');
			await page
				.locator('.hero-cinematic [data-linker-assistant-open="voice"]')
				.click();
			await expect(page.locator('.g-foot [role=alert]')).toBeVisible();
			await expect(page.locator('.g-comp-in')).toHaveValue('SAJ CHS2');
			expect(state.requests).toHaveLength(0);
		}
	);
}
