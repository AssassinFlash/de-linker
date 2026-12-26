/** A commercial load profile and target feed the native 15-minute demand comparison. */
import { expect, test, type Page } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { launchHomepageConfigurator } from '../lib/home-configurator';
import { instance } from '../lib/instance';

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

function loadProfile(days: number): string {
	const lines = ['Time,Load'];
	for (let day = 0; day < days; day += 1) {
		for (let quarter = 0; quarter < 96; quarter += 1) {
			const hour = quarter / 4;
			const kw = hour >= 7 && hour < 18 ? 95 + (quarter % 8) * 3 : 18;
			const at = new Date(Date.UTC(2026, 0, day + 1, 0, quarter * 15));
			lines.push(at.toISOString() + ',' + kw);
		}
	}
	return lines.join('\n');
}

async function sizeStorage(
	page: Page,
	days: number,
	width: number,
	title: string
) {
	await page.setViewportSize({ width, height: width === 390 ? 844 : 900 });
	await page.goto(instance().url);
	const form = await launchHomepageConfigurator(page, 'en');
	await form.getByLabel('Project name', { exact: true }).fill(title);
	await form.locator('select[name=country]').selectOption('DE');
	await form
		.getByLabel('Town or site', { exact: true })
		.fill('80331 München');
	await form
		.getByRole('combobox', { name: 'Site use', exact: true })
		.selectOption('commercial');
	await form
		.locator('select[name=system_scope]')
		.selectOption('storage_only');
	await form.locator('select[name=project_purpose]').selectOption('peak');
	await form
		.getByRole('combobox', { name: 'Grid connection', exact: true })
		.selectOption('3');
	await form.locator('[name=annual_load_kwh]').fill('380000');
	await form.locator('[name=annual_load_basis]').selectOption('bill_total');
	const target = form.locator('[name=peak_import_kw]');
	await target.fill('70');
	await expect(target).toBeVisible();
	const targetBox = await target.boundingBox();
	expect(targetBox!.x).toBeGreaterThanOrEqual(0);
	expect(targetBox!.x + targetBox!.width).toBeLessThanOrEqual(width + 1);

	const csv = loadProfile(days);
	await form.locator('input[name=load_profile]').setInputFiles({
		name: 'load.csv',
		mimeType: 'text/csv',
		buffer: Buffer.from(csv),
	});
	await form.locator('select[name=load_profile_delimiter]').selectOption(',');
	await form
		.locator('input[name=load_profile_source]')
		.fill('Synthetic commercial site load');
	await form
		.locator('textarea[name=load_profile_rights]')
		.fill('Generated for this local regression.');
	await form
		.getByLabel('Timestamp column', { exact: true })
		.selectOption('Time');
	await form.getByLabel('Value column', { exact: true }).selectOption('Load');
	await form
		.getByLabel('Value meaning and unit', { exact: true })
		.selectOption('interval_average_kw');
	await form
		.getByLabel('Decimal separator in the file', { exact: true })
		.selectOption('.');
	await form
		.getByLabel('Interval boundaries', { exact: true })
		.selectOption('fixed');
	await form
		.getByLabel('The timestamp identifies…', { exact: true })
		.selectOption('start');
	await form.getByLabel('Interval duration').fill('15');
	await form
		.getByLabel('Source time zone', { exact: true })
		.selectOption('UTC');

	const reply = (path: string) =>
		page.waitForResponse(
			(response) =>
				response.request().method() === 'POST' &&
				new URL(response.url()).pathname.endsWith('/' + path),
			{ timeout: 150_000 }
		);
	const [uploaded, preview, comparison] = await Promise.all([
		reply('profiles/csv'),
		reply('profiles/preview'),
		reply('runs/find-equipment'),
		form
			.getByRole('button', { name: 'Compare systems', exact: true })
			.click(),
	]);
	expect(uploaded.ok()).toBe(true);
	expect(preview.ok()).toBe(true);
	expect(comparison.ok()).toBe(true);
	const upload = uploaded.request().postDataJSON();
	expect(Buffer.from(upload.content_base64, 'base64').toString()).toBe(csv);
	expect(upload.mapping).toMatchObject({
		value_kind: 'interval_average_kw',
		interval_seconds: 900,
	});
	const source = preview.request().postDataJSON();
	expect(source.project_id).toBe(upload.project_id);
	expect(comparison.request().postDataJSON()).toMatchObject({
		project_id: source.project_id,
		inputs: {
			profile_selections: { selected: { gross_load: source.asset_id } },
			energy_scenario: {
				schedule: [expect.objectContaining({ import_cap_kw: 70 })],
			},
		},
	});

	const options = page.locator('.sc-system-options');
	await expect(
		options.getByRole('heading', {
			name: 'Your demand profile',
			exact: true,
		})
	).toBeVisible({ timeout: 150_000 });
	await expect(
		options
			.getByText('Grid import peak without storage', { exact: true })
			.locator('+ dd')
	).toHaveText('116 kW');
	await expect(
		options
			.getByText('Target grid import limit', { exact: true })
			.locator('+ dd')
	).toHaveText('70 kW');
	const sized = options
		.locator('.sc-comparison > .sc-package')
		.filter({
			has: page
				.locator('p')
				.filter({ hasText: 'Grid import peak, lower bound' }),
		})
		.first();
	await expect(sized).toBeVisible({ timeout: 150_000 });
	await expect(sized.locator('.sc-package-capacity strong')).toHaveText(
		/[1-9][\d,.]*\s*kWh/
	);
	await expect(
		sized
			.locator('p')
			.filter({ hasText: 'Grid import peak, lower bound' })
			.locator('strong')
	).toHaveText(/^[\d,.]+ kW$/);
	const box = await sized.boundingBox();
	expect(box!.x).toBeGreaterThanOrEqual(0);
	expect(box!.x + box!.width).toBeLessThanOrEqual(width + 1);
}

test('a commercial project with a load profile and a target peak is sized from both', async ({
	page,
}) => {
	await sizeStorage(page, 30, 1440, 'K-line commercial sized');
});

test('the panel stays usable at the phone width the site is judged on', async ({
	page,
}) => {
	await sizeStorage(page, 7, 390, 'K-line commercial 390');
});
