import { join } from 'node:path';
import {
	expect,
	type Locator,
	type Page,
	type Response,
} from '@playwright/test';
import {
	ownedPlannerTest as test,
	plannerProjectSession,
	savedPlannerRevision,
	startSolarProject,
	type SiteLanguage,
} from '../lib/configurator-site';
import { seedConsentCookies } from '../lib/consent';
import { REPO_ROOT } from '../lib/instance';

const address = '80538 München, Triftstraße 5';
const provider = 'geoservices.bayern.de';
const credit = 'Bayerische Vermessungsverwaltung';
const licence = 'https://creativecommons.org/licenses/by/4.0/';
const ownerSource = 'Owner-provided tape measurement of both roof edges';

const labels = {
	en: {
		dimensions: [
			'Width',
			'Depth',
			'Pitch',
			'Azimuth',
			'Relative roof height',
			'Origin east / U',
			'Origin north / V',
		],
		source: 'Drawing source',
		anchor: 'Confirm site coordinates as map origin and use true north',
		rectangular: 'Add rectangular roof',
		map: 'Aerial map',
		show: 'Show aerial map',
		hide: 'Hide aerial map',
		zoomOut: 'Zoom out',
		importRoof: 'Import roof geometry',
		next: 'Continue',
		prepare: 'Prepare roof preview',
		attach: 'Add roof to current design',
		draw: 'Draw polygon',
		finish: 'Finish outline',
		select: 'Select plane',
		geometry: 'Geometry',
		modules: 'Modules',
		rows: 'Rows',
		columns: 'Columns',
		gap: 'Module gap',
		placed: 'placed modules',
		obstacleTool: 'Obstacle',
		height: 'Obstacle height above roof',
		plan: 'Plan view',
		controls: 'Plan view controls',
		scene: '3D view',
		sceneImage: 'Roof design',
		planImage: 'Editable roof plan',
		area: 'Roof area',
		failed: 'could not be fully displayed',
		retry: 'Retry loading map',
		attribution: 'Map attribution',
	},
	de: {
		dimensions: [
			'Breite',
			'Tiefe',
			'Dachneigung',
			'Azimut',
			'Relative Dachhöhe',
			'Ursprung in Ostrichtung (U)',
			'Ursprung in Nordrichtung (V)',
		],
		source: 'Grundlage der Zeichnung',
		anchor: 'Standortkoordinaten als Kartenursprung und geografisch Nord als Bezug übernehmen',
		rectangular: 'Rechteckige Dachfläche hinzufügen',
		map: 'Luftbildkarte',
		show: 'Luftbildkarte anzeigen',
		hide: 'Luftbildkarte ausblenden',
		zoomOut: 'Verkleinern',
		importRoof: 'Dachgeometrie importieren',
		next: 'Weiter',
		prepare: 'Dachvorschau vorbereiten',
		attach: 'Dachfläche in den Entwurf übernehmen',
		draw: 'Polygon',
		finish: 'Umriss abschließen',
		select: 'Auswahl',
		geometry: 'Geometrie',
		modules: 'Module',
		rows: 'Reihen',
		columns: 'Spalten',
		gap: 'Modulabstand',
		placed: 'platzierte Module',
		obstacleTool: 'Hindernis',
		height: 'Höhe des Hindernisses über der Dachfläche',
		plan: 'Draufsicht',
		controls: 'Bedienelemente der Draufsicht',
		scene: '3D-Ansicht',
		sceneImage: 'Dachplanung',
		planImage: 'Bearbeitbarer Dachplan',
		area: 'Dachfläche',
		failed: 'konnte nicht vollständig angezeigt werden',
		retry: 'Karte erneut laden',
		attribution: 'Quellenangaben zur Karte',
	},
} as const;
type Words = (typeof labels)[SiteLanguage];
type Point = readonly [number, number];

