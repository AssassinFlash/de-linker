import { randomUUID } from 'node:crypto';
import { expect, test, type Locator, type Page } from '@playwright/test';
import {
	ownedPlannerTest,
	plannerProjectSession,
} from '../lib/configurator-site';
import { seedConsentCookies } from '../lib/consent';
import { enginePost, plannerPost } from '../lib/engine';
import { launchHomepageConfigurator } from '../lib/home-configurator';
import { instance } from '../lib/instance';
import { resumePlannerProject } from '../lib/resume-planner-project';

const words = {
	en: {
		home: '/',
		title: 'Project name',
		town: 'Town or site',
		use: 'Site use',
		phase: 'Grid connection',
		inverter: 'Inverter or integrated storage system',
		battery: 'Battery or storage system',
		batteryUse: 'Battery use',
		modules: 'Modules per stack',
		stacks: 'Parallel stacks',
		compare: 'Compare systems',
		power: 'Continuous discharge power',
		capacity: 'Usable storage capacity',
		save: 'Save snapshot',
		saved: 'Saved',
		review: 'Review & send',
		report: 'Project report',
		appendix: 'Technical & Compliance Appendix',
		preview: 'Preview report',
		pairing: 'Manufacturer pairing',
		conditions: 'Components and manufacturer conditions',
		met: 'Checked requirements met',
		further: 'Further checks required',
		notMet: 'Requirements not met',
		document: 'Open document',
		source: 'Source document',
		page: 'Page',
	},
	de: {
		home: '/de/',
		title: 'Projektname',
		town: 'Ort oder Standort',
		use: 'Nutzung des Standorts',
		phase: 'Netzanschluss',
		inverter: 'Wechselrichter oder integriertes Speichersystem',
		battery: 'Batterie oder Speichersystem',
		batteryUse: 'Umgang mit der Batterie',
		modules: 'Batteriemodule je Batteriestapel',
		stacks: 'Parallel geschaltete Batteriestapel',
		compare: 'Systeme vergleichen',
		power: 'Kontinuierliche Entladeleistung',
		capacity: 'Nutzbare Speicherkapazität',
		save: 'Projektstand speichern',
		saved: 'Gespeichert',
		review: 'Prüfen & anfragen',
		report: 'Projektbericht',
		appendix: 'Technischer & rechtlicher Anhang',
		preview: 'Berichtsvorschau',
		pairing: 'Herstellerangaben zur Kombination',
		conditions: 'Komponenten und Herstellervorgaben',
		met: 'Geprüfte Anforderungen erfüllt',
		further: 'Weitere Prüfung erforderlich',
		notMet: 'Anforderungen nicht erfüllt',
		document: 'Dokument öffnen',
		source: 'Quelldokument',
		page: 'Seite',
	},
} as const;
type Language = keyof typeof words;
interface DocumentRef {
	url: string;
	page?: number | null;
}
interface Evidence {
	conditions: Array<Record<Language, string>>;
	documents: DocumentRef[];
}
interface Assessment {
	selected_products: Array<{
		product_id: number;
		brand: string;
		model: string;
	}>;
	manufacturer_pair: Evidence & { verdict: string };
	installation_requirements?: Evidence[];
	checks: Array<{ id: string; status: string }>;
}

const sajDocuments = [
	{
		url: 'https://de-linker.com/wp-content/uploads/2026/10/SAJ_HS2-AS2_5-10K-T2_User-Manual_DE_V0.3.pdf',
		page: 12,
	},
	{
		url: 'https://de-linker.com/wp-content/uploads/2026/09/B2-5-25K-HV1HV5-datasheet-EN-BEU.pdf',
		page: 2,
	},
];

const pairings = [
	{
		title: 'a released pairing shows its manufacturer conditions and every cited document',
		inverter: 'GoodWe GW80K-ET-G10',
		battery: 'GoodWe GW61.4-BAT-AC-G10',
		inverterId: 1946,
		batteryId: 1954,
		projectUse: 'commercial',
		pv: '8',
		power: '5',
		modules: null,
		verdict: 'released',
		check: 'satisfied',
	},
	{
		title: 'a document set that does not list the pair does not pass for released',
		inverter: 'GoodWe GW6K-ETA-G20',
		battery: 'SAJ B2-10.0-HV1',
		inverterId: 6513,
		batteryId: 2067,
		projectUse: 'residential',
		pv: '6',
		power: '3',
		modules: null,
		verdict: 'not_released',
		check: 'unresolved',
	},
	{
		title: 'a released pair cites its pages and judges the module count the condition names',
		inverter: 'SAJ HS2-6K-T2-X',
		battery: 'SAJ BU2-5.0-HV1',
		inverterId: 1183,
		batteryId: 2090,
		projectUse: 'residential',
		pv: '6',
		power: '3',
		modules: '2',
		verdict: 'released',
		check: 'satisfied',
	},
	{
		title: 'a released pair whose condition this configuration breaks is not reported as met',
		inverter: 'SAJ HS2-6K-T2-X',
		battery: 'SAJ BU2-5.0-HV1',
		inverterId: 1183,
		batteryId: 2090,
		projectUse: 'residential',
		pv: '6',
		power: '3',
		modules: '1',
		verdict: 'released',
		check: 'violated',
	},
] as const;

