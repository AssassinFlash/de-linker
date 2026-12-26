import { test, expect } from '@playwright/test';
import { instance } from '../lib/instance';
import {
	expectNoStorage,
	homeAsk,
	matrix,
	mockGenie,
	productTool,
	comparison,
	documents,
} from '../lib/genieMock';

for (const { home, workspace, lang, viewport, tag } of matrix) {
	test(
		tag +
			' home keeps its editor and one conversation through follow-up, draft and expand',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			state.tools = [productTool(lang)];
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			const hero = page.locator('.hero-cinematic');
			const initial = await hero.boundingBox();
			await expect(hero.locator('.hero-send')).toHaveAttribute(
				'href',
				workspace
			);
			expect(state.caps).toHaveLength(0);
			await expectNoStorage(page);
			await homeAsk(page, 'saj');
			const dock = page.locator('.g-shell--dock');
			await expect(dock).toBeVisible();
			const size = await dock.boundingBox();
			expect(size?.width).toBe(viewport.width === 390 ? 390 : 440);
			if (viewport.width === 390)
				expect(size?.height).toBe(viewport.height);
			await expect(dock.locator('.g-pcard')).toHaveCount(3);
			expect((await hero.boundingBox())?.height).toBe(initial?.height);
			expect(state.requests).toHaveLength(1);
			expect(state.caps).toHaveLength(1);
			expect(state.caps[0]?.locale).toBe(lang);
			expect(state.requests[0]?.messages[0]?.parts[0]?.text).toBe('saj');
			await expect(page).toHaveURL(instance().url + home);
			await expect(
				hero.locator('.linker-genie-hero__surface')
			).toHaveCount(0);
			expect(
				await dock.evaluate(
					(node) => node.getRootNode() instanceof ShadowRoot
				)
			).toBe(true);
			await expect(dock.locator('.g-head')).toHaveCSS(
				'background-color',
				'rgb(11, 29, 22)'
			);
			await expect(dock.locator('.g-turn-ai a.g-link')).toHaveAttribute(
				'href',
				'/product/chs2/'
			);
			const option = dock.locator('.g-opt-btn');
			await expect(option).toHaveCSS('border-radius', '9999px');
			const follow = await option.innerText();
			state.tools = [comparison, documents];
			await option.click();
			await expect(dock.locator('.g-cmp-tbl')).toContainText('4P');
			await expect(dock.locator('.g-doc')).toHaveAttribute(
				'href',
				'/manual.pdf#page=7'
			);
			await expect(dock.locator('.g-pcard')).toHaveCount(3);
			expect(state.requests).toHaveLength(2);
			const history = state.requests[1]!.messages;
			expect(history[1]?.parts[1]?.output).toEqual(
				productTool(lang).output
			);
			expect(history.at(-1)?.parts[0]?.text).toBe(follow);
			const add = dock.locator('.g-pcard-draft').first();
			await add.click();
			await expect(add).toBeDisabled();
			await expect(add).toContainText('✓');
			expect(state.writes).toEqual([
				{
					conversation_id: 51,
					tool_call_id: 'answer-1-0',
					product_id: 4107,
					lang,
				},
			]);
			await dock.locator('.g-head a').click();
			await expect(page).toHaveURL(instance().url + workspace);
			await expect(
				page.locator('.g-shell--workspace .g-pcard')
			).toHaveCount(3);
			await expect(page.locator('.g-pcard-draft').first()).toBeDisabled();
			await expect(
				page.locator('.g-shell--dock,.linker-genie-open')
			).toHaveCount(0);
			await expect(page.locator('.g-doc')).toHaveAttribute(
				'href',
				'/manual.pdf#page=7'
			);
			if (viewport.width < 980)
				await page.locator('.g-head .g-ws-rail-btn').click();
			await expect(page.locator('.g-draft-box')).toContainText('(1)');
			expect(state.requests).toHaveLength(2);
			await expectNoStorage(page);
		}
	);
	test(
		tag +
			' home capsules, Enter and Escape preserve the page, focus and in-memory draft',
		async ({ page }) => {
			const state = await mockGenie(page, viewport);
			await page.goto(instance().url + home, {
				waitUntil: 'domcontentloaded',
			});
			const field = page.locator('.hero-cinematic .hero-prompt');
			await field.fill('First line');
			await field.press('Shift+Enter');
			await field.dispatchEvent('keydown', {
				key: 'Enter',
				isComposing: true,
			});
			expect(state.requests).toHaveLength(0);
			await field.press('Enter');
			await expect(page.locator('.g-turn-ai')).toHaveCount(1);
			await page.locator('.g-comp-in').fill('Unsent draft');
			await page.keyboard.press('Escape');
			await expect(page.locator('.g-dialog')).toBeHidden();
			await expect(field).toBeFocused();
			const capsule = page
				.locator('.hero-cinematic .hero-capsule')
				.first();
			await expect(capsule).toHaveAttribute('href', workspace);
			const text = (await capsule.textContent())!.trim();
			await capsule.click();
			await expect(page.locator('.g-turn-user')).toHaveCount(2);
			await expect(page.locator('.g-comp-in')).toHaveValue(
				'Unsent draft'
			);
			expect(state.requests.at(-1)?.messages.at(-1)?.parts[0]?.text).toBe(
				text
			);
			await expect(page).toHaveURL(instance().url + home);
			await expectNoStorage(page);
		}
	);
}