function button(owner: Locator, name: string) {
	return owner.getByRole('button', { name, exact: true });
}
function isOfficialTile(response: Response) {
	return (
		new URL(response.url()).hostname === provider &&
		response.ok() &&
		/^image\//.test(response.headers()['content-type'] ?? '')
	);
}
function geometryWrite(
	page: Page,
	field: 'roofs' | 'arrays' | 'obstacles',
	count: number
) {
	return page.waitForResponse(
		(reply) =>
			new URL(reply.url()).pathname.endsWith('/projects/revise') &&
			reply.request().postDataJSON()?.inputs?.geometry?.[field]
				?.length === count
	);
}
async function savedGeometry(page: Page, response: Response) {
	return (await savedPlannerRevision(page, response)).inputs.geometry;
}
async function pointOn(surface: Locator, [x, y]: Point) {
	await surface.scrollIntoViewIfNeeded();
	const box = await surface.boundingBox();
	if (!box) throw new Error('The drawing surface has no visible bounds');
	return { x: Math.round(box.width * x), y: Math.round(box.height * y) };
}

const rectangle: Point[] = [
	[0.35, 0.38],
	[0.65, 0.38],
	[0.65, 0.68],
	[0.35, 0.68],
];

async function startMeasuredRoof(page: Page, lang: SiteLanguage) {
	const text = labels[lang];
	const editor = await startSolarProject(page, lang, address);
	const coordinates = editor
		.locator('details')
		.filter({ has: page.locator('input[name="latitude"]') });
	await coordinates.locator('summary').click();
	await coordinates
		.locator('input[name="latitude"]')
		.fill(lang === 'de' ? '48,1689' : '48.1689');
	await coordinates
		.locator('input[name="longitude"]')
		.fill(lang === 'de' ? '11,5844' : '11.5844');
	await coordinates.locator('input[name="longitude"]').blur();
	const measured = editor.locator('details').filter({
		has: page.getByRole('button', {
			name: text.rectangular,
			exact: true,
		}),
	});
	const values = ['10', '6', '30', '180', '5', '0', '0'];
	for (const [i, label] of text.dimensions.entries()) {
		await measured.getByLabel(label).fill(values[i]!);
	}
	await measured.getByLabel(text.source).fill(ownerSource);
	const permission = measured.getByRole('checkbox');
	await permission.check();
	await expect(permission).toBeChecked();
	// The shared text-field background used to hide the white check mark.
	await expect(permission).toHaveCSS('appearance', 'auto');
	await button(measured, text.anchor).click();
	const firstWrite = geometryWrite(page, 'roofs', 1);
	await button(measured, text.rectangular).click();
	const geometry = await savedGeometry(page, await firstWrite);
	expect(geometry.coordinate_system).toMatchObject({
		north_reference: 'true_north',
		anchor: {
			latitude_deg: 48.1689,
			longitude_deg: 11.5844,
			datum: 'EPSG:4326',
		},
	});
	expect(geometry.roofs[0].boundary_uv).toEqual([
		[0, 0],
		[10, 0],
		[10, 6],
		[0, 6],
	]);
	expect(geometry.sources).toEqual(
		expect.arrayContaining([
			expect.objectContaining({
				note: ownerSource,
				rights_basis: 'user_attestation',
			}),
		])
	);
	await button(editor, text.map).click();
	const map = editor.locator('[data-map-status]');
	await expect(button(map, text.show)).toBeVisible();
	return { editor, map, geometry };
}
async function allowAerial(page: Page, map: Locator, text: Words) {
	const image = page.waitForResponse(isOfficialTile, { timeout: 60_000 });
	await button(map, text.show).click();
	const tile = await image;
	const png = await tile.body();
	expect(png.subarray(1, 4).toString()).toBe('PNG');
	expect([png.readUInt32BE(16), png.readUInt32BE(20)]).toEqual([256, 256]);
	await expect(map).toHaveAttribute('data-map-status', 'ready');
	await expect(map).toContainText(credit);
	await expect(
		map.getByRole('link', { name: text.attribution, exact: true })
	).toHaveAttribute('href', licence);
	await test.info().attach('bayern-aerial-tile.png', {
		body: png,
		contentType: 'image/png',
	});
	await test.info().attach('bayern-aerial-source.json', {
		body: JSON.stringify({
			project: new URL(page.url()).searchParams.get('project'),
			url: tile.url(),
			status: tile.status(),
			bytes: png.length,
			credit,
			licence,
		}),
		contentType: 'application/json',
	});
}
async function collect(editor: Locator, map: Locator, text: Words) {
	await button(editor, text.draw).click();
	await expect(map.locator('.sc-map-surface')).toHaveAttribute(
		'data-collecting',
		'true',
		{ timeout: 60_000 }
	);
	return map.locator('.maplibregl-canvas');
}
async function reopen(page: Page, hash: string) {
	const destination = new URL(page.url());
	destination.hash = hash;
	const other = await page.context().newPage();
	const loaded = other.waitForResponse(
		(r) =>
			new URL(r.url()).pathname.endsWith('/projects/read') &&
			r.request().postDataJSON()?.project_id ===
				destination.searchParams.get('project')
	);
	await other.goto(destination.href, { waitUntil: 'domcontentloaded' });
	const response = await loaded;
	expect(response.ok()).toBe(true);
	const projectId = destination.searchParams.get('project')!;
	const api = await plannerProjectSession(other, response, projectId);
	return {
		other,
		project: await api.post('projects/read', { project_id: projectId }),
		editor: other.locator('[data-linker-planner]'),
	};
}