test.beforeEach(async ({ context, page }) => {
	await seedConsentCookies(context);
	page.setDefaultTimeout(20_000);
});
async function showDetails(details: Locator) {
	if ((await details.getAttribute('open')) === null)
		await details.locator('summary').first().click();
}

async function reviewedEquipment(
	page: Page,
	lang: Language,
	pair: (typeof pairings)[number]
) {
	const text = words[lang];
	const title = 'Compatibility ' + lang + ' ' + randomUUID();
	await page.goto(instance().url + text.home, {
		waitUntil: 'domcontentloaded',
	});
	const intake = await launchHomepageConfigurator(page, lang);
	await intake.getByLabel(text.title).fill(title);
	await intake.locator('[name=country]').selectOption('DE');
	await intake.getByLabel(text.town).fill('80331 München');
	await intake.locator('[name=system_scope]').selectOption('new_pv_storage');
	await intake.getByLabel(text.use).selectOption(pair.projectUse);
	await intake.locator('[name=project_purpose]').selectOption('self');
	await intake
		.getByRole('combobox', { name: text.phase, exact: true })
		.selectOption('3');
	await intake.locator('[name=pv_dc_kw]').fill(pair.pv);
	const arrangement = intake.locator('details.sc-project-equipment');
	await showDetails(arrangement);
	const inverter = arrangement.getByRole('combobox', {
		name: text.inverter,
		exact: true,
	});
	const battery = arrangement.getByRole('combobox', {
		name: text.battery,
		exact: true,
	});
	await inverter.selectOption({ label: pair.inverter });
	await battery.selectOption({ label: pair.battery });
	await expect(inverter).toHaveValue(String(pair.inverterId));
	await expect(battery).toHaveValue(String(pair.batteryId));
	if (pair.modules) {
		await arrangement
			.getByRole('combobox', { name: text.batteryUse, exact: true })
			.selectOption('retain');
		await arrangement
			.getByRole('spinbutton', { name: text.modules, exact: true })
			.fill(pair.modules);
		await arrangement
			.getByRole('spinbutton', { name: text.stacks, exact: true })
			.fill('1');
	}
	const discovery = page.waitForResponse((response) =>
		new URL(response.url()).pathname.endsWith('/runs/find-equipment')
	);
	await intake
		.getByRole('button', { name: text.compare, exact: true })
		.click();
	await expect(page).toHaveURL(/project=[a-f0-9]{32}/);
	const searchReply = await discovery;
	expect(searchReply.ok()).toBe(true);
	const projectId = new URL(page.url()).searchParams.get('project')!;
	const api = await plannerProjectSession(page, searchReply, projectId);
	await expect(page.locator('.sc-system-options')).toBeVisible({
		timeout: 90000,
	});
	const nav = await resumePlannerProject(page, lang, title, 'energy');
	const workspace = page.locator('[data-linker-planner]');
	const demand = workspace.locator('details.sc-demand-requirements');
	await showDetails(demand);
	await demand.getByLabel(text.power).fill(pair.power);
	await demand.getByLabel(text.capacity).fill('10');
	await workspace
		.getByRole('button', { name: text.save, exact: true })
		.click();
	await expect(
		workspace.locator('.sc-project-heading').getByRole('status')
	).toContainText(text.saved, { timeout: 60000 });

	const reportRequest = page.waitForRequest(
		(r) =>
			r.method() === 'POST' &&
			new URL(r.url()).pathname.endsWith('/runs/report')
	);
	await nav.getByRole('button', { name: new RegExp(text.review) }).click();
	const report = workspace
		.locator('details.sc-review-details')
		.filter({
			has: page.locator('summary').filter({ hasText: text.report }),
		})
		.first();
	await showDetails(report);
	const request = (await reportRequest).postDataJSON();
	expect(request.project_id).toBe(projectId);
	expect(request.options.equipment_run_id).toMatch(/^[a-f0-9]{32}$/);
	const checkedRun = await api.completed(request.options.equipment_run_id);
	expect(checkedRun.project_id).toBe(projectId);
	const result = checkedRun.result.assessment as Assessment;
	for (const [id, label] of [
		[pair.inverterId, pair.inverter],
		[pair.batteryId, pair.battery],
	] as const) {
		const selected = result.selected_products.find(
			(product) => product.product_id === id
		);
		expect(selected).toBeDefined();
		expect(selected!.brand + ' ' + selected!.model).toBe(label);
	}
	expect(request).toMatchObject({
		project_id: projectId,
		expected_revision: checkedRun.revision,
		options: { equipment_run_id: checkedRun.id },
	});
	await expect(
		workspace.getByRole('button', { name: text.preview, exact: true })
	).toBeEnabled({ timeout: 90000 });
	const appendix = report.locator('details').filter({
		has: page.locator('summary').filter({ hasText: text.appendix }),
	});
	await showDetails(appendix);
	await test.info().attach('manufacturer-pairing.json', {
		body: JSON.stringify({
			project: projectId,
			equipmentRun: checkedRun.id,
			revision: checkedRun.revision,
			selected: result.selected_products,
			manufacturer: result.manufacturer_pair,
			modulesPerStack: pair.modules,
		}),
		contentType: 'application/json',
	});
	return { report, assessment: result };
}

