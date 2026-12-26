/** Search results, matching product labels, suggestions and the optional Genie handoff. */
(function (scope) {
	"use strict";

	if (!scope.linkerLibrary) return;
	const {isQuestion, terms, matches, highlightRanges, clear, countOf, paginate} = scope.linkerLibrary;
	var slice = Array.prototype.slice;

	scope.linkerLibrary.createResults = function (view, reader, actions) {
		const {root, state, register, config, pageSize, input, filters, resultCount, label} = view;
		const {setTab, loadIndex, clearQuery, afterIndex} = actions;
		var searchPage = 1;
		var suggest = [];
		var suggestIndex = -1;
		var suggestOpen = false;

		function beginQuery(showSuggestions = suggestOpen, changed = true) {
			if (changed) {
				searchPage = 1;
				suggestIndex = -1;
			}
			suggestOpen = showSuggestions;
		}
		const {renderPager} = reader;
		var totals = register.totals;
		var i18n = config.i18n || {};
		var genieUrl = config.genieUrl || "/genie/";
		var suggestBox = root.querySelector("#linker-library-suggest");
		var main = root.querySelector(".linker-library-main");
		var filterHome = filters && filters.parentNode;
		var filterFollowing = filters && filters.nextSibling;

		function lookup() {
			return register.lookup(state.q.trim(), state.type, state.brand);
		}

		function plural(keyOne, keyOther, value) {
			return label(value === 1 ? keyOne : keyOther, value);
		}

		/** A row's clone with the query marked, for the flat result list. */
		function cloneRow(hit, query) {
			var clone = hit.el.cloneNode(true);
			clone.removeAttribute("hidden");
			if (clone.tagName === "DETAILS") {
				clone.open = reader.isOpen(hit);
				var question = clone.querySelector(".linker-library-qa-q");
				if (question && query && !matches(question.textContent, query)) {
					var where = document.createElement("span");
					where.className = "linker-library-qa-where";
					where.textContent = label("inAnswer");
					question.after(where);
				}
			}
			var product = lookup().products.get(hit);
			if (product) {
				const target = register.modelLinks?.get(product);
				const link = clone.querySelector("p a, span a");
				if (link && target && hit.skus.some(item => item.product === target.title)) {
					link.textContent = target.title;
					link.href = target.url;
				} else if (link) {
					// Do not send a specific search to an unrelated series representative.
					link.replaceWith(label("coversProduct").replace("%s", () => product));
				}
			}
			// Keep highlighted words in one line box inside flex links.
			for (const anchor of clone.querySelectorAll(".linker-library-doc-title, p a")) {
				if (hit.kind !== "document") break;
				const line = scope.document.createElement("span");
				line.append(...anchor.childNodes);
				anchor.appendChild(line);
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
				// Split from the end so earlier offsets stay valid.
				for (const [start, end] of highlightRanges(text.nodeValue, query).reverse()) {
					text.splitText(end);
					const match = text.splitText(start);
					const element = scope.document.createElement("mark");
					match.replaceWith(element);
					element.appendChild(match);
				}
			});
			return node;
		}

		function tabCount(tab) {
			return root.querySelector("#linker-library-tab-" + tab + " .linker-library-n");
		}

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

		/** Each count ignores its own filter but respects the opposite dimension. */
		function updateFilterCounts() {
			if (!filters) return;
			var incomplete = state.q.trim() && !state.ready;
			var totals = lookup();
			function update(chip, count) {
				countOf(chip.querySelector(".linker-library-n"), incomplete ? indexPlaceholder() : count || 0);
			}
			filters.querySelectorAll("button[data-library-type]").forEach(function (chip) {
				update(chip, totals.types.get(chip.dataset.libraryType));
			});
			filters.querySelectorAll("button[data-library-brand]").forEach(function (chip) {
				var brand = chip.dataset.libraryBrand;
				chip.setAttribute("aria-pressed", String(brand === state.brand));
				update(chip, totals.brands.get(brand));
			});
		}

		function hitKind(hit) {
			return hit.kind === "document" ? label("document") : hit.kind === "trade" ? label("trade") : label("answer");
		}

		function requestText(query, separator = "\n") {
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
			return [query, selected.join(" · ")].filter(Boolean).join(separator);
		}

		// Use the native translated contact link. The adjacent matrix uses the same CSS class.
		var contact = root.querySelector(".linker-library-contact");
		var contactHref = contact && contact.getAttribute("href");

		function syncContact(query) {
			if (!contactHref) return;
			if (!query) {
				contact.setAttribute("href", contactHref);
				return;
			}
			var url = new URL(contactHref, scope.location.href);
			if (url.origin !== scope.location.origin || !/\/(contact|kontakt)\/?$/.test(url.pathname)) return;
			url.searchParams.set("intent", "document");
			url.searchParams.set("source", scope.location.origin + scope.location.pathname);
			url.searchParams.set("search", requestText(query, " · "));
			url.hash = "contact-form";
			contact.href = url.href;
		}

		function updateQuestions() {
			slice.call(scope.document.querySelectorAll('.linker-genie-chip[data-page-type="faq"][data-ask-message]')).forEach(function (chip) {
				if (!chip.dataset.libraryQuestion) chip.dataset.libraryQuestion = chip.dataset.askMessage;
				chip.dataset.askMessage = requestText(chip.dataset.libraryQuestion);
			});
		}

		function genieAction(query) {
			var link = scope.document.createElement("a");
			link.className = "linker-library-genie";
			link.setAttribute("data-linker-genie-open", "");
			link.setAttribute("data-page-type", "faq");
			var message = requestText(query);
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
			var matchesElsewhere = lookup()[otherTab()].length;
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
				var actions = scope.document.createElement("div");
				actions.className = "linker-library-actions";
				actions.appendChild(genieAction(query));
				if (contactHref && contact.getAttribute("href") !== contactHref) {
					var link = scope.document.createElement("a");
					link.className = "linker-library-request";
					link.rel = "nofollow";
					link.href = contact.href;
					link.textContent = contact.textContent;
					actions.appendChild(link);
				}
				empty.appendChild(actions);
			}
			ledger.appendChild(empty);
			return ledger;
		}

		function indexPlaceholder() {
			return state.failed ? "—" : "…";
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

		function renderSearch(page) {
			var query = state.q.trim();
			syncContact(query);
			// The list is the active tab's half of the hits (the tab's own count is
			// that half's size), and the field's counter is the whole match set.
			var groups = lookup();
			var hits = groups[state.tab];
			var host = resultsHost();
			updateFilterCounts();
			placeFilters(state.tab === "documents", host);
			var focus = reader.focusedResult(host);
			var position = !page && focus ? hits.indexOf(focus.hit) : -1;
			if (position >= 0) page = Math.floor(position / pageSize) + 1;
			var window_ = paginate(hits, page || searchPage, pageSize);
			searchPage = window_.page;
			clear(host);
			if (state.failed) host.appendChild(retryNotice(loadIndex));
			if (!hits.length) {
				if (state.ready) host.appendChild(emptyResult(query));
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
			reader.restoreFocus(host, focus);
			if (!state.ready) {
				countOf(resultCount, state.failed ? indexPlaceholder() : label("indexLoading"));
				countOf(tabCount("faq"), indexPlaceholder());
				countOf(tabCount("documents"), indexPlaceholder());
				return;
			}
			countOf(resultCount, plural("resultsOne", "resultsOther", groups.faq.length + groups.documents.length));
			countOf(tabCount("faq"), groups.faq.length);
			countOf(tabCount("documents"), groups.documents.length);
		}

		function reset() {
			syncContact("");
			updateFilterCounts();
			placeFilters(false);
			var host = root.querySelector("[data-library-results]");
			if (host) {
				host.hidden = true;
				clear(host);
			}
			countOf(resultCount, label("onFile", totals.all));
			countOf(tabCount("faq"), totals.faq);
			countOf(tabCount("documents"), totals.documents);
		}

		/* ---------- the suggestions ---------- */

		/**
		 * Renders the dropdown for the state it is in. It opens only when
		 * `suggestOpen` says so: a render that follows a click inside the
		 * input's own box, or a positional change, never reopens what the reader
		 * closed (the prototype's own rule).
		 */
		function renderSuggestions() {
			if (!suggestBox || !input) {
				return;
			}
			var query = state.q.trim();
			if (!suggestOpen || !query) {
				suggest = [];
				suggestIndex = -1;
				clear(suggestBox);
				suggestBox.hidden = true;
				input.setAttribute("aria-expanded", "false");
				input.removeAttribute("aria-activedescendant");
				return;
			}
			// Late answers can displace a selection even beyond the first six.
			// Keep its identity and one of the six visible places until the next move.
			var selected = suggest[suggestIndex];
			function visible(hits) {
				var top = hits.slice(0, 6);
				if (selected && hits.indexOf(selected) >= 6) top[5] = selected;
				return top;
			}
			var groups = [
				{ hits: visible(lookup().faq), name: label("questions") },
				{ hits: visible(lookup().documents), name: label("documents") },
			];
			suggestIndex = selected ? groups[0].hits.concat(groups[1].hits).indexOf(selected) : -1;
			suggest = [];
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
					item.tabIndex = -1;
					item.setAttribute("data-library-suggest", String(suggest.length));
					item.id = "linker-library-sug-" + suggest.length;
					var text = scope.document.createElement("span");
					text.className = "linker-library-sug-text";
					text.textContent = hit.title;
					var meta = scope.document.createElement("span");
					meta.className = "linker-library-sug-meta";
					var product = hit.product || lookup().products.get(hit);
					meta.textContent = hit.group + (product ? " · " + product : "") + " · " + hitKind(hit);
					item.appendChild(mark(text, query));
					item.appendChild(mark(meta, query));
					if (suggest.length === suggestIndex) {
						item.classList.add("is-active");
						item.setAttribute("aria-selected", "true");
					} else {
						item.setAttribute("aria-selected", "false");
					}
					suggestBox.appendChild(item);
					suggest.push(hit);
				});
			});
			if (!suggest.length) {
				suggestOpen = !state.ready && !state.failed;
				suggestBox.hidden = true;
				input.setAttribute("aria-expanded", "false");
				input.removeAttribute("aria-activedescendant");
				return;
			}
			suggestBox.hidden = false;
			input.setAttribute("aria-expanded", "true");
			if (suggestIndex >= 0 && suggest[suggestIndex]) {
				var option = scope.document.getElementById("linker-library-sug-" + suggestIndex);
				input.setAttribute("aria-activedescendant", option.id);
				option.scrollIntoView?.({block: "nearest"});
			} else {
				input.removeAttribute("aria-activedescendant");
			}
		}

		function openSuggestions() {
			if (!state.q.trim() || suggestOpen) return;
			suggestOpen = true;
			renderSuggestions();
		}

		function closeSuggestions() {
			if (!suggestOpen) return;
			suggestOpen = false;
			suggestIndex = -1;
			renderSuggestions();
		}

		/** A suggestion's own move: a document opens, a question is shown in place. */
		function activateSuggestion(position) {
			var hit = suggest[position];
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
			clearQuery();
			setTab("faq", { url: true });
			reader.showAnswer(hit);
		}

		function handleSearchKey(event) {
			if (event.isComposing) return;
			if (event.key === "ArrowDown" || event.key === "ArrowUp") {
				if (!state.q.trim()) {
					return;
				}
				event.preventDefault();
				openSuggestions();
				var total = suggest.length;
				if (!total) {
					return;
				}
				var step = event.key === "ArrowDown" ? 1 : -1;
				suggestIndex =
					suggestIndex < 0
						? step > 0
							? 0
							: total - 1
						: (suggestIndex + step + total) % total;
				renderSuggestions();
				return;
			}
			if (event.key === "Enter") {
				if (suggestIndex >= 0) {
					event.preventDefault();
					activateSuggestion(suggestIndex);
					return;
				}
				var asked = state.q.trim();
				function askGenie() {
					closeSuggestions();
					scope.dispatchEvent(new scope.CustomEvent("linker-genie-ask", {
						detail: { message: requestText(asked), opener: input },
					}));
				}
				if (isQuestion(asked)) {
					event.preventDefault();
					askGenie();
				} else if (asked.length >= 2 && !lookup()[state.tab].length) {
					event.preventDefault();
					afterIndex(function (ok) {
						if (!ok || state.q.trim() !== asked || lookup()[state.tab].length) return;
						if (lookup()[otherTab()].length) showOtherTab();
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
		}

		return {
			handleSearchKey, resultsHost, reset, renderSearch, beginQuery, currentPage: () => searchPage,
			renderSuggestions, openSuggestions, closeSuggestions, activateSuggestion,
			updateFilterCounts, updateQuestions, retryNotice,
		};
	};
})(typeof window !== "undefined" ? window : globalThis);
