import {
	expect,
	test,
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

/** Remove only projects created by this browser during this test. */
export const ownedPlannerTest = test.extend<{ cleanupOwnProjects: void }>({
	cleanupOwnProjects: [
		async ({ page }, use) => {
			const created: Promise<string>[] = [];
			const remember = (response: Response) => {
				if (
					response.ok() &&
					response.request().method() === 'POST' &&
					new URL(response.url()).pathname.endsWith(
						'/rpc/projects/create'
					)
				)
					created.push(
						response.json().then(({ id }) => {
							expect(id).toMatch(/^[a-f0-9]{32}$/);
							return id;
						})
					);
			};
			page.on('response', remember);
			try {
				await use();
			} finally {
				page.off('response', remember);
				const ids = new Set(await Promise.all(created));
				if (ids.size) {
					await page.goto(
						instance().url + entry.en.configurator + '?projects=1',
						{ waitUntil: 'domcontentloaded' }
					);
					for (const id of ids) {
						const row = page
							.getByRole('listitem')
							.filter({ has: page.locator('#sc-project-' + id) });
						await removeProjectRow(row, 'en');
					}
				}
			}
		},
		{ auto: true },
	],
});
