/**
 * The FAQ + document library's interaction layer (/faq-download/).
 *
 * The server prints all download links and the first page of cited answers.
 * Searching or paging fetches the remaining answers and model aliases once.
 * The same index powers the filters, suggestions and linked result rows.
 */
(function (scope) {
	"use strict";

	var slice = Array.prototype.slice;
	var PAGE_SIZE = 20;

	/* ---------- pure helpers, exported to node --test ---------- */

	/** Case- and accent-insensitive form of a string. */
	function normalize(value) {
		return String(value == null ? "" : value)
			.normalize("NFD")
			.replace(/[\u0300-\u036f]/g, "")
			.toLowerCase();
	}

	/** The query's words, folded; empty ones dropped. */
	function terms(query) {
		return normalize(query).trim().split(/\s+/).filter(Boolean);
	}

	/** Every word of the query appears in the text (the register's AND match). */
	function matches(text, query) {
		var words = terms(query);
		if (!words.length) {
			return true;
		}
		var haystack = normalize(text);
		return words.every(function (word) {
			return haystack.indexOf(word) !== -1;
		});
	}

	/**
	 * A hit's rank: a match in the title counts for more than one in the body,
	 * and a whole-title match wins outright.
	 */
	function score(title, body, query) {
		var needle = normalize(query).trim();
		if (!needle) {
			return 0;
		}
		var head = normalize(title);
		var tail = normalize(body || "");
		var total = 0;
		if (head === needle) {
			total += 100;
		}
		if (head.indexOf(needle) === 0) {
			total += 40;
		} else if (head.indexOf(needle) !== -1) {
			total += 24;
		}
		if (tail.indexOf(needle) !== -1) {
			total += 8;
		}
		terms(needle).forEach(function (word) {
			if (head.indexOf(word) !== -1) {
				total += 6;
			} else if (tail.indexOf(word) !== -1) {
				total += 2;
			}
		});
		return total;
	}

	/**
	 * The ranges of a text the query matches, merged and in order. The
	 * haystack is folded, and folding keeps offsets for precomposed text, so a
	 * range marks the same characters of the original.
	 */
	function highlightRanges(text, query) {
		var source = String(text == null ? "" : text);
		var folded = normalize(source);
		var found = [];
		terms(query).forEach(function (word) {
			var at = folded.indexOf(word);
			while (at !== -1) {
				found.push([at, at + word.length]);
				at = folded.indexOf(word, at + word.length);
			}
		});
		found.sort(function (a, b) {
			return a[0] - b[0] || a[1] - b[1];
		});
		var merged = [];
		found.forEach(function (range) {
			var last = merged[merged.length - 1];
			if (last && range[0] <= last[1]) {
				last[1] = Math.max(last[1], range[1]);
			} else {
				merged.push(range.slice());
			}
		});
		return merged;
	}

	/** One result window: the first page, the last, the current and its neighbours. */
	function pageWindow(page, pages) {
		var seen = {};
		[1, pages, page - 1, page, page + 1].forEach(function (number) {
			if (number >= 1 && number <= pages) {
				seen[number] = true;
			}
		});
		return Object.keys(seen)
			.map(Number)
			.sort(function (a, b) {
				return a - b;
			});
	}

	/** A list's page: the page's rows and the page count they clamp into. */
	function paginate(items, page, size) {
		var total = size || PAGE_SIZE;
		var pages = Math.max(1, Math.ceil(items.length / total));
		var current = Math.min(Math.max(page || 1, 1), pages);
		var start = (current - 1) * total;
		return { page: current, pages: pages, items: items.slice(start, start + total) };
	}

	/** Read the selected section; the document register opens by default. */
	function tabFromSearch(search) {
		return new URLSearchParams(search).get("tab") === "faq" ? "faq" : "documents";
	}

	/** Set the requested reading section while retaining the filters. */
	function tabUrl(pathname, search, hash, tab) {
		var params = new URLSearchParams(search);
		params.set("tab", tab);
		return pathname + "?" + params.toString() + (hash || "");
	}

	var QUESTION = /(\?|\b(how|what|which|where|when|why|who|can|could|do|does|is|are|will|would|should|help|find|recommend|compare|need|want|wie|was|welche|welcher|welches|wo|wann|warum|wer|kann|können|koennen|ist|sind|soll|sollte|hilfe|hilf|empfehl|vergleich|brauche|möchte|moechte|habe|gibt)\b)/i;

	function isQuestion(value) {
		var text = String(value == null ? "" : value).trim();
		return text.length >= 8 && QUESTION.test(text);
	}

	if (typeof module !== "undefined" && module.exports) {
		module.exports = {
			normalize: normalize,
			isQuestion: isQuestion,
			terms: terms,
			matches: matches,
			score: score,
			highlightRanges: highlightRanges,
			pageWindow: pageWindow,
			paginate: paginate,
			tabFromSearch: tabFromSearch,
			tabUrl: tabUrl,
			PAGE_SIZE: PAGE_SIZE,
		};
	}

	if (!scope.document) {
		return;
	}

	/* ---------- the page ---------- */

	var root = scope.document.getElementById("linker-faq-page");
	if (!root) {
		return;
	}

	var config = readConfig();
	var i18n = (config && config.i18n) || {};
	var pageSize = (config && config.pageSize) || PAGE_SIZE;
	var genieUrl = (config && config.genieUrl) || "/genie/";

	var tabs = slice.call(root.querySelectorAll("[data-library-tab]"));
	var panels = slice.call(root.querySelectorAll("[data-library-panel]"));
	var search = root.querySelector(".linker-library-search");
	var input = root.querySelector(".linker-library-q");
	var clearButton = root.querySelector("[data-library-clear]");
	var resultCount = root.querySelector("#linker-library-result-count");
	var suggestBox = root.querySelector("#linker-library-suggest");
	var filters = root.querySelector("[data-library-filters]");
	var main = root.querySelector(".linker-library-main");
	var filterHome = filters && filters.parentNode;
	var filterFollowing = filters && filters.nextSibling;
	var indexRequest;
	var indexReady = false;
	var indexFailed = false;

	/** A native anchor may already have been followed while this script loaded. */
	function hashTarget() {
		var id;
		try {
			id = decodeURIComponent(scope.location.hash.slice(1));
		} catch (error) {
			return null;
		}
		var target = id && scope.document.getElementById(id);
		return target && root.contains(target) ? target : null;
	}

	function tabFromLocation() {
		var target = hashTarget();
		var panel = target && target.closest("[data-library-panel]");
		return panel ? panel.getAttribute("data-library-panel") : tabFromSearch(scope.location.search);
	}

	var state = {
		tab: tabFromLocation(),
		q: new URLSearchParams(scope.location.search).get("q") || "",
		type: "all",
		brand: "all",
		pages: {},
		searchPage: 1,
		open: {},
		suggest: [],
		suggestIndex: -1,
		suggestOpen: false,
		rendering: false,
		spyLock: 0,
	};

	/** Only the native page-language switchers carry this public library selection. */
	function syncSelection(updateUrl) {
		function selectedUrl(url) {
			["q", "tab", "type", "brand"].forEach(function (key) {
				url.searchParams.delete(key);
			});
			if (state.q) {
				url.searchParams.set("q", state.q);
			}
			if (state.tab === "faq" || new URL(scope.location.href).searchParams.has("tab")) {
				url.searchParams.set("tab", state.tab);
			}
			if (state.brand !== "all") url.searchParams.set("brand", state.brand);
			if (state.type !== "all") {
				url.searchParams.set("type", state.type);
			}
			return url;
		}
		if (updateUrl) {
			var current = selectedUrl(new URL(scope.location.href));
			scope.history.replaceState(null, "", current.pathname + current.search + current.hash);
		}
		slice.call(scope.document.querySelectorAll("a[data-linker-language-choice][hreflang]")).forEach(function (link) {
			var url = new URL(link.href, scope.location.href);
			if (url.origin === scope.location.origin) {
				link.href = selectedUrl(url).href;
			}
		});
	}

	function brandFromLocation() {
		var brand = new URLSearchParams(scope.location.search).get("brand");
		return cards.some(function (card) { return card.kind === "document" && card.brand === brand; }) ? brand : "all";
	}

	function typeFromLocation() {
		var type = new URLSearchParams(scope.location.search).get("type");
		return slice.call(root.querySelectorAll("[data-library-filters] button[data-library-type]")).some(function (chip) {
			return chip.getAttribute("data-library-type") === type;
		}) ? type : "all";
	}

	/** The cards: their rows, their count, their pager and their soft empty. */
	var cards = slice.call(root.querySelectorAll("[data-library-card]")).map(function (element) {
		var title = element.querySelector(".linker-library-card-title");
		return {
			el: element,
			kind: element.getAttribute("data-library-kind") || "",
			id: element.id,
			title: title ? title.textContent : "",
			rowsWrap: element.querySelector(".linker-library-rows"),
			count: element.querySelector("[data-library-card-count]"),
			rows: slice.call(element.querySelectorAll("[data-library-item], li[data-t]")),
			total: Number(element.dataset.libraryTotal || 0),
			brand: element.id.replace(/^linker-library-docs-/, ""),
			pager: null,
			empty: null,
		};
	});

	function compactCode(value) {
		return normalize(value).replace(/[-\s]/g, "");
	}

	var index = [];
	var questions = [];
	var documents = [];

	function addRow(card, row, position) {
		var doc = card.kind === "document";
		if (doc) {
			row.classList.add("linker-library-doc");
			row.setAttribute("data-library-item", "");
			row.dataset.libraryType = row.dataset.t;
			row.dataset.libraryBrand = card.brand;
			var pdf = row.querySelector("a");
			pdf.classList.add("linker-library-dl", "linker-library-doc-title");
			pdf.dataset.docKind = row.dataset.t;
			pdf.dataset.docBrand = card.title;
		}
		var title = row.querySelector(".linker-library-qa-q, .linker-library-doc-title");
		row.dataset.libraryPosition = position;
		row.dataset.libraryOrder = index.length;
		var hit = {
			el: row, card: card, order: index.length, kind: card.kind, type: row.dataset.t || "",
			group: card.title, product: (row.querySelector(".linker-library-qa-product") || {}).textContent || "",
			title: title ? title.textContent : row.textContent, text: row.textContent, products: [], skus: [],
		};
		index.push(hit);
		(doc ? documents : questions).push(hit);
	}
	cards.forEach(function (card) { card.rows.forEach(function (row, pos) { addRow(card, row, pos); }); });
	var fullFaqCount = cards.filter(function (card) { return card.kind !== "document"; }).reduce(function (n, card) { return n + (card.total || card.rows.length); }, 0);
	var totals = { faq: fullFaqCount, documents: documents.length, all: fullFaqCount + documents.length };

	function addAnswer(card, answer) {
		var row = document.createElement("details");
		row.className = "linker-library-qa";
		row.setAttribute("data-library-item", "");
		row.innerHTML = '<summary class="linker-library-qa-head"><span class="linker-library-qa-product"></span><span class="linker-library-qa-q"></span></summary><div class="linker-library-qa-a"><p></p><p class="linker-library-qa-source"><a></a></p></div>';
		row.querySelector(".linker-library-qa-product").textContent = answer.product;
		row.querySelector(".linker-library-qa-q").textContent = answer.question;
		row.querySelector(".linker-library-qa-a p").textContent = answer.answer;
		var reference = row.querySelector(".linker-library-qa-source");
		reference.firstChild.href = answer.url;
		reference.firstChild.textContent = answer.product;
		if (answer.source) {
			var source = document.createElement("a");
			source.href = answer.source_url;
			source.textContent = answer.source;
			source.dataset.docKind = "document";
			source.dataset.docBrand = card.title;
			reference.append(" — ", source);
		}
		addRow(card, row, card.rows.length);
		card.rows.push(row);
		card.rowsWrap.insertBefore(row, card.pager);
	}

	function loadIndex() {
		if (indexRequest) return indexRequest;
		indexFailed = false;
		if (resultCount) resultCount.setAttribute("aria-busy", "true");
		var controller = new scope.AbortController();
		var deadline = scope.setTimeout(function () { controller.abort(); }, 15000);
		indexRequest = scope.fetch(config.indexUrl, {credentials: "omit", signal: controller.signal}).then(function (response) {
			if (!response.ok) throw new Error(String(response.status));
			return response.json();
		}).then(function (payload) {
			if (!root.isConnected) return false;
			if (controller.signal.aborted || !payload.skus || !payload.extraFaqs) throw new Error("incomplete_index");
			documents.forEach(function (hit) {
				var link = hit.el.querySelector(".linker-library-dl");
				var names = payload.skus[link.href] || [];
				hit.products = names;
				hit.skus = names.map(function (name) { return {code: compactCode(name), product: name}; });
				hit.text += " " + names.join(" ");
			});
			cards.forEach(function (card) {
				(payload.extraFaqs[card.id] || []).forEach(function (answer) { addAnswer(card, answer); });
			});
			indexReady = true;
			if (resultCount) resultCount.setAttribute("aria-busy", "false");
			applySearch();
			return true;
		}).catch(function () {
			indexRequest = null;
			if (!root.isConnected) return false;
			indexFailed = true;
			if (resultCount) resultCount.setAttribute("aria-busy", "false");
			if (state.q.trim()) renderSearch();
			return false;
		}).finally(function () {
			scope.clearTimeout(deadline);
		});
		if (state.q.trim()) renderSearch();
		return indexRequest;
	}

	/* ---------- small helpers ---------- */

	/** A translated label of the page's config, with the count substituted. */
	function label(key, value) {
		var text = String(i18n[key] == null ? "" : i18n[key]);
		if (value == null) {
			return text;
		}
		return text.indexOf("%d") === -1 ? text + " " + value : text.replace("%d", String(value));
	}

	function plural(keyOne, keyOther, value) {
		return label(value === 1 ? keyOne : keyOther, value);
	}

	function countOf(node, value) {
		if (node) {
			node.textContent = String(value);
		}
	}

	/** Rows a card currently shows (the type filter already applied). */
	function visibleRows(card) {
		return card.rows.filter(function (row) {
			return !row.hasAttribute("data-library-filtered");
		});
	}

	/** Match the missing words to one associated product's Woo code. */
	function skuProduct(hit, query) {
		var missing = terms(query).filter(function (word) {
			return !matches(hit.text, word);
		}).map(compactCode);
		var match = missing.length && hit.skus.find(function (sku) {
			return missing.every(function (word) {
				return word && sku.code.includes(word);
			});
		});
		return match ? match.product : "";
	}

	function hitMatches(hit, query) {
		return matches(hit.text, query) || Boolean(skuProduct(hit, query));
	}

	/** Explain a hit whose missing query terms occur in a related product. */
	function matchedProduct(hit, query) {
		var missing = terms(query).filter(function (term) {
			return !matches(hit.el.textContent, term);
		});
		return skuProduct(hit, query) || (missing.length ? hit.products.filter(function (product) {
			return matches(product, missing.join(" "));
		})[0] || "" : "");
	}

	/** A row's clone with the query marked, for the flat result list. */
	function cloneRow(hit, query) {
		var clone = hit.el.cloneNode(true);
		clone.removeAttribute("hidden");
		if (clone.tagName === "DETAILS") {
			clone.open = !!state.open[hit.order];
			var question = clone.querySelector(".linker-library-qa-q");
			if (question && query && !matches(question.textContent, query)) {
				var where = document.createElement("span");
				where.className = "linker-library-qa-where";
				where.textContent = label("inAnswer");
				question.after(where);
			}
		}
		var product = matchedProduct(hit, query);
		if (product && i18n.coversProduct) {
			var covers = document.createElement("small");
			covers.className = "linker-library-doc-covers";
			covers.textContent = label("coversProduct").replace("%s", function () { return product; });
			clone.appendChild(covers);
		}
		mark(clone, query);
		return clone;
	}

	/** Wraps the query's matches of a subtree in <mark>. */
	function mark(node, query) {
		if (!node || !query || !terms(query).length) {
			return node;
		}
		var walker = scope.document.createTreeWalker(node, 4);
		var texts = [];
		while (walker.nextNode()) {
			texts.push(walker.currentNode);
		}
		texts.forEach(function (text) {
			var ranges = highlightRanges(text.nodeValue, query);
			if (!ranges.length) {
				return;
			}
			var fragment = scope.document.createDocumentFragment();
			var cursor = 0;
			ranges.forEach(function (range) {
				fragment.appendChild(scope.document.createTextNode(text.nodeValue.slice(cursor, range[0])));
				var element = scope.document.createElement("mark");
				element.textContent = text.nodeValue.slice(range[0], range[1]);
				fragment.appendChild(element);
				cursor = range[1];
			});
			fragment.appendChild(scope.document.createTextNode(text.nodeValue.slice(cursor)));
			text.parentNode.replaceChild(fragment, text);
		});
		return node;
	}

	function clear(node) {
		while (node && node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function readConfig() {
		var node = scope.document.getElementById("linker-library-config");
		if (!node) {
			return null;
		}
		try {
			return JSON.parse(node.textContent || "{}");
		} catch (error) {
			return null;
		}
	}

	function prefersReduced() {
		return typeof scope.matchMedia === "function" && scope.matchMedia("(prefers-reduced-motion: reduce)").matches;
	}

	/* ---------- the tabs ---------- */

	function tabCount(tab) {
		return root.querySelector("#linker-library-tab-" + tab + " .linker-library-n");
	}

	function setTab(tab, options) {
		var next = tab === "documents" ? "documents" : "faq";

		var activePanel;
		state.tab = next;
		tabs.forEach(function (element) {
			var on = element.getAttribute("data-library-tab") === next;
			element.setAttribute("aria-selected", on ? "true" : "false");
			element.tabIndex = on ? 0 : -1;
		});
		panels.forEach(function (panel) {
			panel.hidden = !!state.q.trim() || panel.getAttribute("data-library-panel") !== next;
			if (panel.getAttribute("data-library-panel") === next) {
				activePanel = panel;
			}
		});
		slice.call(root.querySelectorAll("[data-library-nav]")).forEach(function (group) {
			group.hidden = group.getAttribute("data-library-nav") !== next;
		});
		if (options && options.url) {
			scope.history.replaceState(
				null,
				"",
				tabUrl(scope.location.pathname, scope.location.search, options.keepHash ? scope.location.hash : "", next)
			);
		}
		if (state.q.trim()) {
			// Searching: the tab picks the half of the match set the flat list
			// shows, from its first page.
			state.searchPage = 1;
			renderSearch();
		}
		if (options && options.url && options.reveal !== false) {
			// The pinned tab bar's rect no longer locates the content's start.
			// Reveal the new non-sticky list only when its start is offscreen.
			revealReaderStart(state.q.trim() ? resultsHost() : activePanel);
		}
		markActive();
		syncSelection(options && options.url);
	}

	/* ---------- cards: pagination and the soft empty ---------- */

	function pagerFor(card) {
		if (!card.pager) {
			card.pager = scope.document.createElement("nav");
			card.pager.className = "linker-library-pager";
			card.rowsWrap.appendChild(card.pager);
		}
		return card.pager;
	}

	function renderPager(card, page, pages) {
		var pager = pagerFor(card);
		clear(pager);
		if (pages <= 1) {
			return;
		}
		pager.setAttribute("aria-label", label("pages"));
		function button(text, value, current) {
			var node = scope.document.createElement("button");
			node.type = "button";
			node.setAttribute("data-library-page", String(value));
			node.setAttribute("data-library-list", card.id);
			if (current) {
				node.setAttribute("aria-current", "page");
			}
			if (value === "prev") {
				node.disabled = page <= 1;
			}
			if (value === "next") {
				node.disabled = page >= pages;
			}
			node.textContent = text;
			return node;
		}
		pager.appendChild(button(label("previous"), "prev", false));
		var previous = 0;
		pageWindow(page, pages).forEach(function (number) {
			if (previous && number - previous > 1) {
				var gap = scope.document.createElement("span");
				gap.className = "linker-library-gap";
				gap.setAttribute("aria-hidden", "true");
				gap.textContent = "…";
				pager.appendChild(gap);
			}
			previous = number;
			pager.appendChild(button(String(number), number, number === page));
		});
		pager.appendChild(button(label("next"), "next", false));
	}

	function renderCard(card) {
		var rows = visibleRows(card);
		var size = card.kind === "answer" ? (config.faqPageSize || pageSize) : card.kind === "trade" ? Math.max(1, rows.length) : pageSize;
		var window_ = paginate(rows, state.pages[card.id] || 1, size);
		state.pages[card.id] = window_.page;
		var shown = {};
		window_.items.forEach(function (row) {
			shown[row.getAttribute("data-library-position")] = true;
		});
		card.rows.forEach(function (row) {
			var visible = !row.hasAttribute("data-library-filtered") && shown[row.getAttribute("data-library-position")];
			if (visible) {
				row.removeAttribute("hidden");
			} else {
				row.setAttribute("hidden", "");
			}
		});
		var count = card.kind === "answer" && !indexReady ? card.total || rows.length : rows.length;
		countOf(card.count, count);
		renderPager(card, window_.page, Math.max(1, Math.ceil(count / size)));
		if (card.empty) {
			card.empty.hidden = rows.length > 0 || card.kind !== "document";
		}
	}

	function renderCards() {
		cards.forEach(renderCard);
	}

	/* ---------- the type chips ---------- */

	function setType(type) {
		state.type = type || "all";
		updateQuestions();
		updateFilterCounts(state.q);
		// The rows carry `data-library-type` too (it is what they are filtered
		// by); aria-pressed is the chips' alone, so the selector is scoped to
		// the container the fragments print them in.
		slice.call(root.querySelectorAll("[data-library-filters] [data-library-type]")).forEach(function (chip) {
			chip.setAttribute("aria-pressed", chip.getAttribute("data-library-type") === state.type ? "true" : "false");
		});
		cards.forEach(function (card) {
			if (card.kind !== "document") {
				return;
			}
			card.el.hidden = state.brand !== "all" && card.brand !== state.brand;
			card.rows.forEach(function (row) {
				var on = state.type === "all" || row.dataset.t === state.type;
				if (on) {
					row.removeAttribute("data-library-filtered");
				} else {
					row.setAttribute("data-library-filtered", "");
				}
			});
			state.pages[card.id] = 1;
			// The rail and the chip row count what the filter leaves, the way
			// the prototype's own rail did.
			var visible = visibleRows(card).length;
			slice.call(root.querySelectorAll('[data-library-spy-link][href="#' + card.id + '"]')).forEach(function (link) {
				countOf(link.querySelector(".linker-library-n"), visible);
				link.classList.toggle("is-dim", visible === 0);
			});
		});
		renderCards();
		syncSelection(true);
		if (state.q.trim()) {
			state.searchPage = 1;
			state.suggestIndex = -1;
			renderSearch();
			renderSuggestions();
		}
	}

	/* ---------- the search ---------- */

	function resultsHost() {
		var host = root.querySelector("[data-library-results]");
		if (!host) {
			host = scope.document.createElement("div");
			host.className = "linker-library-results";
			host.setAttribute("data-library-results", "");
			host.hidden = true;
			main.insertBefore(host, main.firstChild);
		}
		return host;
	}

	/** Keep the original controls reachable while the document panel is hidden. */
	function placeFilters(withResults, host) {
		if (!filters || !filterHome) {
			return;
		}
		if (withResults && main && host) {
			if (filters.parentNode !== main || filters.nextSibling !== host) {
				main.insertBefore(filters, host);
			}
		} else if (filters.parentNode !== filterHome) {
			filterHome.insertBefore(filters, filterFollowing);
		}
	}

	function matchesType(hit) {
		return hit.kind !== "document" || ((state.type === "all" || hit.type === state.type) && (state.brand === "all" || hit.card.brand === state.brand));
	}

	/** Type counts describe the current query before choosing a document type. */
	function updateFilterCounts(query) {
		if (!filters) {
			return;
		}
		var incomplete = query.trim() && !indexReady;
		var hits = documents.filter(function (hit) {
			return hitMatches(hit, query);
		});
		slice.call(filters.querySelectorAll("button[data-library-type]")).forEach(function (chip) {
			var type = chip.getAttribute("data-library-type");
			countOf(chip.querySelector(".linker-library-n"), incomplete ? indexPlaceholder() : hits.filter(function (hit) {
				return (type === "all" || hit.type === type) && (state.brand === "all" || hit.card.brand === state.brand);
			}).length);
		});
		slice.call(filters.querySelectorAll("button[data-library-brand]")).forEach(function (chip) {
			var brand = chip.dataset.libraryBrand;
			chip.setAttribute("aria-pressed", String(brand === state.brand));
			countOf(chip.querySelector(".linker-library-n"), incomplete ? indexPlaceholder() : hits.filter(function (hit) {
				return (brand === "all" || hit.card.brand === brand) && (state.type === "all" || hit.type === state.type);
			}).length);
		});
	}

	/** The hits of a query: every matching row, best match first. */
	function searchHits(query) {
		var hits = index.filter(function (hit) {
			return matchesType(hit) && hitMatches(hit, query);
		});
		hits.sort(function (a, b) {
			return score(b.title, b.text, query) - score(a.title, a.text, query) || a.order - b.order;
		});
		return hits;
	}

	/** Whether a hit is the tab's: documents belong to the documents tab. */
	function inTab(hit, tab) {
		return tab === "documents" ? hit.kind === "document" : hit.kind !== "document";
	}

	/** A tab's share of a query's hits, best match first. */
	function hitsOfTab(query, tab) {
		return searchHits(query).filter(function (hit) {
			return inTab(hit, tab);
		});
	}

	function topHits(pool, query) {
		var hits = pool.filter(function (hit) {
			return matchesType(hit) && hitMatches(hit, query);
		});
		hits.sort(function (a, b) {
			return score(b.title, b.text, query) - score(a.title, a.text, query) || a.order - b.order;
		});
		return hits.slice(0, 6);
	}

	function hitKind(hit) {
		return hit.kind === "document" ? label("document") : hit.kind === "trade" ? label("trade") : label("answer");
	}

	function genieQuestion(query) {
		var selected = [];
		["brand", "type"].forEach(function (key) {
			if (!filters || state[key] === "all") return;
			var attribute = "data-library-" + key;
			var button = slice.call(filters.querySelectorAll("button[" + attribute + "]")).find(function (item) {
				return item.getAttribute(attribute) === state[key];
			});
			if (!button) return;
			var copy = button.cloneNode(true);
			var count = copy.querySelector(".linker-library-n");
			if (count) count.remove();
			selected.push(copy.textContent.trim());
		});
		return [query, selected.join(" · ")].filter(Boolean).join("\n");
	}

	function updateQuestions() {
		slice.call(scope.document.querySelectorAll('.linker-genie-chip[data-page-type="faq"][data-ask-message]')).forEach(function (chip) {
			if (!chip.dataset.libraryQuestion) chip.dataset.libraryQuestion = chip.dataset.askMessage;
			chip.dataset.askMessage = genieQuestion(chip.dataset.libraryQuestion);
		});
	}

	function genieAction(query) {
		var link = scope.document.createElement("a");
		link.className = "linker-library-genie";
		link.setAttribute("data-linker-genie-open", "");
		link.setAttribute("data-page-type", "faq");
		var message = genieQuestion(query);
		var address = new URL(genieUrl, scope.location.href);
		address.searchParams.set("q", message);
		link.href = address.href;
		link.textContent = label("askGenie");
		link.setAttribute("data-ask-message", message);
		return link;
	}

	function otherTab() {
		return state.tab === "documents" ? "faq" : "documents";
	}

	function showOtherTab() {
		closeSuggestions();
		setTab(otherTab(), {url: true});
	}

	function emptyResult(query) {
		var ledger = scope.document.createElement("div");
		ledger.className = "linker-library-ledger";
		var empty = scope.document.createElement("div");
		empty.className = "linker-library-empty";
		var matchesElsewhere = hitsOfTab(query, otherTab()).length;
		if (matchesElsewhere) {
			var button = scope.document.createElement("button");
			button.type = "button";
			button.className = "linker-library-chip";
			button.textContent = label(otherTab() === "documents" ? "documents" : "questions", matchesElsewhere);
			button.addEventListener("click", showOtherTab);
			empty.appendChild(button);
		} else {
			var text = scope.document.createElement("p");
			text.textContent = label("empty");
			empty.appendChild(text);
			empty.appendChild(genieAction(query));
		}
		ledger.appendChild(empty);
		return ledger;
	}

	function indexPlaceholder() {
		return indexFailed ? "—" : "…";
	}

	function retryNotice(retryAction) {
		var notice = scope.document.createElement("div");
		notice.className = "linker-library-pager";
		notice.setAttribute("role", "alert");
		notice.textContent = label("indexError");
		var retry = scope.document.createElement("button");
		retry.type = "button";
		retry.setAttribute("data-library-retry", "");
		retry.textContent = label("retry");
		retry.addEventListener("click", retryAction);
		notice.appendChild(retry);
		return notice;
	}

	function renderSearch() {
		var query = state.q.trim();
		// The list is the active tab's half of the hits (the tab's own count is
		// that half's size), and the field's counter is the whole match set.
		var hits = hitsOfTab(query, state.tab);
		var host = resultsHost();
		updateFilterCounts(query);
		placeFilters(state.tab === "documents", host);
		var window_ = paginate(hits, state.searchPage, pageSize);
		state.searchPage = window_.page;
		clear(host);
		if (indexFailed) host.appendChild(retryNotice(loadIndex));
		if (!hits.length) {
			if (indexReady) host.appendChild(emptyResult(query));
		} else {
			if (isQuestion(query)) {
				var bar = scope.document.createElement("div");
				bar.className = "linker-library-ask-bar";
				bar.appendChild(genieAction(query));
				host.appendChild(bar);
			}
			var ledger = scope.document.createElement("div");
			ledger.className = "linker-library-ledger";
			window_.items.forEach(function (hit) {
				var row = scope.document.createElement("div");
				row.className = "linker-library-hit";
				var eye = scope.document.createElement("p");
				eye.className = "linker-library-hit-eye";
				eye.textContent = hit.group + " · " + hitKind(hit);
				row.appendChild(eye);
				row.appendChild(cloneRow(hit, query));
				ledger.appendChild(row);
			});
			host.appendChild(ledger);
			if (window_.pages > 1) {
				renderPager({ rowsWrap: host, id: "search", pager: null }, window_.page, window_.pages);
			}
		}
		host.hidden = false;
		if (!indexReady) {
			countOf(resultCount, indexFailed ? indexPlaceholder() : label("indexLoading"));
			countOf(tabCount("faq"), indexPlaceholder());
			countOf(tabCount("documents"), indexPlaceholder());
			return;
		}
		countOf(resultCount, plural("resultsOne", "resultsOther", searchHits(query).length));
		countOf(tabCount("faq"), hitsOfTab(query, "faq").length);
		countOf(tabCount("documents"), hitsOfTab(query, "documents").length);
	}

	function resetCounts() {
		countOf(resultCount, label("onFile", totals.all));
		countOf(tabCount("faq"), totals.faq);
		countOf(tabCount("documents"), totals.documents);
	}

	/**
	 * Enter or leave the flat result list. Called from the input's own events
	 * and from a suggestion's activation — never from renderSuggestions(),
	 * which is why a cleared or abandoned query cannot reopen the dropdown.
	 */
	function applySearch() {
		var query = state.q.trim();
		state.rendering = true;
		if (query) {
			// Searching supersedes the earlier directory-scroll transaction.
			state.spyLock = 0;
			root.classList.add("is-searching");
			panels.forEach(function (panel) {
				panel.hidden = true;
			});
			slice.call(root.querySelectorAll("[data-library-nav]")).forEach(function (group) {
				group.hidden = true;
			});
			renderSearch();
		} else {
			root.classList.remove("is-searching");
			updateFilterCounts("");
			placeFilters(false);
			var host = root.querySelector("[data-library-results]");
			if (host) {
				host.hidden = true;
				clear(host);
			}
			resetCounts();
			renderCards();
			setTab(state.tab, { url: false });
		}
		state.rendering = false;
		if (clearButton) {
			clearButton.hidden = !query;
		}
		renderSuggestions();
		if (query) {
			keepResultsVisible();
		}
		markActive();
		syncSelection(true);
	}

	/* ---------- the suggestions ---------- */

	/**
	 * Renders the dropdown for the state it is in. It opens only when
	 * `state.suggestOpen` says so: a render that follows a click inside the
	 * input's own box, or a positional change, never reopens what the reader
	 * closed (the prototype's own rule).
	 */
	function renderSuggestions() {
		if (!suggestBox || !input) {
			return;
		}
		var query = state.q.trim();
		if (!state.suggestOpen || !query) {
			state.suggest = [];
			state.suggestIndex = -1;
			clear(suggestBox);
			suggestBox.hidden = true;
			input.setAttribute("aria-expanded", "false");
			input.removeAttribute("aria-activedescendant");
			return;
		}
		var groups = [
			{ hits: topHits(questions, query), name: label("questions") },
			{ hits: topHits(documents, query), name: label("documents") },
		];
		state.suggest = [];
		clear(suggestBox);
		groups.forEach(function (group) {
			if (!group.hits.length) {
				return;
			}
			var heading = scope.document.createElement("p");
			heading.className = "linker-library-sug-label";
			heading.textContent = group.name;
			suggestBox.appendChild(heading);
			group.hits.forEach(function (hit) {
				var item = scope.document.createElement("button");
				item.type = "button";
				item.className = "linker-library-sug";
				item.setAttribute("role", "option");
				item.setAttribute("data-library-suggest", String(state.suggest.length));
				item.id = "linker-library-sug-" + state.suggest.length;
				var text = scope.document.createElement("span");
				text.className = "linker-library-sug-text";
				text.textContent = hit.title;
				var meta = scope.document.createElement("span");
				meta.className = "linker-library-sug-meta";
				var product = hit.product || matchedProduct(hit, query);
				meta.textContent = hit.group + (product ? " · " + product : "") + " · " + hitKind(hit);
				item.appendChild(mark(text, query));
				item.appendChild(mark(meta, query));
				if (state.suggest.length === state.suggestIndex) {
					item.classList.add("is-active");
					item.setAttribute("aria-selected", "true");
				} else {
					item.setAttribute("aria-selected", "false");
				}
				suggestBox.appendChild(item);
				state.suggest.push(hit);
			});
		});
		if (!state.suggest.length) {
			state.suggestOpen = false;
			suggestBox.hidden = true;
			input.setAttribute("aria-expanded", "false");
			input.removeAttribute("aria-activedescendant");
			return;
		}
		suggestBox.hidden = false;
		input.setAttribute("aria-expanded", "true");
		if (state.suggestIndex >= 0 && state.suggest[state.suggestIndex]) {
			input.setAttribute("aria-activedescendant", "linker-library-sug-" + state.suggestIndex);
		} else {
			input.removeAttribute("aria-activedescendant");
		}
	}

	function closeSuggestions() {
		state.suggestOpen = false;
		state.suggestIndex = -1;
		renderSuggestions();
	}

	/** A suggestion's own move: a document opens, a question is shown in place. */
	function activateSuggestion(position) {
		var hit = state.suggest[position];
		if (!hit) {
			return;
		}
		closeSuggestions();
		if (hit.kind === "document") {
			var link = hit.el.querySelector(".linker-library-dl");
			if (link && /^https?:/i.test(link.href)) {
				scope.linkerTrack?.("datasheet_download", { brand: link.dataset.docBrand, doc_kind: link.dataset.docKind });
				scope.open(scope.linkerDocumentPreviewURL?.(link) || link.href, "_blank", "noopener");
			}
			return;
		}
		// The question: the search gives way to the tab that holds it.
		var position_ = Math.max(visibleRows(hit.card).indexOf(hit.el), 0);
		state.q = "";
		if (input) {
			input.value = "";
		}
		applySearch();
		setTab("faq", { url: true });
		state.pages[hit.card.id] = Math.floor(position_ / (hit.kind === "answer" ? config.faqPageSize || pageSize : pageSize)) + 1;
		renderCard(hit.card);
		state.open[hit.order] = true;
		hit.el.open = true;
		scope.requestAnimationFrame(function () {
			var summary = hit.el.querySelector("summary");
			if (summary) {
				summary.focus({ preventScroll: true });
			}
			scrollToElement(hit.el);
		});
	}

	/* ---------- anchors, the sticky stack and the spy ---------- */

	function readVar(name) {
		return scope.getComputedStyle(root).getPropertyValue(name);
	}

	/** The sticky stack's height, read off the page: header, tab bar, chip row. */
	function measureSticky() {
		var header = scope.document.getElementById("lc-header");
		var headerHeight = header ? Math.ceil(header.getBoundingClientRect().bottom) : 0;
		if (!headerHeight) {
			headerHeight = parseFloat(readVar("--ll-header-h")) || 0;
		}
		var bar = root.querySelector(".linker-library-tabbar");
		var barHeight = bar ? Math.ceil(bar.getBoundingClientRect().height) : 0;
		var chips = root.querySelector(".linker-library-chips");
		var chipsHeight =
			chips && !chips.hidden && scope.getComputedStyle(chips).display !== "none"
				? Math.ceil(chips.getBoundingClientRect().height)
				: 0;
		// Written only when the value moved: this runs from the scroll handler,
		// and an unconditional write would dirty the layout on every frame.
		var next = { header: headerHeight + "px", sticky: (barHeight || 48) + chipsHeight + "px" };
		if (next.header !== state.headerVar) {
			state.headerVar = next.header;
			root.style.setProperty("--ll-header-h", next.header);
		}
		if (next.sticky !== state.stickyVar) {
			state.stickyVar = next.sticky;
			root.style.setProperty("--ll-sticky", next.sticky);
		}
	}

	function stickyOffset() {
		measureSticky();
		return (parseFloat(readVar("--ll-header-h")) || 0) + (parseFloat(readVar("--ll-sticky")) || 0) + 12;
	}

	function scrollToElement(element) {
		if (!element) {
			return;
		}
		var top = element.getBoundingClientRect().top + scope.scrollY - stickyOffset();
		// "auto" inherits the page's CSS smooth scrolling, even for a reader
		// who requested reduced motion. An explicit instant move bypasses it.
		scope.scrollTo({ top: Math.max(0, top), behavior: prefersReduced() ? "instant" : "smooth" });
	}

	function revealReaderStart(element) {
		if (!element || element.hidden) {
			return;
		}
		var top = element.getBoundingClientRect().top;
		if (top < stickyOffset() || top >= scope.innerHeight) {
			scrollToElement(element);
		}
	}

	/** A shrinking result set must not leave its reader stranded in the footer. */
	function keepResultsVisible() {
		var host = root.querySelector("[data-library-results]");
		if (host && !host.hidden && host.getBoundingClientRect().bottom <= stickyOffset()) {
			scrollToElement(host);
		}
	}

	/** Native hash/history navigation selects content without replacing history. */
	function restoreLocation() {
		state.q = new URLSearchParams(scope.location.search).get("q") || "";
		state.brand = brandFromLocation();
		if (state.q) loadIndex();
		if (input) {
			input.value = state.q;
		}
		setTab(tabFromLocation(), { url: false, reveal: false });
		setType(typeFromLocation());
		applySearch();
		var target = hashTarget();
		if (target && !state.q.trim() && !target.closest("[hidden]")) {
			scrollToElement(target);
		} else if (state.q.trim()) {
			keepResultsVisible();
		}
		markActive();
	}

	/** Marks the rail and chip link of the card the reader is in. */
	function markActive() {
		if (state.rendering || (!state.q.trim() && Date.now() < state.spyLock)) {
			return;
		}
		var panel = root.querySelector('[data-library-panel="' + state.tab + '"]');
		var nodes = panel ? slice.call(panel.querySelectorAll("[data-library-spy]")).filter(function (node) {
			return !node.closest("[hidden]") && node.getClientRects().length > 0;
		}) : [];
		var line = stickyOffset() + 24;
		var current = nodes[0];
		nodes.forEach(function (node) {
			if (node.getBoundingClientRect().top <= line) {
				current = node;
			}
		});
		markCurrent(current);
	}

	/** Explicit navigation names its destination while animation locks the spy. */
	function markCurrent(current) {
		var id = current ? current.id : "";
		var zone = current ? current.getAttribute("data-library-zone") || "" : "";
		slice.call(root.querySelectorAll("[data-library-spy-link]")).forEach(function (link) {
			var href = (link.getAttribute("href") || "").slice(1);
			var linkZone = link.getAttribute("data-library-zone") || "";
			var on = href === id || (linkZone !== "" && linkZone === zone);
			link.classList.toggle("is-active", on);
			if (on && href === id) {
				link.setAttribute("aria-current", "location");
			} else {
				link.removeAttribute("aria-current");
			}
		});
	}

	/* ---------- wiring ---------- */

	function prepare() {
		cards.forEach(function (card) {
			if (card.kind !== "document") {
				return;
			}
			card.empty = scope.document.createElement("p");
			card.empty.className = "linker-library-empty-soft";
			card.empty.textContent = label("emptySoft");
			card.empty.hidden = true;
			card.rowsWrap.appendChild(card.empty);
		});
	}

	function movedPage(list, raw) {
		var current = list === "search" ? state.searchPage : state.pages[list] || 1;
		return raw === "prev" ? current - 1 : raw === "next" ? current + 1 : Number(raw);
	}

	function bind() {
		if (input) {
			input.addEventListener("input", function () {
				loadIndex();
				var value = input.value;
				if (value !== state.q) {
					state.searchPage = 1;
					state.suggestIndex = -1;
				}
				state.q = value;
				state.suggestOpen = !!value.trim();
				applySearch();
			});
			input.addEventListener("focusin", function () {
				loadIndex();
				if (state.q.trim() && !state.suggestOpen) {
					state.suggestOpen = true;
					renderSuggestions();
				}
			});
			input.addEventListener("keydown", function (event) {
				if (event.key === "ArrowDown" || event.key === "ArrowUp") {
					if (!state.q.trim()) {
						return;
					}
					event.preventDefault();
					if (!state.suggestOpen) {
						state.suggestOpen = true;
						renderSuggestions();
					}
					var total = state.suggest.length;
					if (!total) {
						return;
					}
					var step = event.key === "ArrowDown" ? 1 : -1;
					state.suggestIndex =
						state.suggestIndex < 0
							? step > 0
								? 0
								: total - 1
							: (state.suggestIndex + step + total) % total;
					renderSuggestions();
					var row = scope.document.getElementById("linker-library-sug-" + state.suggestIndex);
					if (row && row.scrollIntoView) {
						row.scrollIntoView({ block: "nearest" });
					}
					return;
				}
				if (event.key === "Enter") {
					if (state.suggestIndex >= 0) {
						event.preventDefault();
						activateSuggestion(state.suggestIndex);
						return;
					}
					var asked = state.q.trim();
					function askGenie() {
						closeSuggestions();
						scope.dispatchEvent(new scope.CustomEvent("linker-genie-ask", {
							detail: { message: genieQuestion(asked), opener: input },
						}));
					}
					if (isQuestion(asked)) {
						event.preventDefault();
						askGenie();
					} else if (asked.length >= 2 && !hitsOfTab(asked, state.tab).length) {
						event.preventDefault();
						loadIndex().then(function (ok) {
							if (!ok || state.q.trim() !== asked || hitsOfTab(asked, state.tab).length) return;
							if (hitsOfTab(asked, otherTab()).length) showOtherTab();
							else askGenie();
						});
					}
					return;
				}
				if (event.key === "Escape" && state.q.trim()) {
					// The dropdown closes; the query stays (the prototype's own
					// rule — Escape dismisses the overlay, not the search).
					event.preventDefault();
					closeSuggestions();
				}
			});
		}
		root.addEventListener("click", function (event) {
			var target = event.target;
			if (!target || !target.closest) {
				return;
			}
			var cleared = target.closest("[data-library-clear]");
			if (cleared) {
				event.preventDefault();
				state.q = "";
				state.searchPage = 1;
				if (input) {
					input.value = "";
					input.focus();
				}
				closeSuggestions();
				applySearch();
				return;
			}
			var suggestion = target.closest("[data-library-suggest]");
			if (suggestion) {
				event.preventDefault();
				activateSuggestion(Number(suggestion.getAttribute("data-library-suggest")));
				return;
			}
			var tab = target.closest("[data-library-tab]");
			if (tab) {
				event.preventDefault();
				setTab(tab.getAttribute("data-library-tab"), { url: true });
				return;
			}
			var brand = target.closest("button[data-library-brand]");
			if (brand) {
				state.brand = brand.dataset.libraryBrand;
				setType(state.type);
				return;
			}
			var chip = target.closest("[data-library-type]");
			if (chip && chip.tagName === "BUTTON") {
				event.preventDefault();
				setType(chip.getAttribute("data-library-type"));
				return;
			}
			var page = target.closest("[data-library-page]");
			if (page && !page.disabled) {
				event.preventDefault();
				var list = page.getAttribute("data-library-list");
				var next = movedPage(list, page.getAttribute("data-library-page"));
				if (next > 1 && !indexReady && list.startsWith("linker-library-answers-")) {
					loadIndex().then(function (ok) {
						if (!root.isConnected || state.q.trim()) return;
						var pager = scope.document.getElementById(list).querySelector(".linker-library-pager");
						var requested = pager.querySelector('[data-library-page="' + next + '"]');
						if (!requested) return;
						if (ok) {
							requested.click();
						} else if (!pager.querySelector("[data-library-retry]")) {
							pager.appendChild(retryNotice(function () { requested.click(); }));
						}
					});
					return;
				}
				if (list === "search") {
					state.searchPage = next;
					renderSearch();
				} else {
					state.pages[list] = next;
					var card = cards.filter(function (candidate) {
						return candidate.id === list;
					})[0];
					if (card) {
						renderCard(card);
					}
				}
				var anchor = list === "search" ? root.querySelector("[data-library-results]") : scope.document.getElementById(list);
				var first = anchor && anchor.querySelector("[data-library-item]:not([hidden])");
				var action = first && first.querySelector("summary, .linker-library-dl");
				if (action) {
					action.focus({ preventScroll: true });
				}
				var bar = root.querySelector(".linker-library-tabbar");
				if (anchor && bar && anchor.getBoundingClientRect().top < bar.getBoundingClientRect().bottom) {
					scrollToElement(anchor);
				}
				return;
			}
			var link = target.closest("a[data-library-spy-link]");
			if (link) {
				var id = (link.getAttribute("href") || "").slice(1);
				var element = scope.document.getElementById(id);
				if (!element) {
					return;
				}
				event.preventDefault();
				scope.history.replaceState(null, "", scope.location.pathname + scope.location.search + "#" + id);
				state.spyLock = Date.now() + 900;
				markCurrent(element);
				scrollToElement(element);
			}
		});
		root.addEventListener("keydown", function (event) {
			if ((event.key !== "ArrowRight" && event.key !== "ArrowLeft") || !event.target.closest) {
				return;
			}
			var tab = event.target.closest("[data-library-tab]");
			if (!tab) {
				return;
			}
			event.preventDefault();
			var position = tabs.indexOf(tab);
			var next = tabs[position + (event.key === "ArrowRight" ? 1 : -1)];
			if (next) {
				next.focus();
				setTab(next.getAttribute("data-library-tab"), { url: true });
			}
		});
		root.addEventListener(
			"toggle",
			function (event) {
				if (state.rendering) {
					// The render's own open/close, not the reader's.
					return;
				}
				var node = event.target;
				if (!node.classList || !node.classList.contains("linker-library-qa") || !node.hasAttribute("data-library-order")) {
					return;
				}
				var hit = index[Number(node.getAttribute("data-library-order"))];
				if (hit) {
					state.open[hit.order] = !!node.open;
				}
			},
			true
		);
		scope.document.addEventListener(
			"pointerdown",
			function (event) {
				if (!state.suggestOpen || !event.target.closest) {
					return;
				}
				if (event.target.closest(".linker-library-searchbox")) {
					return;
				}
				closeSuggestions();
			},
			true
		);
		scope.addEventListener(
			"scroll",
			function () {
				markActive();
			},
			{ passive: true }
		);
		scope.addEventListener("resize", function () {
			measureSticky();
		});
		scope.addEventListener("hashchange", restoreLocation);
		scope.addEventListener("popstate", restoreLocation);
	}

	function start() {
		var help = root.querySelector(".lk-library-help");
		if (help && typeof scope.matchMedia === "function") {
			var wide = scope.matchMedia("(min-width: 1000px)");
			help.open = wide.matches;
			wide.addEventListener("change", function () { help.open = wide.matches; });
		}
		state.brand = brandFromLocation();
		if (state.q) loadIndex();
		root.classList.add("is-enhanced");
		if (search) {
			search.hidden = false;
		}
		if (filters) {
			filters.hidden = false;
		}
		prepare();
		bind();
		measureSticky();
		setTab(state.tab, { url: false });
		resetCounts();
		setType(typeFromLocation());
		if (input) {
			input.value = state.q;
		}
		applySearch();
		var target = hashTarget();
		if (target && !target.closest("[hidden]")) {
			scrollToElement(target);
		}
		markActive();
	}

	start();
})(typeof window !== "undefined" ? window : globalThis);