async function editRoofWithOpening(page: Page, lang: SiteLanguage) {
	const text = labels[lang];
	const editor = await startSolarProject(page, lang, '50667 Köln');
	await button(editor, text.importRoof).click();
	const form = editor
		.locator('form')
		.filter({ has: page.locator('input[type="file"]') });
	await form
		.locator('input[type="file"]')
		.setInputFiles(
			join(REPO_ROOT, 'fixtures/planning/source-roof-wgs84.geojson')
		);
	await form.locator('[name=roof]').fill('Courtyard roof');
	await button(form, text.next).click();
	await form.locator('[name=pitch]').fill(lang === 'de' ? '36,87' : '36.87');
	await form.locator('[name=bearing]').fill('180');
	await form.locator('[name=height]').fill('5');
	await form
		.locator('[name=basis]')
		.fill('Owned WGS 84 test drawing with a courtyard');
	await button(form, text.next).click();
	await form.locator('[name=source]').fill('Owned GeoJSON drawing');
	await form
		.locator('[name=rights]')
		.fill('Owner permits saving and editing this drawing.');
	await form.locator('[name=export]').selectOption('permitted');
	await form.locator('[name=retention]').check();
	await button(form, text.prepare).click();
	const imported = geometryWrite(page, 'roofs', 1);
	await button(editor, text.attach).click();
	const original = (await savedGeometry(page, await imported)).roofs[0];
	expect(original.holes_uv).toHaveLength(1);
	const location = new URL(page.url());
	location.hash = 'sc-map-roof-properties';
	await page.goto(location.href, { waitUntil: 'domcontentloaded' });
	const views = editor.getByRole('group', {
		name: text.controls,
		exact: true,
	});
	await button(views, text.plan).click();
	await button(editor, text.select).click();
	const drawable = editor.getByRole('img', {
		name: text.planImage,
		exact: true,
	});
	const outline = drawable.locator('path[fill-rule="evenodd"]');
	await expect(outline).toBeVisible();
	const beforePath = await outline.getAttribute('d');
	const point = drawable.locator('.sc-roof-vertex').first();
	await point.scrollIntoViewIfNeeded();
	const drag = await point.evaluate((node: SVGCircleElement) => {
		const svg = node.ownerSVGElement!;
		const transform = svg.getScreenCTM()!;
		const start = new DOMPoint(
			node.cx.baseVal.value,
			node.cy.baseVal.value
		);
		const middle = svg.viewBox.baseVal;
		const end = new DOMPoint(
			start.x + (middle.x + middle.width / 2 - start.x) * 0.12,
			start.y + (middle.y + middle.height / 2 - start.y) * 0.12
		);
		const from = start.matrixTransform(transform);
		const to = end.matrixTransform(transform);
		return {
			from: [from.x, from.y] as const,
			to: [to.x, to.y] as const,
			expected: [end.x, end.y] as const,
		};
	});
	const revised = page.waitForResponse((r) => {
		if (!new URL(r.url()).pathname.endsWith('/projects/revise'))
			return false;
		const face = r.request().postDataJSON()?.inputs?.geometry?.roofs?.[0];
		return (
			face?.id === original.id &&
			JSON.stringify(face.boundary_uv) !==
				JSON.stringify(original.boundary_uv)
		);
	});
	await page.mouse.move(...drag.from);
	await page.mouse.down();
	await page.mouse.move(...drag.to, { steps: 6 });
	await page.mouse.up();
	const changed = (await savedGeometry(page, await revised)).roofs[0];
	expect(changed.id).toBe(original.id);
	expect(changed.boundary_uv.slice(1)).toEqual(original.boundary_uv.slice(1));
	expect(changed.holes_uv).toEqual(original.holes_uv);
	for (const i of [0, 1] as const)
		expect(
			Math.abs(changed.boundary_uv[0][i] - drag.expected[i])
		).toBeLessThan(0.15);
	await expect(outline).not.toHaveAttribute('d', beforePath!);
	const afterPath = await outline.getAttribute('d');
	const restored = await reopen(page, '#sc-map-roof-properties');
	try {
		expect(
			restored.project.inputs.geometry.roofs.find(
				(face: { id: string }) => face.id === original.id
			)
		).toEqual(changed);
		await button(
			restored.editor.getByRole('group', {
				name: text.controls,
				exact: true,
			}),
			text.plan
		).click();
		await expect(
			restored.editor
				.getByRole('img', { name: text.planImage, exact: true })
				.locator('path[fill-rule="evenodd"]')
		).toHaveAttribute('d', afterPath!);
		await test.info().attach('courtyard-survey.json', {
			body: JSON.stringify({
				project: restored.project.id,
				revision: restored.project.revision,
				original,
				saved: changed,
				reopened: restored.project.inputs.geometry.roofs.find(
					(face: { id: string }) => face.id === original.id
				),
			}),
			contentType: 'application/json',
		});
	} finally {
		await restored.other.close();
	}
}

