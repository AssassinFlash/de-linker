for (const form of document.querySelectorAll('form.linker-contact-form, form[data-linker-contact-shell="1"]')) {
	// The proof coordinator runs in capture. Only its accepted native POST
	// reaches this listener, also used by signed-in customers without a widget.
	const release = () => { delete form.dataset.lkSubmitting; };
	form.addEventListener('submit', event => {
		if (event.defaultPrevented) return;
		if (form.dataset.lkSubmitting === '1') {
			event.preventDefault();
			event.stopImmediatePropagation();
			return;
		}
		form.dataset.lkSubmitting = '1';
		queueMicrotask(() => { if (event.defaultPrevented) release(); });
	});
	window.addEventListener('pageshow', event => { if (event.persisted) release(); });
	for (const contact of form.querySelectorAll('[data-reply-contact]')) {
		const button = document.createElement('button');
		button.type = 'button';
		button.append(...contact.childNodes);
		button.addEventListener('click', () => {
			const name = form.elements.namedItem('name');
			const email = form.elements.namedItem('email');
			name.value = button.querySelector('[data-contact-name]').textContent;
			email.value = button.querySelector('[data-contact-email]').textContent;
			for (const input of [name, email]) input.dispatchEvent(new Event('input', { bubbles: true }));
			(name.value ? email : name).focus();
		});
		contact.replaceChildren(button);
	}

	if (form.dataset.linkerContactShell !== '1') continue;

	const nonce = form.elements.namedItem('linker_contact_nonce');
	const requestId = form.elements.namedItem('linker_request_id');
	const alert = form.querySelector('[data-contact-session-error]');
	let pending;
	let submitting = false;

	function hydrate() {
		if (nonce.value && requestId.value) {
			form.dataset.linkerContactReady = '1';
			return Promise.resolve(true);
		}
		if (!pending) {
			pending = fetch(form.dataset.linkerContactSessionUrl, {
				method: 'POST', credentials: 'same-origin', cache: 'no-store',
			}).then(async response => {
				if (!response.ok) throw new Error('contact session');
				const data = await response.json();
				if (!data.nonce || !data.requestId) throw new Error('contact fields');
				nonce.value ||= data.nonce;
				requestId.value ||= data.requestId;
				form.dataset.linkerContactReady = '1';
				alert.hidden = true;
				return true;
			}).catch(() => {
				alert.hidden = false;
				return false;
			}).finally(() => { pending = undefined; });
		}
		return pending;
	}

	let started = false;
	for (const event of ['focusin', 'pointerdown', 'input']) {
		form.addEventListener(event, interaction => {
			if (!interaction.target?.closest?.('.lk-heard-from')) {
				if (!started) {
					started = true;
					window.linkerTrack?.('form_start', { lead_surface: form.dataset.leadSurface || 'contact_shell' });
				}
				hydrate();
			}
		});
	}
	if (form.querySelector('[data-linker-turnstile="contact"]')) {
		// The widget awaits both prerequisites before its one native replay.
		form.linkerPrepareContact = hydrate;
		continue;
	}
	form.addEventListener('submit', async event => {
		if (event.defaultPrevented) return;
		if (form.dataset.linkerContactReady === '1' && nonce.value && requestId.value) return;
		event.preventDefault();
		event.stopImmediatePropagation();
		if (submitting) return;
		submitting = true;
		try {
			if (await hydrate() && form.isConnected) form.requestSubmit(event.submitter ?? undefined);
		} finally {
			submitting = false;
		}
	}, true);
}
