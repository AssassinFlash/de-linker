/** The planner's first rendered frame must already speak the page language. */
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';

test.setTimeout(180_000);

test('de: the first New project dialog is German while the catalog load is delayed', async ({
	page,
	context,
}) => {
	await seedConsentCookies(context);
	expect(instance().url).toMatch(/^http:\/\/127\.0\.0\.1:\d+$/);
	// Hold the full translation catalog back until the unmounted shell state
	// has been observed; the loader promise is bounded, but nothing else in
	// this test may rely on that bound.
	let release!: () => void;
	const gate = new Promise<void>((resolve) => {
		release = resolve;
	});
	await page.route('**/linker-tools-de_DE_formal-*.json*', async (route) => {
		await gate;
		await route.continue();
	});
	await page.goto(`${instance().url}/de/loesungskonfigurator/`);

	// A first-time guest already sees the translated shell while the full
	// catalog is pending. Interactive planner controls wait for that catalog.
	await page.waitForFunction(
		() =>
			typeof (window as { linkerToolsCatalog?: unknown })
				.linkerToolsCatalog !== 'undefined'
	);
	const planner = page.locator('[data-linker-planner]');
	await expect(planner.getByRole('heading', { level: 1 })).toHaveText(
		'Passendes PV- und Speichersystem konfigurieren'
	);
	await expect(planner.locator('button')).toHaveCount(0);
	await expect(planner).not.toContainText(
		'Configure a matched PV & storage system'
	);
	release();

	const open = planner.getByRole('button', {
		name: 'Projektdaten eingeben',
		exact: true,
	});
	await expect(open).toBeVisible({ timeout: 120_000 });
	const [firstForm] = await Promise.all([
		planner.evaluate(
			(root) =>
				new Promise<string>((resolve) => {
					const observer = new MutationObserver(() => {
						const form = root.querySelector('form');
						if (form) {
							observer.disconnect();
							resolve(form.textContent ?? '');
						}
					});
					observer.observe(root, { subtree: true, childList: true });
				})
		),
		open.click(),
	]);
	expect(firstForm).toContain('Projektname');
	expect(firstForm).toContain('Systeme vergleichen');
	expect(firstForm).not.toContain('Project name');
	expect(firstForm).not.toContain('Compare systems');
	const form = planner.getByRole('form', {
		name: 'Projektoptionen vergleichen',
		exact: true,
	});
	await expect(
		form.getByRole('button', { name: 'Systeme vergleichen', exact: true })
	).toBeVisible();
	await expect(
		form.getByRole('button', { name: 'Varianten vergleichen', exact: true })
	).toBeVisible();
});
