import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import {
	expect,
	type Locator,
	type Page,
	type Response,
} from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { ownedPlannerTest as test } from '../lib/configurator-site';
import { fixture } from '../lib/issued-quotation';
import {
	compareSavedFromHome,
	draftLines,
	expectReviewedProducts,
	launchHomepageConfigurator,
	reportedInquiryForm,
	useGuestInquiryVerification,
} from '../lib/home-configurator';
import { instance, isolateMailBudgets, REPO_ROOT, wp } from '../lib/instance';
import { resumePlannerProject } from '../lib/resume-planner-project';
import { waitForTurnstile } from '../lib/turnstile';

useGuestInquiryVerification();

const labels = {
	en: {
		home: '/',
		title: 'Project name',
		location: 'Town or site',
		use: 'Site use',
		phase: 'Grid connection',
		load: 'Backup load',
		duration: 'Required duration',
		compare: 'Compare systems',
		choose: 'Use this configuration',
		received: 'Inquiry received',
		send: 'Send inquiry',
		add: 'Add to solution draft',
		review: 'Review & send',
		viewDraft: 'View solution draft',
		previous: 'Check previous request',
		projectStep: 'Project & direction',
		strings: 'PV strings and inputs',
		setStrings: 'Set up PV strings',
		minimum: 'Lowest design ambient temperature',
		temperatureSource: 'Temperature source and location',
		input: 'Inverter input',
		selectAll: 'Select all available modules',
		addModules: 'Add selected modules to string',
		save: 'Save snapshot',
		reportDetails: 'Project report',
		appendix: 'Technical & Compliance Appendix',
		ref: 'Project reference',
		revision: 'Input revision',
		item: 'Reference',
		count: 'Quantity',
		supply: 'Supply scope',
		purchased: 'Selected equipment',
		pdf: 'Download PDF',
		csv: 'Download bill of materials (CSV)',
		energy: 'Calculation complete',
		solar: 'Solar supplied to load',
		draft: '/cart/',
		inquiry: '/proforma-request/',
	},
	de: {
		home: '/de/',
		title: 'Projektname',
		location: 'Ort oder Standort',
		use: 'Nutzung des Standorts',
		phase: 'Netzanschluss',
		load: 'Ersatzstromlast',
		duration: 'Gewünschte Dauer',
		compare: 'Systeme vergleichen',
		choose: 'Konfiguration übernehmen',
		received: 'Anfrage eingegangen',
		send: 'Anfrage senden',
		add: 'Zum Lösungsentwurf hinzufügen',
		review: 'Prüfen & anfragen',
		viewDraft: 'Lösungsentwurf ansehen',
		previous: 'Vorherigen Vorgang prüfen',
		projectStep: 'Projekt & Richtung',
		strings: 'PV-Strings und Eingänge',
		setStrings: 'PV-Strings planen',
		minimum: 'Niedrigste Auslegungs-Umgebungstemperatur',
		temperatureSource: 'Quelle der Temperaturangabe und Standort',
		input: 'Wechselrichtereingang',
		selectAll: 'Alle zuweisbaren Module auswählen',
		addModules: 'Ausgewählte Module zum String hinzufügen',
		save: 'Projektstand speichern',
		reportDetails: 'Projektbericht',
		appendix: 'Technischer & rechtlicher Anhang',
		ref: 'Projektreferenz',
		revision: 'Eingabeversion',
		item: 'Referenz',
		count: 'Menge',
		supply: 'Lieferumfang',
		purchased: 'Ausgewählte Geräte',
		pdf: 'PDF herunterladen',
		csv: 'Stückliste herunterladen (CSV)',
		energy: 'Berechnung abgeschlossen',
		solar: 'Solarenergie zur Lastversorgung',
		draft: '/de/warenkorb/',
		inquiry: '/de/proforma-anfrage/',
	},
} as const;
type Locale = keyof typeof labels;

async function fileBytes(page: Page, control: Locator) {
	const pending = page.waitForEvent('download');
	await control.click();
	const file = await pending;
	expect(await file.failure()).toBeNull();
	const stream = await file.createReadStream();
	if (!stream) throw new Error('The report download has no readable file');
	const chunks: Buffer[] = [];
	for await (const chunk of stream) chunks.push(Buffer.from(chunk));
	return Buffer.concat(chunks);
}

function projectResponse(page: Page, operation: string) {
	return page.waitForResponse(
		(r) =>
			r.request().method() === 'POST' &&
			new URL(r.url()).pathname.endsWith('/' + operation),
		{ timeout: 120_000 }
	);
}

