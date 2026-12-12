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
	let mounted = false;
	let completed = false;
	let scope = '';

	function error(message) {
		const alert = find('[data-inq-error]');
		alert.querySelector('span').textContent = message;
		alert.hidden = !message;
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
		if (data.customer) {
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
		const item = context.sku ? context.title + ' (' + context.sku + ')' : context.title;
		const quantity = find('[data-inq-qty]').value;
		const market = find('[data-inq-grid]').value;
		const message = [preview.dataset.greeting, item, quantity + ' · ' + market, preview.dataset.request].join('\n');
		preview.textContent = message;
		find('[data-inq-wa-launch]').href = dialog.dataset.whatsapp + '?text=' + encodeURIComponent(message);
	}

	function showTab(key, focus = false) {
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

	function setScope(button) {
		const notes = form.elements.namedItem('message');
		const lines = notes.value.split('\n');
		const previous = lines.indexOf(scope);
		if (scope && previous >= 0) lines.splice(previous, 1);
		scope = scope === button.textContent ? '' : button.textContent;
		if (scope) lines.push(scope);
		notes.value = lines.join('\n').trim();
		for (const pill of all('[data-inq-scope]')) pill.setAttribute('aria-pressed', String(pill.textContent === scope));
		notes.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function fields(binding) {
		const values = Object.fromEntries(new FormData(form));
		values.linker_contact_nonce = binding.nonce;
		values.linker_request_id = binding.requestId;
		values.lang = document.documentElement.lang.startsWith('de') ? 'de' : 'en';
		values.intent = context.intent || (context.product_id ? 'product' : 'project');
		if (context.url) {
			values.linker_contact_selection = JSON.stringify({ source: context.url, selection: context.selection || {} });
			values.linker_contact_selection_include = '1';
		}
		return values;
	}

	async function submit(event) {
		if (event.defaultPrevented) return;
		event.preventDefault();
		if (form.dataset.lkSubmitting === '1' || completed) return;
		form.dataset.lkSubmitting = '1';
		const button = find('[type="submit"]');
		button.disabled = true;
		error('');
		try {
			const binding = await getSession();
			if (!binding) return;
			attempt ||= fields(binding);
			for (const group of all('.lk-inq-fields, .lk-inq-scopes, .lk-inq-consent')) group.inert = true;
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
				error(result.message || dialog.dataset.submitError);
				return;
			}
			completed = true;
			attempt = null;
			find('[data-inq-reference]').textContent = result.orderNumber ? '#' + result.orderNumber : '';
			find('[data-inq-message]').textContent = result.message;
			find('[data-inq-continue]').href = result.whatsappUrl;
			find('[data-inq-editor]').hidden = true;
			const receipt = find('[data-inq-receipt]');
			receipt.hidden = false;
			receipt.focus();
			window.linkerTrack?.('generate_lead', { lead_surface: context.surface });
		} catch {
			error(dialog.dataset.submitError);
		} finally {
			button.disabled = false;
			for (const group of all('.lk-inq-fields, .lk-inq-scopes, .lk-inq-consent')) group.inert = Boolean(attempt);
			delete form.dataset.lkSubmitting;
		}
	}

	function mount() {
		dialog.append(template.content.cloneNode(true));
		form = find('[data-inq-form]');
		form.addEventListener('submit', submit);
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
		event.preventDefault();
		opener = trigger.closest('.tv-mobile-navigation') ? document.getElementById('tv-mobile-toggle')
			: trigger.closest('.lk-proactive-advisor') ? document.querySelector('.lk-glass-dock .lk-quote-pill') : trigger;
		trigger.closest('.tv-mobile-navigation[open]')?.removeAttribute('open');
		if (!form) mount();
		if (!attempt && form.dataset.lkSubmitting !== '1') {
			if (completed) {
				form.reset();
				scope = '';
				session = null;
				completed = false;
				const marker = find('[data-linker-turnstile]');
				if (marker) window.linkerTurnstile?.refresh(marker);
				for (const pill of all('[data-inq-scope]')) pill.setAttribute('aria-pressed', 'false');
			}
			context = { ...next, title: next.title || document.querySelector('main h1, h1')?.textContent.trim() || document.title };
			find('[data-inq-ctx-title]').textContent = context.title;
			const badge = find('[data-inq-ctx-sku]');
			badge.textContent = context.sku || template.content.querySelector('[data-inq-ctx-sku]').textContent;
			const summary = find('.lk-inq-ctx');
			const previousImage = summary.querySelector('img');
			if (context.thumb_url) {
				const image = previousImage || document.createElement('img');
				image.width = 44;
				image.height = 44;
				image.alt = '';
				image.src = context.thumb_url;
				if (!previousImage) summary.prepend(image);
			} else {
				previousImage?.remove();
			}
			error('');
		}
		find('[data-inq-editor]').hidden = false;
		find('[data-inq-receipt]').hidden = true;
		updateWhatsApp();
		if (!dialog.open) dialog.showModal();
		showTab(!attempt && next.tab === 'wa' ? 'wa' : 'quote');
		void getSession();
	});
	dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
	dialog.addEventListener('close', () => { opener?.focus({ preventScroll: true }); });
})();
