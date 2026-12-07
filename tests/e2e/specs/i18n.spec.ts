/**
 * i18n (docs/specs/9-i18n.md §验收): the German addresses answer, the German
 * pages are German on the server, English segments under /de/ 404, a product
 * and its German twin share their slug, the two languages mirror one stock,
 * and the Store API serves German behind `?lang=de`.
 *
 * The German addresses come from the published sitemaps captured with the
 * instance's own snapshot (docs/specs/6-live-pull.md).
 */

/**
 * External dependencies
 */
import { expect, test, type Page } from '@playwright/test';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';

/**
 * Internal dependencies
 */
import { instance, wp } from '../lib/instance';

/** Page URLs from the actual instance snapshot; image URLs in the XML are not pages. */
async function germanSitemapPaths(page: Page): Promise<string[]> {
	let snapshot = process.env.LINKER_E2E_SNAPSHOT;
	if (!snapshot) {
		const loaded = JSON.parse(
			readFileSync(join(instance().dir, 'snapshot.json'), 'utf8')
		) as { name: string };
		snapshot = join(
			process.env.LINKER_PULL_DATA ?? join(homedir(), 'de-linker-data'),
			loaded.name
		);
	}
	const directory = join(snapshot, 'site/sitemaps');
	const sheets = readdirSync(directory)
		.filter((name) => name.endsWith('.xml'))
		.map((name) => ({
			name,
			xml: readFileSync(join(directory, name), 'utf8'),
		}));
	const paths = await page.evaluate((inputs) => {
		const urls = new Set<string>();
		const names = new Set(inputs.map((file) => file.name));
		if (!names.has('sitemaps.xml') && !names.has('de-sitemap.xml')) {
			throw new Error(
				'The snapshot has no sitemap index or German sitemap'
			);
		}
		for (const { name, xml } of inputs) {
			const doc = new DOMParser().parseFromString(xml, 'application/xml');
			if (doc.querySelector('parsererror')) {
				throw new Error('Invalid snapshot sitemap: ' + name);
			}
			for (const loc of doc.querySelectorAll('sitemap > loc')) {
				const child = new URL(loc.textContent!.trim()).pathname
					.split('/')
					.pop()!;
				if (!names.has(child)) {
					throw new Error(
						name + ' references a missing sitemap: ' + child
					);
				}
			}
			for (const loc of doc.querySelectorAll('url > loc')) {
				const u = new URL(loc.textContent!.trim());
				if (u.pathname.startsWith('/de/')) {
					urls.add(u.pathname + u.search);
				}
			}
		}
		return [...urls];
	}, sheets);
	expect(
		paths.length,
		'the published snapshot includes German pages'
	).toBeGreaterThan(0);
	return paths;
}

interface StoreProduct {
	id: number;
	name: string;
	permalink: string;
	sku: string;
	is_in_stock: boolean;
}

async function storeProducts(query: string): Promise<StoreProduct[]> {
	const response = await fetch(
		`${instance().url}/wp-json/wc/store/v1/products?${query}`
	);
	expect(response.status, `the Store API answers ${query}`).toBe(200);
	return (await response.json()) as StoreProduct[];
}

/** Read each article group inside the server-rendered Journal surface. */
async function journalArticles(
	page: Page,
	html: string,
	rootId: string,
	selectors: string[]
): Promise<string[]> {
	const groups = await page.evaluate(
		({ html, rootId, selectors }) => {
			const root = new DOMParser()
				.parseFromString(html, 'text/html')
				.getElementById(rootId);
			return selectors.map((selector) =>
				Array.from(
					root?.querySelectorAll(selector) ?? [],
					(link) => link.getAttribute('href') ?? ''
				)
			);
		},
		{ html, rootId, selectors }
	);
	for (const [index, group] of groups.entries()) {
		expect(
			group.length,
			rootId + ' renders ' + selectors[index]
		).toBeGreaterThan(0);
	}
	return groups.flat().map((href) => {
		expect(href, 'the article has a URL').toBeTruthy();
		const url = new URL(href, instance().url);
		expect(url.origin, 'the article is on this site').toBe(instance().url);
		return url.href;
	});
}

/**
 * The slugs of the posts the REST API serves in a language. The German faces'
 * article links are judged against this list, not against a fixture: the
 * ticket's assertion is that a German article is never linked through its
 * English-tree address.
 */