async function projectSession(
	page: Page,
	session: Response,
	projectId: string
) {
	const sessionData = await session.json();
	const headers: Record<string, string> = {
		'X-Linker-Planner-Nonce': sessionData.nonce,
	};
	const rest = await session.request().headerValue('x-wp-nonce');
	if (rest) headers['X-WP-Nonce'] = rest;
	const root = new URL('.', session.url());
	const post = async (operation: string, body: Record<string, unknown>) => {
		const result = await page.request.post(
			new URL('rpc/' + operation, root).href,
			{ headers, data: { schema_version: 1, ...body } }
		);
		expect(result.status(), operation).toBe(200);
		return result.json();
	};
	const completed = async (id: string) => {
		await expect
			.poll(async () => (await post('runs/read', { run_id: id })).state, {
				timeout: 120000,
			})
			.toBe('succeeded');
		return post('runs/read', { run_id: id });
	};
	const download = async (asset: string) => {
		const reply = await page.request.post(
			new URL('rpc/assets/content', root).href,
			{
				headers,
				data: {
					schema_version: 1,
					project_id: projectId,
					asset_id: asset,
				},
			}
		);
		expect(reply.ok()).toBe(true);
		return reply.body();
	};
	return { post, completed, download };
}
type ProjectSession = Awaited<ReturnType<typeof projectSession>>;

/** A retained independent-AC calculation under the returning visitor's own project. */
async function earlierCalculation(
	api: ProjectSession,
	projectId: string,
	inputContract: string,
	locale: Locale
) {
	const { post, completed, download } = api;
	const current = await post('projects/read', { project_id: projectId });
	const projectNote = '8 kWp roof with battery, Munich, south-facing';
	const selected: Record<string, string> = {};
	for (const [role, powers] of Object.entries({
		gross_load: [2, 2],
		pv_available_ac: [4, 0],
		aux_ac: [0, 0],
	})) {
		const content =
			'time,power\n2024-03-30T23:00:00Z,' +
			powers[0] +
			'\n2024-03-31T00:00:00Z,' +
			powers[1] +
			'\n';
		const asset = await post('profiles/csv', {
			key: randomUUID(),
			project_id: projectId,
			content_base64: Buffer.from(content).toString('base64'),
			mapping: {
				timestamp_column: 'time',
				value_column: 'power',
				measurement: role,
				value_kind: 'interval_average_kw',
				timestamp_role: 'start',
				timezone: 'Europe/Berlin',
				origin: 'synthetic',
				interval_seconds: 3600,
				delimiter: ',',
				decimal: '.',
				end_timestamp_column: null,
				fold_column: null,
				end_fold_column: null,
				offset_rule: 'explicit_offset_precedes_naive_timezone',
				within_interval_assumption: 'constant_mean_no_new_observations',
			},
			source_label: 'Two-hour independent AC test series',
			rights_note: 'Created and licensed for this local test project.',
		});
		selected[role] = asset.id;
	}
	const scenario = JSON.parse(
		readFileSync(
			new URL(
				'../../../apps/planner/tests/fixtures/energy-scenario.json',
				import.meta.url
			),
			'utf8'
		)
	);
	delete scenario.battery_binding;
	scenario.schedule[0].export_policy = 'limited';
	scenario.schedule[0].export_cap_kw = 0;
	const command = {
		key: randomUUID(),
		project_id: projectId,
		expected_revision: current.revision,
		input_contract: inputContract,
		inputs: {
			...current.inputs,
			brief: { ...current.inputs.brief, project_note: projectNote },
			energy_scenario: scenario,
			profile_selections: { schema_version: 1, selected },
		},
	};
	const queued = await post('runs/calculate', command);
	const replay = await post('runs/calculate', command);
	expect(replay.run.id).toBe(queued.run.id);
	const energy = await completed(queued.run.id);
	expect(energy.result).toMatchObject({
		kind: 'single_ac_energy_replay_v1',
		interval_count: 2,
		metrics: { gross_load_kwh: 4 },
	});
	expect(energy.result.metrics.solar_load_kwh).toBeCloseTo(3.62, 7);
	const issue = await post('runs/report', {
		key: randomUUID(),
		project_id: projectId,
		expected_revision: energy.revision,
		options: {
			locale,
			energy_run_id: energy.id,
			pv_run_id: null,
			equipment_run_id: null,
			logo: null,
		},
	});
	const report = await completed(issue.id);
	expect(report.result.report.locale).toBe(locale);
	return {
		energy,
		report,
		projectNote,
		pdf: await download(report.result.prepared_asset.id),
		csv: await download(
			report.result.prepared_attachments.bill_of_materials_csv.id
		),
	};
}

type ReportSection = {
	id: string;
	title: string;
	rows: Array<{ label: string; value: string }>;
	paragraphs: string[];
	table?: { rows: string[][] } | null;
};
const wiringBasis = 'Installer design minimum for the Munich project';
const loadInterval = ['2017-06-19T02:00:00Z', '2017-06-21T08:00:00Z'] as const;

