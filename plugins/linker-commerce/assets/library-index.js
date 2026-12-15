/** Search, ranking and pagination shared by the register, the reader and the result list. */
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
		return rank(normalize(title), normalize(body), needle, terms(needle));
	}

	function rank(head, tail, needle, words) {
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
		words.forEach(function (word) {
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

	function countOf(node, value) {
		if (node) {
			node.textContent = String(value);
		}
	}

	function clear(node) {
		while (node && node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function createIndex(root, config) {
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
			return value.replace(/[-\s]/g, "");
		}

		var index = [];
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
				title: title ? title.textContent : row.textContent,
				original: normalize(row.textContent), skus: [],
			};
			hit.head = normalize(hit.title);
			hit.text = hit.original;
			index.push(hit);
			if (doc) {
				// Preview links briefly point to ?linker_preview=… during a click.
				// The index always refers to the original download.
				hit.documentUrl = pdf.href;
				documents.push(hit);
			}
		}
		var fullFaqCount = 0;
		cards.forEach(function (card) {
			card.rows.forEach(function (row, pos) {
				addRow(card, row, pos);
			});
			if (card.kind !== "document") fullFaqCount += card.total || card.rows.length;
		});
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
			var source = document.createElement("a");
			source.href = answer.source_url;
			source.textContent = answer.source;
			source.dataset.docKind = "document";
			source.dataset.docBrand = card.title;
			reference.append(" — ", source);
			addRow(card, row, card.rows.length);
			card.rows.push(row);
			card.rowsWrap.insertBefore(row, card.pager);
		}

		function validLink(value) {
			if (typeof value !== "string" || !value.trim()) return false;
			var url = new URL(value, scope.location.href);
			return url.protocol === "https:" || url.protocol === "http:";
		}

		function validAnswer(answer) {
			return answer && ["question", "answer", "product", "source"].every(function (field) {
				return typeof answer[field] === "string" && answer[field].trim();
			}) && validLink(answer.url) && validLink(answer.source_url)
				&& /^#page=[1-9]\d*$/.test(new URL(answer.source_url, scope.location.href).hash);
		}

		// Validate all referenced rows before touching the register. A retry must
		// start from the same server-rendered cards and document text.
		function checkIndex(payload) {
			if (!payload || ![payload.skus, payload.extraFaqs].every(function (map) {
				return map && typeof map === "object" && !Array.isArray(map);
			})) throw new Error("incomplete_index");
			Object.values(payload.skus).forEach(function (names) {
				if (!Array.isArray(names) || !names.every(function (name) {
					return typeof name === "string" || Number.isFinite(name);
				})) throw new Error("invalid_skus");
			});
			cards.forEach(function (card) {
				var extra = payload.extraFaqs[card.id] ?? [];
				if (!Array.isArray(extra) || !extra.every(validAnswer)
					|| (card.kind !== "answer" && extra.length)
					|| (card.total && card.rows.length + extra.length !== card.total)) {
					throw new Error("incomplete_answers");
				}
			});
		}

		const modelLinks = new Map();
		async function load(retrying) {
			var controller = new scope.AbortController();
			var deadline = scope.setTimeout(function () { controller.abort(); }, 15000);
			var payload;
			try {
				// The HTML may be newer than a cached index. A retry must fetch it again.
				var response = await scope.fetch(config.indexUrl, {
					credentials: "omit", signal: controller.signal, cache: retrying ? "reload" : "default",
				});
				if (!response.ok) return false;
				payload = await response.json();
				if (!root.isConnected || controller.signal.aborted) return false;
				checkIndex(payload);
			} catch (error) {
				return false;
			} finally {
				scope.clearTimeout(deadline);
			}
			// A cached index may predate the localized link map.
			for (const [name, link] of Object.entries(payload.modelLinks || {})) {
				if (!link || typeof link.title !== "string" || typeof link.url !== "string") continue;
				try {
					const url = new URL(link.url, scope.location.href);
					if (url.origin === scope.location.origin && link.url && link.title) {
						modelLinks.set(name, {title: link.title, url: url.href});
					}
				} catch { /* An unusable destination does not invalidate its PDF. */ }
			}
			documents.forEach(function (hit) {
				var names = payload.skus[hit.documentUrl] || [];
				hit.skus = names.map(function (name) {
					var text = normalize(name);
					return {code: compactCode(text), product: String(name), text};
				});
				hit.text = hit.original + " " + hit.skus.map(function (sku) {
					return sku.text;
				}).join(" ");
			});
			cards.forEach(function (card) {
				(payload.extraFaqs[card.id] || []).forEach(function (answer) {
					addAnswer(card, answer);
				});
			});
			cached = null;
			return true;
		}

		/** A related model may explain a match even when its SKU omits spaces or hyphens. */
		function productMatch(hit, words) {
			var missing = words.filter(function (word) {
				return !hit.original.includes(word);
			});
			if (!missing.length) return "";
			if (!hit.skus.length) return null;
			var codes = missing.filter(function (word) {
				return !hit.text.includes(word);
			}).map(compactCode);
			if (codes.length) {
				var model = hit.skus.find(function (sku) {
					return codes.every(function (code) {
						return code && sku.code.includes(code);
					});
				});
				return model ? model.product : null;
			}
			var product = hit.skus.find(function (sku) {
				return missing.every(function (word) {
					return sku.text.includes(word);
				});
			});
			return product ? product.product : "";
		}

		function increment(counts, key) {
			counts.set(key, (counts.get(key) || 0) + 1);
			counts.set("all", (counts.get("all") || 0) + 1);
		}

		// One pass serves the two tabs, counts, paging, suggestions and Enter.
		// Keep only the current selection. Loading aliases invalidates it.
		var cached;
		function lookup(query, type, brand) {
			if (cached && cached.query === query && cached.type === type && cached.brand === brand) {
				return cached;
			}
			var needle = normalize(query).trim();
			var words = terms(needle);
			var ranks = new Map();
			var matches = {
				query, type, brand, faq: [], documents: [],
				types: new Map(), brands: new Map(), products: new Map(),
			};
			index.forEach(function (hit) {
				var product = productMatch(hit, words);
				if (product === null) return;
				if (hit.kind === "document") {
					var inBrand = brand === "all" || hit.card.brand === brand;
					var inType = type === "all" || hit.type === type;
					if (inBrand) increment(matches.types, hit.type);
					if (inType) increment(matches.brands, hit.card.brand);
					if (!inBrand || !inType) return;
					matches.documents.push(hit);
				} else {
					matches.faq.push(hit);
				}
				if (product) matches.products.set(hit, product);
				if (needle) ranks.set(hit, rank(hit.head, hit.text, needle, words));
			});
			function compare(a, b) {
				return ranks.get(b) - ranks.get(a) || a.order - b.order;
			}
			if (needle) {
				matches.faq.sort(compare);
				matches.documents.sort(compare);
			}
			cached = matches;
			return matches;
		}

		return {cards, index, totals, lookup, load, modelLinks};
	}

	var library = {
		PAGE_SIZE, normalize, terms, matches, score, highlightRanges, pageWindow, paginate,
		tabFromSearch, tabUrl, isQuestion, clear, countOf, createIndex,
	};
	if (!scope.document && typeof module !== "undefined" && module.exports) {
		module.exports = library;
	} else {
		// A missing entry must leave only working, server-rendered controls.
		// The entry reveals search and filters once all dependencies are ready.
		scope.document.getElementById("linker-faq-page")
			?.querySelectorAll(".linker-library-search, [data-library-filters]").forEach(function (node) {
				node.hidden = true;
			});
		scope.linkerLibrary = library;
	}
})(typeof window !== "undefined" ? window : globalThis);
