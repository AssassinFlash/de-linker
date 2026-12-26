(() => {
	const dialog = document.getElementById('lk-direct-inquiry-dialog');
	if (!dialog || typeof dialog.showModal !== 'function') return;

	const template = dialog.querySelector('template');
	const find = selector => dialog.querySelector(selector);
	const all = selector => dialog.querySelectorAll(selector);
	let form;
	let context;
	let opener;
	let session;
	let restNonce;
	let bootstrap;
	let attempt;
	let submitting;
	let mounted = false;
	let completed = false;
	let scope = '';
	// In-memory only. Contact fields belong to the buyer, draft requirements to the selection.
	const drafts = new Map();
	let activeKey;

	function selectDraft(next) {
		const key = JSON.stringify([
			next.product_id || 0, next.sku || '', next.url || '', next.intent || '',
			next.selection || null, next.project || null, next.matrixNotes || '', next.product_id || next.sku || next.url ? '' : next.title,
		]);
		if (key === activeKey) return;
		const message = form.elements.namedItem('message');
		const quantity = find('[data-inq-qty]');
		const grid = find('[data-inq-grid]');
		if (activeKey) {
			drafts.set(activeKey, { message: message.value, scope, quantity: quantity.value, grid: grid.value });
		}
		activeKey = key;
		const draft = drafts.get(key);
		drafts.delete(key);
		// The summary is displayed separately from the buyer's editable notes.
		const defaults = template.content.querySelector('[name="message"]');
		const limit = defaults.maxLength;
		// Leave room for the buyer's own question below wrapped section names.
		message.rows = defaults.rows + (next.matrixNotes ? Math.min(6, 2 * next.matrixNotes.split('\n').length) : 0);
		if (limit > 0) message.maxLength = limit - (next.project ? next.title.length + 1 : 0);
		for (const pill of all('[data-inq-scope]')) {
			pill.hidden = Boolean(next.project) && /(?:kWh|MWh)/i.test(pill.textContent);
		}
		grid.querySelector('[data-inq-market]')?.remove();
		if (next.project) {
			const option = new Option(next.project.country);
			option.dataset.inqMarket = '';
			grid.prepend(option);
		}
		message.value = draft?.message ?? (next.surface === 'site-search' ? next.title : next.matrixNotes || '');
		scope = draft?.scope ?? '';
		quantity.value = draft?.quantity ?? quantity.options[0].value;
		grid.value = draft?.grid ?? grid.options[0].value;
		form.elements.namedItem('consent').checked = false;
		showScope();
	}

	function error(message, previewNonce) {
		const alert = find('[data-inq-error]');
		const link = alert.querySelector('a');
		alert.querySelector('span').textContent = message;
		alert.hidden = !message;
		// Until receipt is known, only the original request can safely be retried.
		link.hidden = !message || Boolean(attempt);
		link.onclick = null;
		if (link.hidden) return;
		const page = new URL(template.content.querySelector('[data-inq-error] a').getAttribute('href'), location.href);
		if (page.origin !== location.origin) {
			link.hidden = true;
			return;
		}
		page.searchParams.set('intent', intent());
		if (context.url) {
			const source = new URL(context.url, location.href);
			if (source.origin === location.origin) page.searchParams.set('source', source.origin + source.pathname);
		}
		page.hash = 'contact-form';
		link.href = page.href;
		if (previewNonce) link.onclick = event => {
			if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
			event.preventDefault();
			openContact(page, previewNonce);
		};
	}

	function intent() {
		return context.intent || (context.product_id ? 'product' : 'project');
	}

	// A private, read-only navigation. Never pass the submission identity or the buyer's consent.
	function openContact(page, nonce) {
		const current = fields();
		const draft = document.createElement('form');
		draft.method = 'post';
		draft.action = page.href;
		draft.hidden = true;
		for (const [key, value] of Object.entries({
			nonce,
			message: current.message,
			selection: current.linker_contact_selection,
		})) {
			if (value === undefined) continue;
			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'linker_contact_preview_' + key;
			input.value = value;
			draft.append(input);
		}
		document.body.append(draft);
		try {
			draft.submit();
		} finally {
			draft.remove();
		}
	}

	async function issueSession() {
		if (dialog.dataset.accountSession) {
			const account = await fetch(dialog.dataset.accountSession, { credentials: 'same-origin', cache: 'no-store' });
			if (!account.ok) throw new Error('account session');
			restNonce = (await account.text()).trim();
		}
		const response = await fetch(dialog.dataset.sessionUrl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store',
			headers: restNonce ? { 'X-WP-Nonce': restNonce } : {},
		});
		if (!response.ok) throw new Error('contact session');
		const data = await response.json();
		if (!data.nonce || !data.requestId || (dialog.dataset.accountSession && !data.loggedIn)) {
			throw new Error('contact session');
		}
		if (data.customer && !submitting) {
			for (const key of ['name', 'email', 'company']) {
				const field = form.elements.namedItem(key);
				if (!field.value) field.value = data.customer[key] || '';
			}
		}
		session = data;
		return data;
	}

	function getSession() {
		if (session) return Promise.resolve(session);
		if (!bootstrap) {
			bootstrap = issueSession().catch(() => {
				error(dialog.dataset.sessionError);
				return null;
			}).finally(() => { bootstrap = null; });
		}
		return bootstrap;
	}

	function updateWhatsApp() {
		const preview = find('[data-inq-wa-preview]');
		const item = context.project?.description ?? (context.sku ? context.title + ' (' + context.sku + ')' : context.title);
		const quantity = find('[data-inq-qty]').value;
		const market = find('[data-inq-grid]').value;
		// The native picker owns the value. Its visible label can wrap a full
		// grid standard even when the browser renders selects on one line.
		for (const label of all('[data-inq-picked]')) {
			label.textContent = label.dataset.inqPicked === 'qty' ? quantity : market;
		}
		// Keep only unmodified, public lines the buyer has retained. Never copy private notes to chat.
		const notes = form.elements.namedItem('message').value.split('\n');
		const series = context.matrixNotes ? context.matrixNotes.split('\n').filter(line => notes.includes(line)) : [];
		const message = [preview.dataset.greeting, item, ...series, quantity + ' · ' + market, preview.dataset.request].join('\n');
		preview.textContent = message;
		find('[data-inq-wa-launch]').href = dialog.dataset.whatsapp + '?text=' + encodeURIComponent(message);
	}

	function showTab(key, focus = false) {
		if (key === 'wa') updateWhatsApp();
		for (const tab of all('[data-inq-tab]')) {
			const selected = tab.dataset.inqTab === key;
			tab.setAttribute('aria-selected', String(selected));
			tab.tabIndex = selected ? 0 : -1;
			if (selected && focus) tab.focus();
		}
		for (const panel of all('[data-inq-panel]')) panel.hidden = panel.dataset.inqPanel !== key;
		if (key === 'quote' && !mounted) {
			mounted = true;
			form.dispatchEvent(new CustomEvent('linker:inquiry-form-mounted', { bubbles: true }));
		}
	}

	function showScope() {
		for (const pill of all('[data-inq-scope]')) {
			pill.setAttribute('aria-pressed', String(pill.textContent === scope));
		}
	}

	function setScope(button) {
		const notes = form.elements.namedItem('message');
		const lines = notes.value.split('\n');
		const previous = lines.indexOf(scope);
		if (scope && previous >= 0) lines.splice(previous, 1);
		scope = scope === button.textContent ? '' : button.textContent;
		if (scope) lines.push(scope);
		notes.value = lines.join('\n').trim();
		showScope();
		notes.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function fields() {
		const values = Object.fromEntries(new FormData(form));
		if (context.project) values.message = context.title + '\n' + values.message;
		values.lang = document.documentElement.lang.startsWith('de') ? 'de' : 'en';
		values.intent = intent();
		if (context.url) {
			values.linker_contact_selection = JSON.stringify({ source: context.url, selection: context.selection || {} });
			values.linker_contact_selection_include = '1';
		}
		return values;
	}

	function receiptLink(url) {
		const link = find('[data-inq-view]');
		if (!link) return;
		link.hidden = typeof url !== 'string' || !url.startsWith(location.origin + '/');
		if (link.hidden) link.removeAttribute('href');
		else link.href = url;
	}

	function pending(owner) {
		submitting = owner;
		find('[type="submit"]').disabled = Boolean(owner);
		if (owner) form.dataset.lkSubmitting = '1';
		else delete form.dataset.lkSubmitting;
		for (const group of all('.lk-inq-fields, .lk-inq-scopes, .lk-inq-consent')) {
			group.inert = Boolean(owner || attempt);
		}
	}

	// Closing can abandon preparation. Once sent, keep the request and its
	// exact fields available until the server confirms the outcome.
	function cancelPreparation() {
		if (submitting && !attempt) pending(null);
	}

	async function submit(event) {
		if (event.defaultPrevented) return;
		event.preventDefault();
		if (!dialog.open || submitting || form.dataset.lkSubmitting === '1' || completed) return;
		const owner = Symbol();
		pending(owner);
		error('');
		try {
			if (!attempt) {
				const snapshot = fields();
				const binding = await getSession();
				if (!binding || submitting !== owner || !dialog.open) return;
				attempt = {
					...snapshot,
					linker_contact_nonce: binding.nonce,
					linker_request_id: binding.requestId,
				};
			}
			const response = await fetch(dialog.dataset.submitUrl, {
				method: 'POST', credentials: 'same-origin', cache: 'no-store',
				headers: { 'Content-Type': 'application/json', ...(restNonce ? { 'X-WP-Nonce': restNonce } : {}) },
				body: JSON.stringify(attempt),
			});
			const result = await response.json();
			if (!response.ok || !result.ok) {
				if (result.retryMode === 'rotate') {
					attempt = null;
					session = null;
					const marker = find('[data-linker-turnstile]');
					if (marker) window.linkerTurnstile?.refresh(marker);
				}
				error(result.message || dialog.dataset.submitError, result.previewNonce);
				return;
			}
			completed = true;
			attempt = null;
			find('[data-inq-reference]').textContent = result.orderNumber ? '#' + result.orderNumber : '';
			find('[data-inq-message]').textContent = result.message;
			find('[data-inq-continue]').href = result.whatsappUrl;
			receiptLink(result.inquiryUrl);
			find('[data-inq-editor]').hidden = true;
			const receipt = find('[data-inq-receipt]');
			receipt.hidden = false;
			receipt.focus();
			window.linkerTrack?.('generate_lead', { lead_surface: context.surface });
		} catch {
			error(dialog.dataset.submitError);
		} finally {
			if (submitting === owner) pending(null);
		}
	}

	function mount() {
		dialog.append(template.content.cloneNode(true));
		form = find('[data-inq-form]');
		form.addEventListener('submit', submit);
		const message = form.elements.namedItem('message');
		message.addEventListener('input', () => {
			// Capacity is submitted as a line within the buyer's editable notes.
			if (scope && !message.value.split('\n').includes(scope)) {
				scope = '';
				showScope();
			}
		});
		find('[data-inq-qty]').addEventListener('change', updateWhatsApp);
		find('[data-inq-grid]').addEventListener('change', updateWhatsApp);
		find('[data-inq-close]').addEventListener('click', () => dialog.close());
		find('[data-inq-chat]').addEventListener('click', () => showTab('wa', true));
		for (const pill of all('[data-inq-scope]')) pill.addEventListener('click', () => setScope(pill));
		for (const tab of all('[data-inq-tab]')) {
			tab.addEventListener('click', () => showTab(tab.dataset.inqTab));
			tab.addEventListener('keydown', event => {
				if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
				event.preventDefault();
				const next = event.key === 'Home' || (event.key !== 'End' && tab.dataset.inqTab === 'wa') ? 'quote' : 'wa';
				showTab(next, true);
			});
		}
	}

	document.addEventListener('click', event => {
		const trigger = event.target.closest?.('[data-linker-direct-inquiry]');
		if (!trigger || event.defaultPrevented || event.button > 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		const next = JSON.parse(trigger.dataset.linkerDirectInquiry || '{}');
		if (['compatibility', 'dock', 'mobile-bar', 'advisor'].includes(next.surface)) {
			next.matrixNotes = document.getElementById('linker-compatibility-matrix')?.dataset.inquiryNotes;
		}
		event.preventDefault();
		opener = trigger.closest('.tv-mobile-navigation') ? document.getElementById('tv-mobile-toggle')
			: trigger.closest('.lk-proactive-advisor') ? document.querySelector('.lk-glass-dock .lk-quote-pill') : trigger;
		trigger.closest('.tv-mobile-navigation[open]')?.removeAttribute('open');
		if (!form) mount();
		// The native close event can follow a new click in the same turn.
		if (!dialog.open) cancelPreparation();
		if (!attempt && form.dataset.lkSubmitting !== '1') {
			if (completed) {
				form.reset();
				activeKey = undefined;
				session = null;
				completed = false;
				const marker = find('[data-linker-turnstile]');
				if (marker) window.linkerTurnstile?.refresh(marker);
			}
			selectDraft(next);
			context = { ...next, title: next.title || document.querySelector('main h1, h1')?.textContent.trim() || document.title };
			find('[data-inq-ctx-title]').textContent = context.title;
			const badge = find('[data-inq-ctx-sku]');
			badge.textContent = context.sku || context.label || template.content.querySelector('[data-inq-ctx-sku]').textContent;
			const summary = find('.lk-inq-ctx');
			summary.querySelector('img')?.remove();
			error('');
		}
		find('[data-inq-editor]').hidden = false;
		find('[data-inq-receipt]').hidden = true;
		receiptLink();
		if (attempt || next.tab !== 'wa') updateWhatsApp();
		if (!dialog.open) {
			dialog.showModal();
			const body = find('.lk-inq-body');
			if (body) body.scrollTop = 0;
		}
		showTab(!attempt && next.tab === 'wa' ? 'wa' : 'quote');
		void getSession();
	});
	dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
	dialog.addEventListener('close', () => {
		if (dialog.open) return;
		cancelPreparation();
		opener?.focus({ preventScroll: true });
	});
})();