async function addEngineeringInputs(
	api: ProjectSession,
	projectId: string,
	contract: string
) {
	const saved = await api.post('projects/read', { project_id: projectId });
	const inverter = saved.inputs.equipment_selection.inverter_product_id;
	expect(inverter).toBeGreaterThan(0);
	const geometry = JSON.parse(
		readFileSync(
			join(REPO_ROOT, 'fixtures/planning/geometry-flat.json'),
			'utf8'
		)
	);
	const source = geometry.sources[0].id;
	geometry.coordinate_system = {
		...geometry.coordinate_system,
		north_reference: 'true_north',
		north_source_id: source,
		anchor: {
			latitude_deg: 48.1689,
			longitude_deg: 11.5844,
			datum: 'EPSG:4326',
			source_id: source,
		},
	};
	Object.assign(geometry.arrays[0], {
		rows: 4,
		columns: 4,
		excluded_slots: [],
		mount_tilt_deg: 30,
	});
	geometry.module_specs[0].source.note =
		'declared_reference — Customer-provided panel parameters.';
	geometry.module_specs[0].gamma_pdc_per_c = -0.003;
	geometry.module_specs[0].electrical = {
		voc_v: 72,
		vmpp_v: 62.5,
		isc_a: 8.5,
		impp_a: 8,
		max_system_voltage_v: 1000,
		alpha_isc_pct_per_c: 0.04,
		beta_voc_pct_per_c: -0.25,
		cell_technology: 'monocrystalline',
	};
	const {
		equipment_candidate: _previousComparison,
		energy_replay: _previousReplay,
		...inputs
	} = saved.inputs;
	const reference = {
		schema_version: 1,
		model: 'pvgis_5_3_roof_ac_reference_v1',
		radiation_database: 'PVGIS-SARAH3',
		year: 2017,
		pv_technology: 'crystSi',
		mounting_place: 'free',
		system_loss_percent: 14,
		use_terrain_horizon: true,
	};
	const current = await api.post('projects/revise', {
		key: randomUUID(),
		project_id: projectId,
		expected_revision: saved.revision,
		input_contract: contract,
		inputs: {
			...inputs,
			geometry,
			pvgis_reference: reference,
			brief: {
				...inputs.brief,
				site: {
					...inputs.brief.site,
					latitude: 48.1689,
					longitude: 11.5844,
					coordinate_basis: 'user_entered',
					timezone: 'Europe/Berlin',
				},
			},
		},
	});
	const request = await api.post('runs/pvgis-reference', {
		key: randomUUID(),
		project_id: projectId,
		expected_revision: current.revision,
	});
	const pv = await api.completed(request.id);
	expect(pv.project_id).toBe(projectId);
	expect(pv.result.prepared_asset).toMatchObject({
		project_id: projectId,
		purpose: 'pvgis_roof_ac_reference_profile_v1',
	});
	expect(pv.result.profile_summary.energy_kwh).toBeGreaterThan(0);
	expect(Date.parse(pv.result.profile_summary.start_utc)).toBeLessThanOrEqual(
		Date.parse(loadInterval[0])
	);
	expect(
		Date.parse(pv.result.profile_summary.end_utc)
	).toBeGreaterThanOrEqual(Date.parse(loadInterval[1]));
	return { inverter, pv };
}

async function assignRoofModules(
	page: Page,
	locale: Locale,
	title: string,
	projectId: string,
	inverter: number
) {
	const text = labels[locale];
	await resumePlannerProject(page, locale, title, 'roof');
	const workspace = page.locator('[data-linker-planner]');
	const strings = workspace
		.locator('details')
		.filter({
			has: page
				.locator('summary')
				.filter({ hasText: new RegExp('^' + text.strings + '$') }),
		})
		.last();
	await strings.locator(':scope > summary').click();
	await strings
		.getByRole('button', { name: text.setStrings, exact: true })
		.click();
	await strings.getByLabel(text.minimum).fill('-10');
	await strings
		.getByLabel(text.temperatureSource, { exact: true })
		.fill(wiringBasis);
	await strings.getByLabel('MPPT', { exact: true }).fill('1');
	await strings.getByLabel(text.input, { exact: true }).fill('1');
	const available = strings
		.locator('details')
		.filter({ has: page.getByText(text.selectAll, { exact: true }) })
		.first();
	await available.locator(':scope > summary').click();
	await available
		.getByRole('button')
		.filter({ hasText: text.selectAll })
		.click();
	await strings
		.getByRole('button', { name: text.addModules, exact: true })
		.click();
	const saved = page.waitForResponse((r) => {
		if (!new URL(r.url()).pathname.endsWith('/projects/revise'))
			return false;
		const payload = r.request().postDataJSON();
		return (
			payload.project_id === projectId &&
			payload.inputs?.pv_string_plan?.strings?.[0]?.module_ids?.length ===
				16
		);
	});
	await workspace
		.getByRole('button', { name: text.save, exact: true })
		.click();
	const response = await saved;
	expect(response.ok()).toBe(true);
	const wired = await response.json();
	const plan = wired.inputs.pv_string_plan;
	expect(plan).toMatchObject({
		inverter_product_id: inverter,
		minimum_ambient_c: -10,
		temperature_source: wiringBasis,
		strings: [{ mppt: 1, input: 1 }],
	});
	expect(new Set(plan.strings[0].module_ids).size).toBe(16);
	return wired;
}