async function postSlugs(lang: 'en' | 'de'): Promise<string[]> {
	const response = await fetch(
		`${instance().url}/wp-json/wp/v2/posts?lang=${lang}&per_page=100`
	);
	expect(response.status, `the REST posts answer in ${lang}`).toBe(200);
	const posts = (await response.json()) as Array<{ slug: string }>;
	expect(posts.length, `there are ${lang} posts`).toBeGreaterThan(0);
	return posts.map((post) => post.slug);
}

/**
 * Every url a page links that is one of the given posts' English-tree
 * addresses. A German face that links this way is the #175 defect: the address
 * is a 404 because the article lives under /de/.
 */
/**
 * Every way a page links one of the given posts' English-tree addresses: the
 * absolute form the templates render (`href="<origin>/<slug>/"`) and the
 * root-relative form the defect was written in (`href="/<slug>/"`). A German
 * face carrying either is the #175 symptom; checking only the absolute form
 * would miss a template that regresses to `/{Field name}/`.
 */
function bareArticleLinks(html: string, slugs: string[]): string[] {
	const origin = instance().url;
	const bare = slugs.flatMap((slug) => [`${origin}/${slug}/`, `/${slug}/`]);
	return bare.filter((url) => html.includes(`href="${url}"`));
}

test.describe('i18n', () => {
	test('the German addresses of the instance sitemap answer on the review site', async ({
		page,
	}) => {
		test.setTimeout(900_000);
		const paths = await germanSitemapPaths(page);
		const canonicalHome = new URL(
			wp(['eval', "echo pll_home_url('de');"]).trim()
		);
		expect(canonicalHome.origin).toBe(instance().url);
		expect(canonicalHome.pathname).toMatch(/^\/de\//);
		const redirects: Record<string, string> = {
			'/de/entwurfsflache/': '/de/loesungskonfigurator/',
			'/de/angebots-konfigurator/': '/de/loesungskonfigurator/',
			'/de/linker-planer/': '/de/loesungskonfigurator/',
			'/de/linker-berater/': '/de/genie/',
			'/de/linker-advisor/': '/de/genie/',
		};
		if (canonicalHome.pathname !== '/de/') {
			redirects['/de/'] = canonicalHome.pathname;
		}
		const failures: string[] = [];
		for (const path of new Set([
			...paths,
			canonicalHome.pathname,
			...Object.keys(redirects),
		])) {
			const response = await fetch(instance().url + path, {
				redirect: 'manual',
			});
			const target = redirects[path];
			if (target) {
				if (
					response.status !== 301 ||
					response.headers.get('location') !== instance().url + target
				) {
					failures.push(
						path +
							' ' +
							response.status +
							' ' +
							response.headers.get('location')
					);
				}
			} else if (response.status !== 200) {
				failures.push(path + ' ' + response.status);
			}
			await response.body?.cancel();
		}
		expect(
			failures,
			'all German sitemap pages and the five retired tool routes'
		).toEqual([]);
	});

	test('the German pages are German in the server HTML, and English segments under /de/ 404', async () => {
		const samples = [
			'/de/',
			'/de/produkte/',
			'/de/warenkorb/',
			'/de/proforma-anfrage/',
			'/de/mein-konto/',
		];
		for (const path of samples) {
			const response = await fetch(`${instance().url}${path}`);
			expect(response.status, `${path} answers`).toBe(200);
			const html = await response.text();
			expect(html, `${path} declares German`).toMatch(
				/<html[^>]*lang="de/i
			);
			expect(html, `${path} is served in German`).toMatch(
				/\b(Startseite|Produkte|Anfrage|Anmeldung|Konto|Lösung|Preise)\b/
			);
		}
		for (const path of ['/de/about/', '/de/shop/', '/de/cart/']) {
			const response = await fetch(`${instance().url}${path}`, {
				redirect: 'manual',
			});
			expect(
				[404, 301, 302, 410],
				`${path} is not a second copy of an English page (answered ${response.status})`
			).toContain(response.status);
			if (response.status === 301 || response.status === 302) {
				const location = response.headers.get('location') ?? '';
				// Resolved, not a substring: the German tree is the path the
				// redirect's own origin serves, so '/de/' inside a foreign URL
				// is not that.
				const landed = new URL(location);
				expect(
					landed.pathname,
					`${path} redirects inside the German tree`
				).toMatch(/^\/de\//);
				expect(landed.origin, `${path} stays on this site`).toBe(
					new URL(instance().url).origin
				);
			}
		}
	});

	test('the German blog archive answers on the live slug and lists its posts', async ({
		page,
	}) => {
		const canonical = instance().url + '/de/kategorie/systemauslegung/';
		const previous = await fetch(
			instance().url + '/de/category/system-design/',
			{ redirect: 'manual' }
		);
		expect(previous.status).toBe(301);
		expect(previous.headers.get('location')).toBe(canonical);
		const archive = await fetch(canonical, { redirect: 'manual' });
		expect(
			archive.status,
			'the German category archive answers without a redirect'
		).toBe(200);
		const archiveHtml = await archive.text();
		expect(archiveHtml, 'the archive stays German').toMatch(
			/<html[^>]*lang="de/i
		);
		expect(archiveHtml, 'the archive title is the German category').toMatch(
			/<title>[^<]*Systemauslegung/
		);
		// The archive lists the posts of its category. The 2026-10-14 online
		// recheck found the section empty once the post→category relations
		// were lost (families 16 and 22). Post 551 sits on system-design in
		// the snapshot; its German twin is /de/hybridwechselrichter-vs-ac-
		// speicher/ (docs/debt/DE-PARITY-2026-10-13.md §2: en=551, de=6893).
		// Scoped to the face's feed: the full page's header and footer links
		// must not satisfy this assertion.
		const cards = await journalArticles(
			page,
			archiveHtml,
			'tv-blog-category-v1',
			['.journal-card > a']
		);
		expect(cards).toContain(
			instance().url + '/de/hybridwechselrichter-vs-ac-speicher/'
		);
		for (const href of cards) {
			expect(
				new URL(href).pathname,
				`${href} is a German address`
			).toMatch(/^\/de\//);
			const article = await fetch(href, { redirect: 'manual' });
			expect(article.status, `${href} answers`).toBe(200);
			expect(await article.text(), `${href} is German`).toMatch(
				/<html[^>]*lang="de/i
			);
		}
		expect(
			bareArticleLinks(archiveHtml, await postSlugs('de')),
			'the German archive links no article through its English-tree address'
		).toEqual([]);
	});

	test('the German blog index links its articles in German', async ({
		page,
	}) => {
		const response = await fetch(`${instance().url}/de/blog/`, {
			redirect: 'manual',
		});
		expect(response.status, 'the German blog index answers').toBe(200);
		const html = await response.text();
		expect(html, 'the index stays German').toMatch(/<html[^>]*lang="de/i);
		const cards = await journalArticles(page, html, 'tv-blog-index-v1', [
			'a.journal-feature',
			'.journal-card > a',
			'a.journal-suggestion',
		]);
		for (const href of new Set(cards)) {
			expect(
				new URL(href).pathname,
				`${href} is a German address`
			).toMatch(/^\/de\//);
			const article = await fetch(href, { redirect: 'manual' });
			expect(article.status, `${href} answers`).toBe(200);
		}
		expect(
			bareArticleLinks(html, await postSlugs('de')),
			'the German index links no article through its English-tree address'
		).toEqual([]);
	});

	test('the German blog search links its results in German', async ({
		page,
	}) => {
		// The search face (#175): same template engine, same defect — the
		// result cards wrote the slug under the site root.
		const response = await fetch(
			`${instance().url}/de/?s=wechselrichter&post_type=post`,
			{ redirect: 'manual' }
		);
		expect(response.status, 'the German search answers').toBe(200);
		const html = await response.text();
		expect(html, 'the search stays German').toMatch(/<html[^>]*lang="de/i);
		const cards = await journalArticles(page, html, 'tv-blog-search-v1', [
			'.journal-card > a',
		]);
		for (const href of new Set(cards)) {
			expect(
				new URL(href).pathname,
				`${href} is a German address`
			).toMatch(/^\/de\//);
			const article = await fetch(href, { redirect: 'manual' });
			expect(article.status, `${href} answers`).toBe(200);
		}
		expect(
			bareArticleLinks(html, await postSlugs('de')),
			'the German search links no article through its English-tree address'
		).toEqual([]);
	});

	test('a German post names its category', async () => {
		// The single page carries the post's category. The 2026-10-14 online
		// recheck found the category metadata empty when the relations were
		// gone (families 16 and 22); with them restored, the page links the
		// German archive.
		const post = await fetch(
			`${instance().url}/de/hybridwechselrichter-vs-ac-speicher/`
		);
		expect(post.status, 'the German post answers').toBe(200);
		const html = await post.text();
		expect(html, 'the single page links its category archive').toContain(
			'/de/kategorie/systemauslegung/'
		);
	});

	test('the English blog archive lists its posts, and the post names the category', async ({
		page,
	}) => {
		// Family 16's English side: the 2026-10-14 online recheck found the
		// category page's ARTICLES IN THIS CATEGORY section empty and the
		// single page's category metadata empty once the post→category
		// relations were lost. Post 551 sits on system-design in the
		// snapshot (docs/debt/DE-PARITY-2026-10-13.md §2).
		const archive = await fetch(
			`${instance().url}/category/system-design/`
		);
		expect(archive.status, 'the English category archive answers').toBe(
			200
		);
		const archiveHtml = await archive.text();
		const cards = await journalArticles(
			page,
			archiveHtml,
			'tv-blog-category-v1',
			['.journal-card > a']
		);
		expect(cards).toContain(
			instance().url + '/hybrid-inverter-vs-ac-coupled-storage/'
		);
		for (const href of cards) {
			expect(
				new URL(href).pathname,
				`${href} is the English address`
			).not.toMatch(/^\/de\//);
			const article = await fetch(href, { redirect: 'manual' });
			expect(article.status, `${href} answers`).toBe(200);
		}
		const post = await fetch(
			`${instance().url}/hybrid-inverter-vs-ac-coupled-storage/`
		);
		expect(post.status, 'the English post answers').toBe(200);
		const html = await post.text();
		expect(html, 'the single page links its category archive').toContain(
			'/category/system-design/'
		);
	});

	test('a product and its German twin share their slug', async () => {
		const [product] = await storeProducts('per_page=1&lang=en');
		expect(product, 'there is a published product').toBeTruthy();
		const slug = product!.permalink.split('/').filter(Boolean).pop()!;
		const envProduct = await fetch(
			`${instance().url}/wp-json/wc/store/v1/products/${product!.id}?lang=en`
		).then((response) => response.json() as Promise<StoreProduct>);
		expect(
			envProduct.permalink,
			'the English permalink uses /product/'
		).toContain('/product/');

		const german = await fetch(`${instance().url}/de/produkt/${slug}/`, {
			redirect: 'manual',
		});
		expect(german.status, `the German twin of ${slug} answers`).toBe(200);
		const html = await german.text();
		expect(html, 'the German page is German').toMatch(
			/<html[^>]*lang="de/i
		);

		// The twin is a different object with the same address segment.
		const twin = await wp([
			'eval',
			`$en = get_page_by_path('${slug}', OBJECT, 'product');` +
				`$term = pll_get_post_language($en->ID);` +
				`$de = pll_get_post( $en->ID, 'de' );` +
				`echo wp_json_encode( array( 'en' => $en->post_name, 'lang' => $term, 'de' => $de ? get_post_field('post_name', $de) : '', 'de_lang' => $de ? pll_get_post_language($de) : '' ) );`,
		]);
		const pair = JSON.parse(twin.trim()) as {
			en: string;
			lang: string;
			de: string;
			de_lang: string;
		};
		expect(pair.lang).toBe('en');
		expect(pair.de, 'the twin exists').toBeTruthy();
		expect(pair.de_lang).toBe('de');
		expect(pair.de, 'the twin keeps the same slug').toBe(pair.en);
	});

	test('the German twin mirrors the English stock', async () => {
		const products = await storeProducts('per_page=5&lang=en');
		expect(products.length, 'there are published products').toBeGreaterThan(
			0
		);
		const ids = products.map((one) => one.id).join(',');

		const readState = (wanted: string) =>
			JSON.parse(
				wp([
					'eval',
					`foreach ( array(${wanted}) as $id ) {` +
						`$en = wc_get_product( $id ); $de = pll_get_post( $id, 'de' );` +
						`$de_product = $de ? wc_get_product( $de ) : null;` +
						`$out[] = array( 'id' => $id, 'lang' => pll_get_post_language( $id ), 'stock' => $en->get_stock_status(),` +
						`'de' => $de, 'de_lang' => $de ? pll_get_post_language( $de ) : '',` +
						`'de_stored_sku' => $de ? (string) get_post_meta( $de, '_sku', true ) : 'missing',` +
						`'de_sku' => $de_product ? $de_product->get_sku() : 'missing',` +
						`'en_sku' => $en ? $en->get_sku() : 'missing',` +
						`'de_stock' => $de_product ? $de_product->get_stock_status() : 'missing',` +
						`'de_manage' => $de_product ? $de_product->get_manage_stock() : 'missing' ); }` +
						`echo wp_json_encode( $out );`,
				]).trim()
			) as Array<{
				id: number;
				lang: string;
				stock: string;
				de: number;
				de_lang: string;
				de_stored_sku: string;
				de_sku: string;
				en_sku: string;
				de_stock: string;
				de_manage: boolean;
			}>;

		const before = readState(ids);
		for (const state of before) {
			expect(state.lang, `product ${state.id} is English`).toBe('en');
			expect(state.de_lang, `product ${state.id} has a German twin`).toBe(
				'de'
			);
			// The German product stores no SKU of its own — a SKU names one
			// product — and shows the shared English one; linker-i18n's
			// Storefront::sku() is the single implementation of that rule.
			expect(
				state.de_stored_sku,
				`${state.id} -> ${state.de}: the German twin stores no SKU of its own`
			).toBe('');
			expect(
				state.de_sku,
				`${state.id} -> ${state.de}: and shows the English product's SKU`
			).toBe(state.en_sku);
			expect(
				state.de_manage,
				`${state.id} -> ${state.de}: the German twin does not manage stock`
			).toBe(false);
			expect(
				state.de_stock,
				`${state.id} -> ${state.de}: the German twin mirrors the English status`
			).toBe(state.stock);
		}

		// One push on the English products, as the ERP would make it by SKU.
		const flipped = before.map((state) =>
			state.stock === 'outofstock' ? 'instock' : 'outofstock'
		);
		const quoted = (values: string[]) =>
			values.map((one) => `'${one}'`).join(',');
		try {
			wp([
				'eval',
				`foreach ( array(${ids}) as $i => $id ) { $p = wc_get_product( $id );` +
					`$p->set_stock_status( array(${quoted(flipped)})[$i] ); $p->save(); }`,
			]);
			const after = readState(ids);
			for (const [index, state] of after.entries()) {
				expect(
					state.stock,
					`the English product ${state.id} took the push`
				).toBe(flipped[index]);
				expect(
					state.de_stock,
					`${state.id} -> ${state.de}: both languages move together`
				).toBe(flipped[index]);
			}
		} finally {
			// Put the products back the way the run found it.
			wp([
				'eval',
				`foreach ( array(${ids}) as $i => $id ) { $p = wc_get_product( $id );` +
					`$p->set_stock_status( array(${quoted(
						before.map((state) => state.stock)
					)})[$i] ); $p->save(); }`,
			]);
		}
	});

	test('the Store API serves German behind ?lang=de', async () => {
		const english = await storeProducts('per_page=5&lang=en');
		const german = await storeProducts('per_page=5&lang=de');
		expect(english.length, 'the English list is not empty').toBeGreaterThan(
			0
		);
		expect(german.length, 'the German list is not empty').toBeGreaterThan(
			0
		);

		// Polylang pairs the products; a translated title can also have a localized slug.
		const ids = english.map((product) => product.id).join(',');
		const translations = JSON.parse(
			wp([
				'eval',
				`echo wp_json_encode(array_map(static fn($id) => pll_get_post($id, 'de'), array(${ids})));`,
			]).trim()
		) as number[];
		expect(translations).toHaveLength(english.length);
		expect(translations.every((id) => id > 0)).toBe(true);
		const twins = await storeProducts(
			'lang=de&include=' +
				translations.join(',') +
				'&per_page=' +
				english.length
		);
		for (const [index, product] of english.entries()) {
			const twin = twins.find((item) => item.id === translations[index]);
			expect(
				twin,
				'German list serves the linked translation of ' +
					product.permalink
			).toBeDefined();
			expect(twin!.id).not.toBe(product.id);
			expect(new URL(twin!.permalink).pathname).toMatch(
				/^\/de\/produkt\//
			);
		}

		// The German list is not the English list: no id is shared, and every
		// link is a German one. (Names may match — a model name is the same
		// word in both languages, AGENTS.md §3 keeps Produkt/Modell/Serie.)
		const englishIds = new Set(english.map((product) => product.id));
		expect(
			german
				.filter((product) => englishIds.has(product.id))
				.map((product) => product.id),
			'a German product is its own post'
		).toEqual([]);
		for (const product of german) {
			expect(
				product.permalink,
				'every German link is a German one'
			).toContain('/de/produkt/');
		}
	});
});
