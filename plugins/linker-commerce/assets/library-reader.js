/** Card visibility, keyboard focus and reader position under the sticky navigation. */
(function (scope) {
	"use strict";

	if (!scope.linkerLibrary) return;
	const {pageWindow, paginate, clear, countOf} = scope.linkerLibrary;
	var slice = Array.prototype.slice;

	scope.linkerLibrary.createReader = function ({root, state, pageSize, config, register, label}) {
		var cards = register.cards;
		var hasDirectory = !!root.querySelector("[data-library-spy-link]");
		var open = {};
		var pages = {};
		var answerSize = config.faqPageSize || pageSize;

		function rememberToggle(event) {
			if (state.rendering || !event.target.matches(".linker-library-qa[data-library-order]")) return;
			var hit = register.index[Number(event.target.dataset.libraryOrder)];
			if (hit) open[hit.order] = event.target.open;
		}

		// Remember the exact link or summary, even for rows that share a document URL.
		function focusedResult(host) {
			var active = scope.document.activeElement;
			if (!host.contains(active)) return null;
			var row = active.closest("[data-library-order]");
			if (!row) return null;
			var position = slice.call(row.querySelectorAll("summary, a")).indexOf(active);
			if (position < 0) return null;
			return {hit: register.index[Number(row.dataset.libraryOrder)], position};
		}

		function restoreFocus(host, focus) {
			if (!focus?.hit) return;
			var row = host.querySelector('[data-library-order="' + focus.hit.order + '"]');
			row?.querySelectorAll("summary, a")[focus.position]?.focus({preventScroll: true});
		}

		/** Rows a card currently shows (the type filter already applied). */
		function visibleRows(card) {
			return card.rows.filter(function (row) {
				return !row.hasAttribute("data-library-filtered");
			});
		}

		function prefersReduced() {
			return typeof scope.matchMedia === "function" && scope.matchMedia("(prefers-reduced-motion: reduce)").matches;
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
			var size = card.kind === "answer" ? answerSize : card.kind === "trade" ? Math.max(1, rows.length) : pageSize;
			var window_ = paginate(rows, pages[card.id] || 1, size);
			pages[card.id] = window_.page;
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
			var count = card.kind === "answer" && !state.ready ? card.total || rows.length : rows.length;
			countOf(card.count, count);
			renderPager(card, window_.page, Math.max(1, Math.ceil(count / size)));
			if (card.empty) {
				card.empty.hidden = rows.length > 0 || card.kind !== "document";
			}
		}

		function renderCards() {
			cards.forEach(renderCard);
		}

		function filterCards() {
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
				pages[card.id] = 1;
				// The rail and the chip row count what the filter leaves, the way
				// the prototype's own rail did.
				var visible = visibleRows(card).length;
				slice.call(root.querySelectorAll('[data-library-spy-link][href="#' + card.id + '"]')).forEach(function (link) {
					countOf(link.querySelector(".linker-library-n"), visible);
					link.classList.toggle("is-dim", visible === 0);
				});
			});
		}

		function showPage(list, next) {
			if (list !== "search") {
				pages[list] = next;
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
		}

		function showAnswer(hit) {
			var position_ = Math.max(visibleRows(hit.card).indexOf(hit.el), 0);
			pages[hit.card.id] = Math.floor(position_ / (hit.kind === "answer" ? answerSize : pageSize)) + 1;
			renderCard(hit.card);
			open[hit.order] = true;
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

		/** Marks the rail and chip link of the card the reader is in. */
		function markActive() {
			if (!hasDirectory || state.rendering || (!state.q.trim() && Date.now() < state.spyLock)) {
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
			root.addEventListener("toggle", rememberToggle, true);
			if (hasDirectory) scope.addEventListener("scroll", markActive, { passive: true });
			scope.addEventListener("resize", measureSticky);
			measureSticky();
		}

		return {
			prepare, filterCards, renderCards, renderPager, showPage, showAnswer,
			focusedResult, restoreFocus, currentPage: list => pages[list] || 1, isOpen: hit => !!open[hit.order],
			markCurrent, markActive, revealReaderStart, scrollToElement, keepResultsVisible,
		};
	};
})(typeof window !== "undefined" ? window : globalThis);