async function measuredEnergy(
	api: ProjectSession,
	projectId: string,
	contract: string,
	wired: Awaited<ReturnType<typeof assignRoofModules>>,
	pvAsset: string
) {
	const csv = readFileSync(
		join(
			REPO_ROOT,
			'tests/e2e/fixtures/cossmic-konstanz-load-2017-06-19.csv'
		)
	);
	const load = await api.post('profiles/csv', {
		key: randomUUID(),
		project_id: projectId,
		content_base64: csv.toString('base64'),
		mapping: {
			timestamp_column: 'Time',
			value_column: 'Load',
			measurement: 'gross_load',
			value_kind: 'interval_energy_kwh',
			timestamp_role: 'start',
			timezone: 'UTC',
			origin: 'measured',
			interval_seconds: 3600,
			delimiter: ';',
			decimal: '.',
			end_timestamp_column: null,
			fold_column: null,
			end_fold_column: null,
			offset_rule: 'explicit_offset_precedes_naive_timezone',
			within_interval_assumption: 'constant_mean_no_new_observations',
		},
		source_label:
			'CoSSMic Konstanz household 6 measured comparison profile',
		rights_note:
			'Open Power System Data Household Data release 2020-04-15, CC BY 4.0.',
	});
	expect(load).toMatchObject({
		project_id: projectId,
		metadata: {
			csv_mapping: { timezone: 'UTC', origin: 'measured' },
			interpretation: { interval_count: 54, measurement: 'gross_load' },
		},
	});

	const { energy_replay: _previousReplay, ...inputs } = wired.inputs;
	const scenario = {
		...inputs.energy_scenario,
		aux_ac_kw: 0,
		source_note:
			'Reference storage with no external auxiliary load. Measured comparison household in Konstanz.',
		schedule: [
			{
				...inputs.energy_scenario.schedule[0],
				start_utc: loadInterval[0],
				end_utc: loadInterval[1],
			},
		],
	};
	const selected = { gross_load: load.id, pv_available_ac: pvAsset };
	const accepted = await api.post('runs/calculate', {
		key: randomUUID(),
		project_id: projectId,
		expected_revision: wired.revision,
		input_contract: contract,
		inputs: {
			...inputs,
			energy_scenario: scenario,
			profile_selections: { schema_version: 1, selected },
		},
	});
	const energy = await api.completed(accepted.run.id);
	expect(energy).toMatchObject({
		project_id: projectId,
		result: { kind: 'single_ac_energy_replay_v1' },
	});
	expect(energy.result.metrics.gross_load_kwh).toBeCloseTo(87.638, 5);
	expect(energy.result.metrics.solar_load_kwh).toBeGreaterThan(0);
	const frozen = await api.post('runs/inputs', {
		project_id: projectId,
		run_id: energy.id,
	});
	expect(frozen.inputs.energy_replay).toMatchObject({
		gross_load_asset_id: load.id,
		pv_available_asset_id: pvAsset,
		aux_ac_kw: 0,
	});
	expect(frozen.inputs.energy_replay.schedule).toHaveLength(1);
	const period = frozen.inputs.energy_replay.schedule[0];
	expect([Date.parse(period.start_utc), Date.parse(period.end_utc)]).toEqual(
		loadInterval.map((instant) => Date.parse(instant))
	);
	return { energy, load };
}