test.beforeEach(async ({ context, page }) => {
	await seedConsentCookies(context);
	page.setDefaultTimeout(20_000);
});

for (const lang of ['en', 'de'] as const) {
	const text = labels[lang];
	test(`${lang}: reopen a measured roof, an aerial roof and its obstacle from the saved project`, async ({
		page,
	}) => {
		const {
			editor,
			map,
			geometry: first,
		} = await startMeasuredRoof(page, lang);
		await allowAerial(page, map, text);
		const canvas = await collect(editor, map, text);
		const finish = button(editor, text.finish);
		for (const pt of rectangle.slice(0, 2))
			await canvas.click({ position: await pointOn(canvas, pt) });
		await expect(finish).toHaveCount(0);
		for (const pt of rectangle.slice(2))
			await canvas.click({ position: await pointOn(canvas, pt) });
		await expect(finish).toBeEnabled();
		const pitch = editor.getByRole('textbox', {
			name: text.dimensions[2] + ' (°)',
			exact: true,
		});
		await pitch.fill('90');
		await finish.click();
		await expect(editor.getByRole('alert')).toBeVisible();
		await expect(pitch).toHaveValue('90');
		await pitch.fill('30');
		const roofWrite = geometryWrite(page, 'roofs', 2);
		await finish.click();
		const roofs = await savedGeometry(page, await roofWrite);
		expect(roofs.roofs[0]).toEqual(first.roofs[0]);
		const aerial = roofs.roofs[1];
		expect(aerial.boundary_uv).toHaveLength(4);
		expect(roofs.sources).toEqual(
			expect.arrayContaining([
				expect.objectContaining({
					id: aerial.source_id,
					kind: 'user_drawing',
					rights_basis: 'referenced_licence',
					reference_url: licence,
				}),
			])
		);

		const modulePanel = editor.getByRole('tabpanel', {
			name: text.modules,
			exact: true,
		});
		for (const [name, value] of Object.entries({
			panel_length_mm: '1800',
			panel_width_mm: '1100',
			panel_thickness_mm: '30',
			panel_power_w: '430',
		})) {
			await editor.locator('input[name="' + name + '"]').fill(value);
		}
		await modulePanel.getByLabel(text.rows, { exact: true }).fill('2');
		await modulePanel.getByLabel(text.columns, { exact: true }).fill('2');
		await modulePanel.getByLabel(text.gap).fill('0');
		const arrayWrite = geometryWrite(page, 'arrays', 1);
		await canvas.click({ position: await pointOn(canvas, [0.49, 0.51]) });
		const layout = await savedGeometry(page, await arrayWrite);
		expect(layout.arrays[0]).toMatchObject({
			roof_id: aerial.id,
			rows: 2,
			columns: 2,
		});
		expect(layout.module_specs[0]).toMatchObject({
			length_m: 1.8,
			width_m: 1.1,
			thickness_m: 0.03,
			stc_power_w: 430,
			source: { kind: 'user_declared' },
		});
		await expect(editor).toContainText('4 ' + text.placed);
		await editor
			.getByRole('tab', { name: text.geometry, exact: true })
			.click();
		const obstacle = editor.locator('details.sc-studio-obstacle');
		await obstacle.locator('summary').click();
		await obstacle
			.getByLabel(text.height)
			.fill(lang === 'de' ? '1,5' : '1.5');
		await button(obstacle, text.obstacleTool).click();
		for (const pt of [
			[0.45, 0.46],
			[0.5, 0.46],
			[0.5, 0.51],
		] as Point[])
			await canvas.click({ position: await pointOn(canvas, pt) });
		const obstacleWrite = geometryWrite(page, 'obstacles', 1);
		await finish.click();
		const saved = await savedGeometry(page, await obstacleWrite);
		expect(saved.obstacles[0]).toMatchObject({
			roof_id: aerial.id,
			source_id: aerial.source_id,
			height_m: 1.5,
			extrusion_axis_enu: [0, 0, 1],
		});
		expect(saved.obstacles[0].footprint_uv).toHaveLength(3);
		const reopened = await reopen(page, '#sc-map-feature-properties');
		try {
			expect(reopened.project.inputs.geometry).toEqual(saved);
			await test.info().attach('saved-aerial-roof.json', {
				body: JSON.stringify({
					project: reopened.project.id,
					revision: reopened.project.revision,
					geometry: reopened.project.inputs.geometry,
				}),
				contentType: 'application/json',
			});
			await expect(reopened.editor).toContainText('4 ' + text.placed);
			await expect(
				button(reopened.editor.locator('[data-map-status]'), text.show)
			).toBeVisible();
		} finally {
			await reopened.other.close();
		}
	});

	test(`${lang}: the disclosed aerial provider waits for consent and recovers from tile failure`, async ({
		page,
	}) => {
		const requests: string[] = [];
		page.on('request', (r) => {
			if (new URL(r.url()).hostname === provider) requests.push(r.url());
		});
		const { editor, map, geometry } = await startMeasuredRoof(page, lang);
		expect(requests).toHaveLength(0);
		await allowAerial(page, map, text);
		const canvas = await collect(editor, map, text);
		for (const pt of rectangle.slice(0, 2))
			await canvas.click({ position: await pointOn(canvas, pt) });
		const finish = button(editor, text.finish);
		await expect(finish).toHaveCount(0);
		const atWithdrawal = requests.length;
		await button(map, text.hide).click();
		await expect(button(map, text.show)).toHaveAttribute(
			'aria-pressed',
			'false'
		);
		await expect(map).toHaveAttribute('data-map-status', 'ready');
		const marker = map.locator('.sc-map-height-reference');
		await expect(marker).toBeVisible();
		const markerPosition = () =>
			marker.evaluate((node) => {
				const box = node.getBoundingClientRect();
				const viewport = node
					.closest('.sc-map-surface')!
					.getBoundingClientRect();
				return [box.x - viewport.x, box.y - viewport.y] as const;
			});
		const [beforeX, beforeY] = await markerPosition();
		await button(map, text.zoomOut).click();
		await expect
			.poll(async () => {
				const [x, y] = await markerPosition();
				return Math.hypot(x - beforeX, y - beforeY);
			})
			.toBeGreaterThan(5);
		expect(requests).toHaveLength(atWithdrawal);
		await test.info().attach('aerial-consent-withdrawn.json', {
			body: JSON.stringify({
				project: new URL(page.url()).searchParams.get('project'),
				provider,
				requestsBeforeWithdrawal: atWithdrawal,
				requestsAfterZoom: requests.length,
				markerBefore: [beforeX, beforeY],
				markerAfter: await markerPosition(),
			}),
			contentType: 'application/json',
		});
		const pattern = 'https://geoservices.bayern.de/**';
		await page.route(pattern, (r) => r.abort());
		await button(map, text.show).click();
		const warning = map.getByRole('alert').filter({ hasText: text.failed });
		await expect(warning).toBeVisible({ timeout: 30000 });
		await page.unroute(pattern);
		const recovered = page.waitForResponse(isOfficialTile, {
			timeout: 60000,
		});
		await button(warning, text.retry).click();
		const restoredTile = await recovered;
		expect((await restoredTile.body()).subarray(1, 4).toString()).toBe(
			'PNG'
		);
		expect(requests.length).toBeGreaterThan(atWithdrawal);
		await expect(warning).toBeHidden({ timeout: 30000 });
		await expect(map.locator('.sc-map-surface')).toHaveAttribute(
			'data-collecting',
			'true'
		);
		await canvas.click({ position: await pointOn(canvas, rectangle[2]!) });
		await expect(finish).toBeEnabled();
		const write = geometryWrite(page, 'roofs', 2);
		await finish.click();
		const saved = await savedGeometry(page, await write);
		expect(saved.roofs[0]).toEqual(geometry.roofs[0]);
		expect(saved.roofs[1].boundary_uv).toHaveLength(3);
	});

	test(`${lang}: the design view triad carries the geometry across plan, map and 3D`, async ({
		page,
	}) => {
		const { editor, map, geometry } = await startMeasuredRoof(page, lang);
		await allowAerial(page, map, text);
		await collect(editor, map, text);
		await button(editor, text.select).click();
		const views = editor.getByRole('group', {
			name: text.controls,
			exact: true,
		});
		await button(views, text.scene).click();
		await expect(
			editor.getByRole('img', { name: text.sceneImage, exact: true })
		).toBeVisible({ timeout: 60000 });
		await button(views, text.plan).click();
		const plan = editor.getByRole('img', {
			name: text.planImage,
			exact: true,
		});
		await expect(plan).toBeVisible();
		await expect(plan.locator('.sc-roof-vertex')).toHaveCount(4);
		const metric = editor
			.locator('.sc-roof-metrics dt')
			.filter({ hasText: new RegExp('^' + text.area + '$') });
		await expect(metric.locator('..').getByRole('definition')).toHaveText(
			/60\s*m²/
		);
		await button(views, text.map).click();
		await expect(map.locator('.maplibregl-canvas')).toBeVisible();
		const later = await reopen(page, '#sc-map-roof-properties');
		try {
			expect(later.project.inputs.geometry.roofs).toEqual(geometry.roofs);
			await expect(
				later.editor.locator('.maplibregl-canvas')
			).toBeVisible();
		} finally {
			await later.other.close();
		}
		await editRoofWithOpening(page, lang);
	});
	test.describe(`phone viewport ${lang}`, () => {
		test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });
		test(`${lang}: tap roof corners on the aerial map and scroll in selection mode`, async ({
			page,
		}) => {
			const { editor, map } = await startMeasuredRoof(page, lang);
			await allowAerial(page, map, text);
			const canvas = await collect(editor, map, text);
			for (const pt of rectangle.slice(0, 3))
				await canvas.tap({ position: await pointOn(canvas, pt) });
			const write = geometryWrite(page, 'roofs', 2);
			await button(editor, text.finish).click();
			const saved = await savedGeometry(page, await write);
			expect(saved.roofs[1].boundary_uv).toHaveLength(3);
			await button(editor, text.select).click();
			await canvas.evaluate((element) =>
				element.scrollIntoView({ block: 'center', behavior: 'instant' })
			);
			const bounds = await canvas.boundingBox();
			if (!bounds) throw new Error('The aerial map is not visible');
			const x = Math.round(bounds.x + bounds.width * 0.5),
				y = Math.round(bounds.y + bounds.height * 0.65);
			const before = await page.evaluate(() => window.scrollY);
			const touch = await page.context().newCDPSession(page);
			try {
				await touch.send('Input.dispatchTouchEvent', {
					type: 'touchStart',
					touchPoints: [{ x, y }],
				});
				for (let delta = 20; delta <= 100; delta += 20)
					await touch.send('Input.dispatchTouchEvent', {
						type: 'touchMove',
						touchPoints: [{ x, y: y - delta }],
					});
				await touch.send('Input.dispatchTouchEvent', {
					type: 'touchEnd',
					touchPoints: [],
				});
			} finally {
				await touch.detach();
			}
			await expect
				.poll(() => page.evaluate(() => window.scrollY))
				.not.toBe(before);
			const later = await reopen(page, '#sc-map-ring-properties');
			try {
				expect(later.project.inputs.geometry.roofs).toEqual(
					saved.roofs
				);
			} finally {
				await later.other.close();
			}
		});
	});
}
