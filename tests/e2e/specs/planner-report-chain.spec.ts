import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import {
	expect,
	test,
	type Locator,
	type Page,
	type Response,
} from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import {
	compareSavedFromHome,
	draftLines,
	expectReviewedProducts,
	launchHomepageConfigurator,
	reportedInquiryForm,
	useGuestInquiryVerification,
} from '../lib/home-configurator';
import { instance, isolateMailBudgets, wp } from '../lib/instance';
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

/** A returning visitor's independent-AC result, created by the released planner contract in their own session. */
async function earlierCalculation(
	page: Page,
	session: Response,
	projectId: string,
	inputContract: string,
	locale: Locale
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
	const completed = async (id: string) => {
		await expect
			.poll(async () => (await post('runs/read', { run_id: id })).state, {
				timeout: 120000,
			})
			.toBe('succeeded');
		return post('runs/read', { run_id: id });
	};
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

for (const locale of ['en', 'de'] as const) {
	test(`${locale}: the full planner chain: report, transfer and the Woo solution draft`, async ({
		page,
		context,
	}) => {
		test.setTimeout(360000);
		const text = labels[locale];
		const base = instance().url;
		const restore = isolateMailBudgets();
		const title = 'Report chain ' + randomUUID();
		const email = 'e2e-report-chain-' + randomUUID() + '@example.test';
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
			const earlier = await earlierCalculation(
				page,
				await session,
				projectId,
				searchReply.request().postDataJSON().input_contract,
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
			const generated = projectResponse(page, 'runs/report');
			const formReady = reportedInquiryForm(page);
			await choose.click();
			const [currentReport, formReply] = await Promise.all([
				generated,
				formReady,
			]);
			expect(currentReport.ok()).toBe(true);
			const binding = formReply.request().postDataJSON();
			expect(binding).toMatchObject({
				project_id: projectId,
				revision: currentReport.request().postDataJSON()
					.expected_revision,
			});
			expect(binding.revision).toBeGreaterThan(earlier.report.revision);
			expect(binding.report_run_id).not.toBe(earlier.report.id);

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
			const exports = page.locator('.sc-export-strip');
			const currentPdf = await fileBytes(
				page,
				exports.getByRole('button', { name: text.pdf, exact: true })
			);
			const pdfText = execFileSync('pdftotext', ['-layout', '-', '-'], {
				input: currentPdf,
				encoding: 'utf8',
			});
			expect(pdfText.replace(/\s+/g, ' ')).toContain(earlier.projectNote);
			const materials = await fileBytes(
				page,
				exports.getByRole('button', { name: text.csv, exact: true })
			);
			for (const line of reviewed)
				expect(materials.toString('utf8')).toContain(line.sku);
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
			await page.goto(base + text.draft, {
				waitUntil: 'domcontentloaded',
			});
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
			restore();
		}
	});
}