for (const lang of ['en', 'de'] as const) {
	for (const pair of pairings) {
		ownedPlannerTest(`${lang}: ${pair.title}`, async ({ page }) => {
			test.setTimeout(180000);
			await page.setViewportSize({ width: 1440, height: 900 });
			const text = words[lang];
			const { report, assessment } = await reviewedEquipment(
				page,
				lang,
				pair
			);
			const manufacturer = assessment.manufacturer_pair;
			expect(manufacturer.verdict).toBe(pair.verdict);
			expect(manufacturer.conditions.length).toBeGreaterThan(0);
			const status = assessment.checks.find(
				(check) => check.id === 'manufacturer_pair'
			);
			expect(status?.status).toBe(pair.check);
			const result = report
				.locator('section')
				.filter({
					has: page.getByRole('heading', {
						name: text.pairing,
						exact: true,
					}),
				})
				.last();
			const label =
				pair.check === 'satisfied'
					? text.met
					: pair.check === 'unresolved'
						? text.further
						: text.notMet;
			await expect(result).toContainText(label);
			const rejected =
				pair.check === 'satisfied' ? text.notMet : text.met;
			await expect(result).not.toContainText(rejected);
			const section = report
				.locator('section')
				.filter({
					has: page.getByRole('heading', {
						name: text.conditions,
						exact: true,
					}),
				})
				.last();
			await expect(section).toBeVisible();
			const evidence = [
				...(assessment.installation_requirements ?? []),
				manufacturer,
			];
			for (const requirement of evidence) {
				for (const condition of requirement.conditions)
					await expect(section).toContainText(condition[lang]);
			}
			const unique = new Map<string, DocumentRef>();
			for (const requirement of evidence) {
				for (const document of requirement.documents)
					unique.set(
						JSON.stringify([document.url, document.page ?? null]),
						document
					);
			}
			const documents = [...unique.values()];
			const rows = section.locator('.sc-report-citation');
			await expect(rows).toHaveCount(documents.length);
			if (pair.modules)
				expect(
					manufacturer.documents.filter((doc) => doc.page != null)
				).toEqual(sajDocuments);
			for (const [i, document] of documents.entries()) {
				const row = rows.nth(i);
				const expected =
					document.page == null
						? text.source
						: text.source + ' · ' + text.page + ' ' + document.page;
				await expect(row.locator('dt')).toHaveText(expected);
				const link = row.getByRole('link', {
					name: text.document,
					exact: true,
				});
				await expect(link).toHaveAttribute('href', document.url);
				expect(document.url).toMatch(
					/^https:\/\/de-linker\.com\/.+\.pdf$/
				);
				await expect(link).toHaveAttribute('target', '_blank');
				await expect(link).toHaveAttribute('rel', /\bnoreferrer\b/);
			}
		});
	}
}

test('the current Woo equipment feed keeps panel specifications out of the catalogue', async () => {
	const reply = await plannerPost<{
		prepared: boolean;
		products: Array<{ id: number }>;
	}>(
		'products/current',
		{ schema_version: 1 },
		{
			kind: 'guest',
			subject: `compat-overlay:${Date.now()}`,
		}
	);
	expect(reply.status).toBe(200);
	expect(reply.body.prepared).toBe(true);
	expect(reply.body.products.length).toBeGreaterThan(0);
	expect(reply.body).not.toHaveProperty('pv_modules');
	expect(reply.body).not.toHaveProperty('module_diagnostics');
});

test('a design without panel electrical data leaves string layout unknown', async () => {
	const design = await enginePost<{
		status: string;
		selected: { strings: unknown; lines: Array<{ role: string }> } | null;
	}>('/design/residential', {
		locale: 'en',
		plz: '80538',
		country: 'DE',
		annual_kwh: 5000,
		pv_kwp: 10,
		phase: 3,
	});
	expect(design.status).toBe('solution');
	expect(design.selected).toBeTruthy();
	expect(design.selected!.strings).toBeNull();
});