async function reviewedEngineeringReport(
	page: Page,
	api: ProjectSession,
	projectId: string,
	title: string,
	locale: Locale
) {
	const text = labels[locale];
	const navigation = await resumePlannerProject(page, locale, title);
	const attempts: Array<{
		command: Record<string, unknown>;
		status: number;
		run: { id: string; revision: number };
	}> = [];
	const lost = page.waitForEvent('requestfailed', {
		predicate: (r) =>
			new URL(r.url()).pathname.endsWith('/rpc/runs/check-equipment'),
		timeout: 120000,
	});
	await page.route(
		'**/rpc/runs/check-equipment',
		async (route) => {
			const reply = await route.fetch();
			const body = await reply.json();
			attempts.push({
				command: route.request().postDataJSON(),
				status: reply.status(),
				run: body.run,
			});
			await route.abort('failed');
		},
		{ times: 1 }
	);
	await navigation
		.getByRole('button', { name: new RegExp(text.review) })
		.click();
	await lost;
	expect(attempts).toHaveLength(1);
	const original = attempts[0]!;
	expect(original.status).toBe(200);
	expect(original.command.key).toEqual(expect.any(String));
	expect(original.run.id).toMatch(/^[a-f0-9]{32}$/);
	await navigation
		.getByRole('button', { name: text.projectStep, exact: true })
		.click();
	await expect(page).toHaveURL(/#sc-project$/);
	await page.reload({ waitUntil: 'domcontentloaded' });
	const retry = projectResponse(page, 'runs/check-equipment');
	const generated = projectResponse(page, 'runs/report');
	const form = reportedInquiryForm(page);
	await page
		.getByRole('button', { name: text.previous, exact: true })
		.click();
	const replay = await retry;
	expect(replay.ok()).toBe(true);
	expect(replay.request().postDataJSON()).toEqual(original.command);
	const recovered = await replay.json();
	expect(recovered.run).toMatchObject({
		id: original.run.id,
		project_id: projectId,
		revision: original.run.revision,
	});
	const equipment = await api.completed(original.run.id);
	const history = await api.post('projects/runs', {
		project_id: projectId,
		page_size: 100,
	});
	expect(
		history.items
			.filter(
				(r: { task_kind: string; revision: number }) =>
					r.task_kind ===
						equipment.manifest.context.parameters.kind &&
					r.revision === equipment.revision
			)
			.map((r: { id: string }) => r.id)
	).toEqual([equipment.id]);
	const issued = await generated;
	expect(issued.ok()).toBe(true);
	const queued = await issued.json();
	const report = await api.completed(queued.id);
	const prepared = await form;
	expect(prepared.ok()).toBe(true);
	const binding = prepared.request().postDataJSON();
	expect(binding).toMatchObject({
		project_id: projectId,
		revision: report.revision,
		report_run_id: report.id,
	});
	return {
		equipment,
		report,
		binding,
		options: issued.request().postDataJSON().options,
	};
}

function checkPurchasedCsv(
	csv: Buffer,
	sections: ReportSection[],
	projectId: string,
	revision: number,
	locale: Locale,
	reviewed: Array<{ sku: string; quantity: number }>
) {
	const words = labels[locale];
	const rows: Array<Record<string, string>> = JSON.parse(
		execFileSync(
			'python3',
			[
				'-c',
				'import csv,io,json,sys; print(json.dumps(list(csv.DictReader(io.TextIOWrapper(sys.stdin.buffer,encoding="utf-8-sig",newline="")))))',
			],
			{ input: csv, encoding: 'utf8' }
		)
	);
	expect(rows.length).toBeGreaterThan(0);
	for (const row of rows) {
		expect(row[words.ref]).toBe(projectId);
		expect(row[words.revision]).toBe(String(revision));
	}
	const compare = (a: { sku: string }, b: { sku: string }) =>
		a.sku.localeCompare(b.sku);
	const expected = sections
		.find((section) => section.id === 'bom')!
		.table!.rows.filter(
			(row) => row[3]!.split(' · ')[0] === words.purchased
		)
		.map(([quantity, , sku]) => {
			const count = (
				locale === 'de' ? /^(\d+) St\.$/ : /^(\d+) pcs?$/
			).exec(quantity!);
			expect(count).not.toBeNull();
			return { sku: sku!, quantity: Number(count![1]) };
		})
		.sort(compare);
	expect(expected).toEqual(
		reviewed.map(({ sku, quantity }) => ({ sku, quantity })).sort(compare)
	);
	const purchased = rows
		.filter((row) => row[words.supply]!.split(' · ')[0] === words.purchased)
		.map((row) => ({
			sku: row[words.item]!,
			quantity: Number(row[words.count]),
		}))
		.sort(compare);
	expect(purchased).toEqual(expected);
}

for (const locale of ['en', 'de'] as const) {
	test(`${locale}: the full planner chain: report, transfer and the Woo solution draft`, async ({
		page,
		context,
	}) => {
		test.setTimeout(540000);
		const text = labels[locale];
		const base = instance().url;
		const restore = isolateMailBudgets();
		const title = 'Report chain ' + randomUUID();
		const email = 'e2e-known-' + randomUUID() + '@example.test';
		try {
			await seedConsentCookies(context);
			await page.goto(base + text.home, {
				waitUntil: 'domcontentloaded',
			});
			const session = page.waitForResponse(
				async (r) =>
					new URL(r.url()).pathname.endsWith('/bootstrap') &&
					r.ok() &&
					(await r.json()).cookie_confirmed === true
			);
			const intake = await launchHomepageConfigurator(page, locale);
			await intake.getByLabel(text.title).fill(title);
			await intake.locator('[name=country]').selectOption('DE');
			await intake
				.getByLabel(text.location)
				.fill('80538 München, Triftstraße 5');
			await intake
				.locator('[name=system_scope]')
				.selectOption('new_pv_storage');
			await intake.getByLabel(text.use).selectOption('residential');
			await intake
				.locator('[name=project_purpose]')
				.selectOption('backup');
			await intake
				.getByRole('combobox', { name: text.phase, exact: true })
				.selectOption('3');
			await intake.locator('[name=pv_dc_kw]').fill('8');
			await intake.getByLabel(text.load).fill('3');
			await intake.getByLabel(text.duration).fill('2');
			const search = projectResponse(page, 'runs/find-equipment');
			await intake
				.getByRole('button', { name: text.compare, exact: true })
				.click();
			await expect(page).toHaveURL(/[?&]project=[a-f0-9]{32}/);
			const projectUrl = new URL(page.url());
			const projectId = projectUrl.searchParams.get('project')!;
			const searchReply = await search;
			expect(searchReply.ok()).toBe(true);
			const choose = page
				.getByRole('button', { name: text.choose, exact: true })
				.first();
			await expect(choose).toBeEnabled({ timeout: 120000 });
			const api = await projectSession(page, await session, projectId);
			const contract = searchReply
				.request()
				.postDataJSON().input_contract;
			const earlier = await earlierCalculation(
				api,
				projectId,
				contract,
				locale
			);

			const energyUrl = new URL(projectUrl);
			energyUrl.searchParams.set('run', earlier.energy.id);
			energyUrl.hash = 'sc-energy';
			await page.goto(energyUrl.href, { waitUntil: 'domcontentloaded' });
			const result = page.locator('.sc-run-result');
			await expect(
				result.getByRole('heading', { name: text.energy, exact: true })
			).toBeVisible();
			const energyLabel = result
				.locator('dt')
				.filter({ hasText: text.solar })
				.locator('..')
				.getByRole('definition');
			await expect(energyLabel).toContainText(
				locale === 'de' ? '3,62' : '3.62'
			);

			await page.goto(base + text.home, {
				waitUntil: 'domcontentloaded',
			});
			await compareSavedFromHome(page, locale, projectId);
			await expect(choose).toBeEnabled({ timeout: 120000 });
			const adopted = reportedInquiryForm(page);
			await choose.click();
			expect((await adopted).ok()).toBe(true);
			const { inverter, pv } = await addEngineeringInputs(
				api,
				projectId,
				contract
			);
			const wired = await assignRoofModules(
				page,
				locale,
				title,
				projectId,
				inverter
			);
			const { energy, load } = await measuredEnergy(
				api,
				projectId,
				contract,
				wired,
				pv.result.prepared_asset.id
			);
			const { equipment, report, binding, options } =
				await reviewedEngineeringReport(
					page,
					api,
					projectId,
					title,
					locale
				);
			expect(options).toMatchObject({
				energy_run_id: energy.id,
				pv_run_id: pv.id,
				equipment_run_id: equipment.id,
			});
			expect(
				report.result.source_runs
					.map((run: { run_id: string }) => run.run_id)
					.sort()
			).toEqual([energy.id, pv.id, equipment.id].sort());
			expect(binding.revision).toBeGreaterThan(earlier.report.revision);
			expect(binding.report_run_id).not.toBe(earlier.report.id);
			const assessment = equipment.result.assessment;
			const model = assessment.selected_products.find(
				(part: { product_id: number }) => part.product_id === inverter
			).model;
			expect(assessment.pv_electrical).toMatchObject({
				minimum_ambient_c: -10,
				temperature_source: wiringBasis,
				strings: [{ mppt: 1, input: 1, module_count: 16 }],
			});
			expect(assessment.checks).toEqual(
				expect.arrayContaining([
					expect.objectContaining({
						reason: 'physical_input_map_requires_evidence',
						status: 'unresolved',
					}),
					expect.objectContaining({ status: 'violated' }),
				])
			);
			const pvManifest = JSON.parse(
				(await api.download(pv.result.prepared_asset.id)).toString(
					'utf8'
				)
			);
			expect(pvManifest.arrays).toHaveLength(1);
			const capture = pvManifest.arrays[0].source_document.capture;
			expect(capture).toMatchObject({
				capture_basis: 'official_jrc_https_get_original_v1',
				source_identifiers: {
					provider: 'EC_JRC_PVGIS',
					api_version: '5.3',
				},
			});
			await test.info().attach('engineering-sources.json', {
				contentType: 'application/json',
				body: JSON.stringify(
					{
						project_id: projectId,
						locale,
						site_timezone: 'Europe/Berlin',
						measured_load: {
							asset: load.id,
							source: load.metadata.provenance,
							timezone: load.metadata.csv_mapping.timezone,
							interval: load.metadata.interpretation,
						},
						pv: {
							run: pv.id,
							project_id: pv.project_id,
							revision: pv.revision,
							asset: pv.result.prepared_asset.id,
							summary: pv.result.profile_summary,
							official_url: capture.requested_url,
							capture_basis: capture.capture_basis,
						},
						energy: {
							run: energy.id,
							project_id: energy.project_id,
							revision: energy.revision,
							period_utc: loadInterval,
							interval_count: energy.result.interval_count,
							load_kwh: energy.result.metrics.gross_load_kwh,
							solar_to_load_kwh:
								energy.result.metrics.solar_load_kwh,
						},
						equipment: {
							run: equipment.id,
							project_id: equipment.project_id,
							revision: equipment.revision,
							inverter,
							wiring: wired.inputs.pv_string_plan,
						},
						report: {
							id: report.id,
							revision: report.revision,
							pdf: report.result.prepared_asset.id,
							csv: report.result.prepared_attachments
								.bill_of_materials_csv.id,
							sources: options,
						},
					},
					null,
					2
				),
			});
			const sections = report.result.report.sections as ReportSection[];
			const wiring = sections.find((s) => s.id === 'pv-strings')!;
			expect(wiring.table!.rows[0]!.slice(0, 4)).toEqual([
				'1',
				'1',
				'1',
				'16',
			]);
			const outstanding =
				locale === 'de'
					? 'Die Eingangsnummer bezeichnet den geplanten Anschluss. Ein belegter Anschlussplan des Herstellers ist noch erforderlich.'
					: 'The input number identifies the proposed connection. A cited manufacturer connector map is still required.';
			const detail = page
				.locator('details.sc-review-details')
				.filter({
					has: page.locator('summary').filter({
						hasText: new RegExp('^' + text.reportDetails + '$'),
					}),
				})
				.first();
			await detail.locator(':scope > summary').click();
			const appendix = detail
				.locator('details')
				.filter({
					has: page
						.locator('summary')
						.filter({ hasText: text.appendix }),
				})
				.last();
			await appendix.locator(':scope > summary').click();
			const wireSection = detail
				.locator('section')
				.filter({
					has: page.getByRole('heading', {
						name: wiring.title,
						exact: true,
					}),
				})
				.last();
			const visibleRows = await wireSection
				.locator('tbody tr')
				.evaluateAll((rows) =>
					rows.map((row) =>
						Array.from(row.querySelectorAll('td'), (cell) =>
							cell.textContent?.trim()
						)
					)
				);
			expect(visibleRows).toEqual(wiring.table!.rows);
			await expect(wireSection).toContainText(wiringBasis);
			await expect(detail).toContainText(model);
			await expect(detail).toContainText(outstanding);
			for (const id of [pv.id, energy.id, equipment.id])
				await expect(detail).toContainText(id);

			const historyUrl = new URL(projectUrl);
			historyUrl.searchParams.set('energy_view', 'reports');
			historyUrl.searchParams.set('run', earlier.report.id);
			historyUrl.hash = 'sc-review';
			const previous = await context.newPage();
			try {
				await previous.goto(historyUrl.href, {
					waitUntil: 'domcontentloaded',
				});
				const history = previous.locator('.sc-report-history');
				await expect(
					history.getByRole('heading', {
						name: earlier.report.result.report.title,
						exact: true,
					})
				).toBeVisible();
				const pdf = await fileBytes(
					previous,
					history.getByRole('button', { name: text.pdf, exact: true })
				);
				const csv = await fileBytes(
					previous,
					history.getByRole('button', { name: text.csv, exact: true })
				);
				expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');
				expect(pdf.equals(earlier.pdf)).toBe(true);
				expect(csv.equals(earlier.csv)).toBe(true);
			} finally {
				await previous.close();
			}

			const reviewed = await draftLines(
				page.locator('.linker-inquiry-draft').filter({ visible: true })
			);
			expect(reviewed.length).toBeGreaterThan(0);
			const sourceValues = [pv.id, energy.id, equipment.id];
			const solarSection = sections.find(
				(s) => s.id === 'pvgis-roof-reference-0'
			)!;
			const energySection = sections.find((s) => s.id === 'energy')!;
			for (const [section, key, wanted] of [
				[
					solarSection,
					locale === 'de'
						? 'Modellierte AC-Erzeugung'
						: 'Modelled AC generation',
					pv.result.profile_summary.energy_kwh,
				],
				[
					energySection,
					locale === 'de'
						? 'Simulierter Strombedarf'
						: 'Simulated load demand',
					energy.result.metrics.gross_load_kwh,
				],
			] as const) {
				const row = section.rows.find((r) => r.label === key)!;
				expect(row.value).toMatch(/ kWh$/);
				const digits = row.value.replace(/ kWh$/, '');
				const numeric = Number(
					locale === 'de'
						? digits.replaceAll('.', '').replace(',', '.')
						: digits.replaceAll(',', '')
				);
				expect(numeric).toBeCloseTo(wanted, 2);
				const block = detail
					.locator('section')
					.filter({
						has: page.getByRole('heading', {
							name: section.title,
							exact: true,
						}),
					})
					.last();
				await expect(block).toBeVisible();
				await expect(block).toContainText(row.value);
				sourceValues.push(section.title, row.value);
			}
			const exports = page.locator('.sc-export-strip');
			const currentPdf = await fileBytes(
				page,
				exports.getByRole('button', { name: text.pdf, exact: true })
			);
			expect(
				currentPdf.equals(
					await api.download(report.result.prepared_asset.id)
				)
			).toBe(true);
			const pdfText = execFileSync('pdftotext', ['-layout', '-', '-'], {
				input: currentPdf,
				encoding: 'utf8',
			});
			const reading = pdfText.replace(/\s+/g, ' ');
			for (const value of [
				earlier.projectNote,
				model,
				wiring.title,
				wiringBasis,
				outstanding,
				...sourceValues,
			])
				expect(reading).toContain(value);
			expect(reading).toContain(wiring.table!.rows[0]!.join(' '));
			const materials = await fileBytes(
				page,
				exports.getByRole('button', { name: text.csv, exact: true })
			);
			expect(
				materials.equals(
					await api.download(
						report.result.prepared_attachments.bill_of_materials_csv
							.id
					)
				)
			).toBe(true);
			checkPurchasedCsv(
				materials,
				sections,
				projectId,
				report.revision,
				locale,
				reviewed
			);
			const apply = projectResponse(page, 'draft/apply');
			await page
				.getByRole('button', { name: text.add, exact: true })
				.click();
			const transferred = await apply;
			expect(transferred.ok()).toBe(true);
			expect(transferred.request().postDataJSON()).toMatchObject({
				project_id: projectId,
				report_run_id: binding.report_run_id,
				expected_revision: binding.revision,
			});
			const viewDraft = page
				.locator('.sc-draft-operation')
				.getByRole('link', { name: text.viewDraft, exact: true });
			await expect(viewDraft).toBeVisible();
			expect(
				new URL((await viewDraft.getAttribute('href'))!, page.url())
					.href
			).toBe(base + text.draft);
			await viewDraft.click();
			await expect(page).toHaveURL(base + text.draft);
			const cart = await context.request.get(
				base + '/wp-json/wc/store/v1/cart'
			);
			expect(cart.ok()).toBe(true);
			expectReviewedProducts(
				reviewed,
				(await cart.json()).items.map(
					(item: {
						name: string;
						sku: string;
						quantity: number;
					}) => ({
						label: item.name,
						sku: item.sku,
						quantity: item.quantity,
					})
				)
			);
			await page
				.getByRole('link', { name: text.send, exact: true })
				.click();
			await expect(page).toHaveURL(new RegExp(text.inquiry));
			const form = page.locator('form.linker-inquiry-form');
			await form.locator('[name=name]').fill('Report chain installer');
			await form.locator('[name=email]').fill(email);
			const message = 'Please quote the equipment in my saved report.';
			await form
				.locator('[name=message]')
				.pressSequentially(message, { delay: 35 });
			await form.locator('[name=consent]').check();
			const noteRevision = form.locator(
				'input[name^="linker_project_note_revisions"]'
			);
			await expect(
				form.locator('.linker-inquiry-project-note')
			).toContainText(earlier.projectNote);
			await expect(
				form.locator('[name=linker_include_project_notes]')
			).toBeChecked();
			await expect(noteRevision).toHaveCount(1);
			const confirmedRevision = await noteRevision.inputValue();
			await noteRevision.evaluate((node) => {
				(node as HTMLInputElement).value = 'deadbeefdeadbeef';
			});
			await waitForTurnstile(form);
			await form
				.getByRole('button', { name: text.send, exact: true })
				.click();
			await expect(
				page.getByText(
					/The project notes have changed|Die Projektnotizen haben sich geändert/
				)
			).toBeVisible();
			await expect(form.locator('[name=message]')).toHaveValue(message);
			await expect(form.locator('[name=name]')).toHaveValue(
				'Report chain installer'
			);
			await expect(noteRevision).toHaveValue(confirmedRevision);
			await waitForTurnstile(form);
			await form
				.getByRole('button', { name: text.send, exact: true })
				.click();
			await expect(
				page.getByRole('heading', { name: text.received, exact: true })
			).toBeVisible({ timeout: 90000 });
			await expect(page.locator('body')).toContainText(message);
			await expect(page.locator('body')).not.toContainText(
				/conversation summary|gesprächszusammenfassung/i
			);
			const order = JSON.parse(
				wp([
					'eval',
					String.raw`
				$orders = wc_get_orders( array( 'billing_email' => '${email}', 'limit' => 2 ) );
				if ( count( $orders ) !== 1 ) { throw new RuntimeException( 'Expected one inquiry' ); }
				$order = $orders[0];
				$lines = array();
				foreach ( $order->get_items() as $line ) {
					$lines[] = array( 'sku' => $line->get_product()->get_sku(), 'label' => $line->get_name(), 'quantity' => $line->get_quantity() );
				}
				$contexts = \Linker\Commerce\Planning\Context::stored( $order );
				$project = count( $contexts ) === 1 ? reset( $contexts ) : array();
				echo wp_json_encode( array(
					'lines' => $lines,
					'status' => $order->get_status(),
					'reference' => $project['reference'] ?? null,
					'products' => array_keys( $project['included_items'] ?? array() ),
					'notes' => array_values( \Linker\Commerce\Planning\Context::stored_notes( $order ) ),
				) );
			`,
				])
			);
			expect(order).toMatchObject({
				status: 'inquiry-received',
				notes: [
					{
						project_id: projectId,
						title,
						revision: binding.revision,
						text: earlier.projectNote,
					},
				],
				reference: {
					project_id: projectId,
					report_run_id: binding.report_run_id,
					revision: binding.revision,
				},
			});
			expectReviewedProducts(reviewed, order.lines);
			await page.goto(base + text.inquiry, {
				waitUntil: 'domcontentloaded',
			});
			await expect(form).toBeVisible();
			await expect(noteRevision).toHaveCount(0);
			const reopened = page
				.waitForResponse(
					(response) =>
						new URL(response.url()).pathname.endsWith(
							'/projects/read'
						) &&
						response.request().postDataJSON()?.project_id ===
							projectId
				)
				.then((response) => {
					expect(response.ok()).toBe(true);
					return response.json();
				});
			const navigation = await resumePlannerProject(page, locale, title);
			const project = await reopened;
			expect(project.inputs.equipment_setup.pv_dc_kw).toBe(8);
			expect(order.products).toContain(
				project.inputs.equipment_selection.inverter_product_id
			);
			await navigation
				.getByRole('button', { name: new RegExp(text.review) })
				.click();
			await expect(
				page.getByRole('button', { name: text.pdf, exact: true })
			).toBeEnabled();
		} finally {
			try {
				fixture('cleanup', email);
			} finally {
				restore();
			}
		}
	});
}
