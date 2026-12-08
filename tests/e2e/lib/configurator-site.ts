import {
	expect,
	test,
	type APIResponse,
	type Frame,
	type Locator,
	type Page,
	type Response,
} from '@playwright/test';
import { instance } from './instance';

export type SiteLanguage = 'en' | 'de';
const entry = {
	en: {
		home: '/',
		configurator: '/solution-configurator/',
		plan: 'Use a roof plan or measurements',
		deleteProject: 'Delete project',
	},
	de: {
		home: '/de/',
		configurator: '/de/loesungskonfigurator/',
		plan: 'Dachplan oder Aufmaß verwenden',
		deleteProject: 'Projekt löschen',
	},
} as const;

export async function roofEntry(page: Page, lang: SiteLanguage) {
	const text = entry[lang];
	await page.goto(instance().url + text.home, {
		waitUntil: 'domcontentloaded',
	});
	await page.locator('a.showcase-roof').click();
	const workspace = page.locator('[data-linker-planner]');
	return workspace
		.locator('form')
		.filter({ has: page.locator('[name="location_label"]') });
}

export async function startSolarProject(
	page: Page,
	lang: SiteLanguage,
	title: string
) {
	const text = entry[lang];
	const form = await roofEntry(page, lang);
	const workspace = page.locator('[data-linker-planner]');
	await form.locator('[name="country"]').selectOption('DE');
	await form.locator('[name="location_label"]').fill(title);
	await form.getByRole('button', { name: text.plan, exact: true }).click();
	await expect(page).toHaveURL(/project=[a-f0-9]{32}#sc-roof-plan$/, {
		timeout: 60000,
	});
	return workspace;
}

export async function removeSiteProject(
	page: Page,
	lang: SiteLanguage,
	title: string,
	origin: string = instance().url
) {
	await page.goto(origin + entry[lang].configurator + '?projects=1', {
		waitUntil: 'domcontentloaded',
	});
	const row = page.getByRole('listitem').filter({
		has: page.getByRole('heading', {
			name: title,
			exact: true,
		}),
	});
	await removeProjectRow(row, lang);
}

async function removeProjectRow(row: Locator, lang: SiteLanguage) {
	await row
		.getByRole('button', {
			name: new RegExp(
				lang === 'en' ? '^Delete project ' : '^Projekt .* löschen$'
			),
		})
		.click();
	await row
		.getByRole('button', {
			name: entry[lang].deleteProject,
			exact: true,
		})
		.click();
	await expect(row).toHaveCount(0);
}

/** Keep the server's reply when the workbench navigates as soon as it arrives. */
export async function capturePlannerReply(page: Page, operation: string) {
	let received: APIResponse | undefined;
	await page.route(
		(url) =>
			url.origin === instance().url &&
			url.pathname.endsWith('/rpc/' + operation),
		async (route) => {
			received = await route.fetch({ maxRedirects: 0, maxRetries: 0 });
			await route.fulfill({ response: received });
		},
		{ times: 1 }
	);
	return () => {
		if (!received) throw new Error('No native response for ' + operation);
		expect(received.ok()).toBe(true);
		return received.json();
	};
}

export async function plannerProjectSession(
	page: Page,
	session: Response,
	projectId: string
) {
	const original = session.request();
	const nonce = await original.headerValue('x-linker-planner-nonce');
	expect(nonce).toBeTruthy();
	const headers: Record<string, string> = {
		'Content-Type': 'application/json',
		'X-Linker-Planner-Nonce': nonce!,
	};
	const rest = await original.headerValue('x-wp-nonce');
	if (rest) headers['X-WP-Nonce'] = rest;
	const root = new URL('../', original.url());
	const post = async (operation: string, body: Record<string, unknown>) => {
		const reply = await page.evaluate(
			async ({ url, headers, data }) => {
				const response = await fetch(url, {
					method: 'POST',
					credentials: 'same-origin',
					headers,
					body: JSON.stringify(data),
				});
				return { status: response.status, body: await response.json() };
			},
			{
				url: new URL(operation, root).href,
				headers,
				data: { schema_version: 1, ...body },
			}
		);
		expect(
			reply.status,
			operation + ' ' + (reply.body.code ?? reply.body.error?.code ?? '')
		).toBe(200);
		return reply.body;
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
		const result = await page.evaluate(
			async ({ url, headers, data }) => {
				const response = await fetch(url, {
					method: 'POST',
					credentials: 'same-origin',
					headers,
					body: JSON.stringify(data),
				});
				return {
					status: response.status,
					bytes: Array.from(
						new Uint8Array(await response.arrayBuffer())
					),
				};
			},
			{
				url: new URL('assets/content', root).href,
				headers,
				data: {
					schema_version: 1,
					project_id: projectId,
					asset_id: asset,
				},
			}
		);
		expect(result.status).toBe(200);
		return Buffer.from(result.bytes);
	};
	return { post, completed, download };
}
export type ProjectSession = Awaited<ReturnType<typeof plannerProjectSession>>;

/** Read the exact revision saved by the current visitor's native write. */
export async function savedPlannerRevision(page: Page, response: Response) {
	expect(response.ok()).toBe(true);
	const command = response.request().postDataJSON();
	const api = await plannerProjectSession(page, response, command.project_id);
	const project = await api.post('projects/read', {
		project_id: command.project_id,
		revision: command.expected_revision + 1,
	});
	expect(project).toMatchObject({
		id: command.project_id,
		revision: command.expected_revision + 1,
	});
	return project;
}

/** Remove only projects created by this browser during this test. */
export const ownedPlannerTest = test.extend<{ cleanupOwnProjects: void }>({
	cleanupOwnProjects: [
		async ({ page }, use, info) => {
			const createdTitles = new Set<string>();
			const visited = new Set<string>();
			const remember = (response: Response) => {
				if (
					response.ok() &&
					response.request().method() === 'POST' &&
					new URL(response.url()).pathname.endsWith(
						'/rpc/projects/create'
					)
				)
					createdTitles.add(response.request().postDataJSON().title);
			};
			const visit = (frame: Frame) => {
				if (frame !== page.mainFrame()) return;
				const id = new URL(frame.url()).searchParams.get('project');
				if (id && /^[a-f0-9]{32}$/.test(id)) visited.add(id);
			};
			page.on('response', remember);
			page.on('framenavigated', visit);
			try {
				await use();
			} finally {
				page.off('response', remember);
				page.off('framenavigated', visit);
				if (createdTitles.size) {
					visit(page.mainFrame());
					const workspace = page.locator('[data-linker-planner]');
					if (
						info.status !== info.expectedStatus &&
						(await workspace.count())
					) {
						await info.attach('planner-before-cleanup.yml', {
							body: await workspace.ariaSnapshot({
								timeout: 3000,
							}),
							contentType: 'text/yaml',
						});
					}
					await page.goto(
						instance().url + entry.en.configurator + '?projects=1',
						{ waitUntil: 'domcontentloaded' }
					);
					for (const title of createdTitles) {
						const headings = page.getByRole('heading', {
							name: title,
							exact: true,
						});
						await expect(headings.first()).toBeVisible();
						const ids = (
							await headings.evaluateAll((nodes) =>
								nodes.map((node) => node.id)
							)
						).filter((id) =>
							visited.has(id.replace(/^sc-project-/, ''))
						);
						expect(ids).toHaveLength(1);
						const row = page.getByRole('listitem').filter({
							has: page.locator('[id="' + ids[0] + '"]'),
						});
						await removeProjectRow(row, 'en');
					}
				}
			}
		},
		{ auto: true },
	],
});
