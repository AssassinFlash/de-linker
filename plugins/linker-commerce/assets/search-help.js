/* Enhance only the empty site search. The journal and the catalogue keep their own controls. */
(() => {
	const section = document.getElementById('tv-blog-search-v1');
	const field = section?.querySelector('#site-search');
	const empty = section?.querySelector('.journal-empty');
	if (!field || !empty) return;

	const de = document.documentElement.lang.startsWith('de');
	const actions = document.createElement('div');
	actions.className = 'journal-search-help';

	function button(label, useTerm) {
		const control = document.createElement('button');
		control.type = 'button';
		control.textContent = label;
		control.addEventListener('click', event => {
			const term = field.value.trim();
			if (!term) {
				event.preventDefault();
				field.focus();
				return;
			}
			useTerm(term, control);
		});
		actions.append(control);
		return control;
	}

	if (document.querySelector('[data-linker-genie-mount]')) {
		const ask = button(de ? 'Genie fragen' : 'Ask Genie', (message, trigger) => {
			window.dispatchEvent(new CustomEvent('linker-genie-ask', { detail: { message, trigger } }));
		});
		ask.setAttribute('aria-controls', 'linker-genie-mount');
	}
	if (document.getElementById('lk-direct-inquiry-dialog')?.showModal) {
		const team = button(de ? 'Produkt anfragen' : 'Ask about a product', (title, trigger) => {
			// The existing dialog handles this click after the editable query has been read.
			trigger.dataset.linkerDirectInquiry = JSON.stringify({ surface: 'site-search', title, intent: 'product', label: de ? 'Suchbegriff' : 'Search term' });
		});
		team.dataset.linkerDirectInquiry = '{}';
		team.setAttribute('aria-haspopup', 'dialog');
	}
	if (actions.childElementCount) {
		const hint = empty.querySelector('p');
		if (hint) hint.textContent = de
			? 'Prüfen Sie die Schreibweise oder lassen Sie sich bei der Suche helfen.'
			: 'Check the spelling or use your search term above to ask for help.';
		empty.querySelector('a')?.before(actions);
	}
})();
