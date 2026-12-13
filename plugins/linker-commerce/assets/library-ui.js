/**
 * The FAQ + document library's interaction layer (/faq-download/).
 *
 * The server prints all download links and the first page of cited answers.
 * Searching or paging fetches the remaining answers and model aliases once.
 * The same index powers the filters, suggestions and linked result rows.
 */
(function (scope) {
	"use strict";

	if (!scope.document && typeof module !== "undefined" && module.exports) {
		module.exports = require("./library-index.js");
		return;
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

	var root = scope.document.getElementById("linker-faq-page");
	if (!root) {
		return;
	}

	var config = readConfig();
	var library = scope.linkerLibrary;
	if (!config || !library?.createReader || !library.createResults || !library.createIndex) {
		// Cached HTML may reference just the entry. Leave both native panels
		// and all download links available, hiding only inactive controls.
		root.querySelectorAll(".linker-library-search, [data-library-filters]").forEach(function (node) {
			node.hidden = true;
		});
		return;
	}
	const {PAGE_SIZE, tabFromSearch, tabUrl} = library;
	var slice = Array.prototype.slice;
	var i18n = config.i18n || {};
	var pageSize = config.pageSize || PAGE_SIZE;

	var tabs = slice.call(root.querySelectorAll("[data-library-tab]"));
	var panels = slice.call(root.querySelectorAll("[data-library-panel]"));
	var search = root.querySelector(".linker-library-search");
	var input = root.querySelector(".linker-library-q");
	var clearButton = root.querySelector("[data-library-clear]");
	var resultCount = root.querySelector("#linker-library-result-count");
	var filters = root.querySelector("[data-library-filters]");
	var register = library.createIndex(root, config);
	var cards = register.cards;
	var indexRequest;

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
		ready: false,
		failed: false,
		tab: "documents",
		q: "",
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

	/** A translated label of the page's config, with the count substituted. */
	function label(key, value) {
		var text = String(i18n[key] == null ? "" : i18n[key]);
		if (value == null) {
			return text;
		}
		return text.indexOf("%d") === -1 ? text + " " + value : text.replace("%d", String(value));
	}

	var view = {root, state, config, pageSize, register, label, input, filters, resultCount};
	var reader = library.createReader(view);
	var results = library.createResults(view, reader, {setTab, loadIndex, applySearch, afterIndex});

	function loadIndex() {
		if (indexRequest) return indexRequest;
		var retrying = state.failed;
		state.failed = false;
		if (resultCount) resultCount.setAttribute("aria-busy", "true");
		indexRequest = register.load().then(function (ok) {
			if (!root.isConnected) return false;
			if (resultCount) resultCount.setAttribute("aria-busy", "false");
			state.ready = ok;
			state.failed = !ok;
			if (ok) {
				applySearch();
			} else {
				indexRequest = null;
				if (state.q.trim()) results.renderSearch();
			}
			return ok;
		});
		if (retrying && state.q.trim()) results.renderSearch();
		return indexRequest;
	}

	function renderTabs() {
		var next = state.tab;
		var searching = !!state.q.trim();
		var activePanel;
		tabs.forEach(function (element) {
			var on = element.getAttribute("data-library-tab") === next;
			element.setAttribute("aria-selected", on ? "true" : "false");
			element.tabIndex = on ? 0 : -1;
		});
		panels.forEach(function (panel) {
			panel.hidden = searching || panel.getAttribute("data-library-panel") !== next;
			if (panel.getAttribute("data-library-panel") === next) {
				activePanel = panel;
			}
		});
		slice.call(root.querySelectorAll("[data-library-nav]")).forEach(function (group) {
			group.hidden = searching || group.getAttribute("data-library-nav") !== next;
		});
		return activePanel;
	}

	function setTab(tab, options) {
		state.tab = tab === "documents" ? "documents" : "faq";
		var activePanel = renderTabs();
		if (options && options.url) {
			scope.history.replaceState(
				null,
				"",
				tabUrl(scope.location.pathname, scope.location.search, options.keepHash ? scope.location.hash : "", state.tab)
			);
		}
		if (state.q.trim()) {
			// Searching: the tab picks the half of the match set the flat list
			// shows, from its first page.
			state.searchPage = 1;
			results.renderSearch();
		}
		if (options && options.url && options.reveal !== false) {
			// The pinned tab bar's rect no longer locates the content's start.
			// Reveal the new non-sticky list only when its start is offscreen.
			reader.revealReaderStart(state.q.trim() ? results.resultsHost() : activePanel);
		}
		reader.markActive();
		syncSelection(options && options.url);
	}

	function setType(type) {
		state.type = type || "all";
		results.updateQuestions();
		reader.filterCards();
		if (!state.q.trim()) {
			reader.renderCards();
			results.updateFilterCounts();
		}
		syncSelection(true);
		if (state.q.trim()) {
			state.searchPage = 1;
			state.suggestIndex = -1;
			results.renderSearch();
			results.renderSuggestions();
		}
	}

	/**
	 * Enter or leave the flat result list. Called from the input's own events
	 * and from a suggestion's activation — never from results.renderSuggestions(),
	 * which is why a cleared or abandoned query cannot reopen the dropdown.
	 */
	function applySearch() {
		var query = state.q.trim();
		state.rendering = true;
		root.classList.toggle("is-searching", !!query);
		renderTabs();
		if (query) {
			state.spyLock = 0;
			results.renderSearch();
		} else {
			results.reset();
			reader.renderCards();
		}
		state.rendering = false;
		if (clearButton) {
			clearButton.hidden = !query;
		}
		results.renderSuggestions();
		if (query) {
			reader.keepResultsVisible();
		}
		reader.markActive();
		syncSelection(true);
	}

	/** Native hash/history navigation selects content without replacing history. */
	function restoreLocation() {
		cancelPendingAction();
		state.q = new URLSearchParams(scope.location.search).get("q") || "";
		state.brand = brandFromLocation();
		state.type = typeFromLocation();
		state.tab = tabFromLocation();
		state.searchPage = 1;
		state.suggestIndex = -1;
		state.suggestOpen = false;
		if (input) input.value = state.q;
		reader.filterCards();
		results.updateQuestions();
		applySearch();
		if (state.q.trim()) loadIndex();
		var target = hashTarget();
		if (target && !state.q.trim() && !target.closest("[hidden]")) {
			reader.scrollToElement(target);
		}
	}

	function movedPage(list, raw) {
		var current = list === "search" ? state.searchPage : state.pages[list] || 1;
		return raw === "prev" ? current - 1 : raw === "next" ? current + 1 : Number(raw);
	}

	// A shared fetch can finish after a new search, tab or paging decision.
	// Only the most recent explicit action may navigate, focus or open Genie.
	var actionVersion = 0;

	function cancelPendingAction() {
		actionVersion++;
	}

	function afterIndex(action) {
		var version = actionVersion;
		loadIndex().then(function (ok) {
			if (root.isConnected && actionVersion === version) action(ok);
		});
	}

	function changePage(list, next) {
		if (list === "search") {
			state.searchPage = next;
			results.renderSearch();
		}
		if (next > 1 && !state.ready && list.startsWith("linker-library-answers-")) {
			afterIndex(function (ok) {
				if (state.q.trim()) return;
				if (ok) {
					reader.showPage(list, next);
					return;
				}
				var card = scope.document.getElementById(list);
				var pager = card && card.querySelector(".linker-library-pager");
				if (!pager) return;
				pager.querySelector('[role="alert"]')?.remove();
				pager.appendChild(results.retryNotice(function () { changePage(list, next); }));
			});
			return;
		}
		reader.showPage(list, next);
	}

	function bind() {
		root.addEventListener("click", cancelPendingAction, true);
		root.addEventListener("keydown", cancelPendingAction, true);
		if (input) {
			input.addEventListener("input", function () {
				cancelPendingAction();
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
					results.renderSuggestions();
				}
			});
			input.addEventListener("keydown", results.handleSearchKey);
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
				results.closeSuggestions();
				applySearch();
				return;
			}
			var suggestion = target.closest("[data-library-suggest]");
			if (suggestion) {
				event.preventDefault();
				results.activateSuggestion(Number(suggestion.getAttribute("data-library-suggest")));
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
				changePage(list, next);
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
				reader.markCurrent(element);
				reader.scrollToElement(element);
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
				var hit = register.index[Number(node.getAttribute("data-library-order"))];
				if (hit) {
					state.open[hit.order] = !!node.open;
				}
			},
			true
		);
		scope.document.addEventListener(
			"pointerdown",
			function (event) {
				cancelPendingAction();
				if (!state.suggestOpen || !event.target.closest) {
					return;
				}
				if (event.target.closest(".linker-library-searchbox")) {
					return;
				}
				results.closeSuggestions();
			},
			true
		);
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
		root.classList.add("is-enhanced");
		if (search) {
			search.hidden = false;
		}
		if (filters) {
			filters.hidden = false;
		}
		reader.prepare();
		bind();
		restoreLocation();
	}

	start();
})(typeof window !== "undefined" ? window : globalThis);
