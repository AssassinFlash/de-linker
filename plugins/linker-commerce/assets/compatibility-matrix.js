/* Each matrix section keeps its own filter. Only rendered choices can become inquiry notes. */
(() => {
	const matrix = document.getElementById('linker-compatibility-matrix');
	const filters = Array.from(document.querySelectorAll('.lk-matrix-filters'));
	if (!filters.length) return;

	function select(group, button) {
		const series = button.dataset.seriesFilter;
		for (const choice of group.querySelectorAll('[data-series-filter]')) {
			choice.setAttribute('aria-pressed', String(choice === button));
		}
		for (const entry of group.parentElement.querySelectorAll('[data-matrix-series]')) {
			const selected = entry.dataset.matrixSeries === series;
			entry.dataset.seriesFiltered = series && !selected ? '1' : '0';
			entry.open = selected;
		}
	}

	function sync(section) {
		if (!matrix) return;
		const current = new URL(location.href);
		const links = Array.from(document.querySelectorAll('a[data-linker-language-choice][href]'))
			.map(link => ({link, url: new URL(link.href)}))
			.filter(({url}) => url.origin === location.origin);
		const urls = [current, ...links.map(item => item.url)];
		const lines = [];
		for (const group of filters) {
			const key = 'series-' + group.parentElement.id;
			const series = group.querySelector('[data-series-filter][aria-pressed="true"]')?.dataset.seriesFilter;
			for (const url of urls) {
				if (series) url.searchParams.set(key, series);
				else url.searchParams.delete(key);
			}
			if (series) lines.push(group.getAttribute('aria-label') + ' · ' + series);
		}
		if (section) current.hash = section.id;
		if (current.href !== location.href) history.replaceState(history.state, '', current);
		const inSection = filters.some(group => '#' + group.parentElement.id === current.hash);
		for (const {link, url} of links) {
			if (inSection) url.hash = current.hash;
			link.href = url.href;
		}

		matrix.dataset.inquiryNotes = lines.join('\n');
		// A selected pairing needs the same editable preview as the floating chat entry.
		const quote = matrix.querySelector('.lk-matrix-handoff [data-linker-direct-inquiry]:not(.lk-wa-pill)');
		const chat = matrix.querySelector('.lk-matrix-handoff a.lk-wa-pill');
		if (quote && chat) {
			if (lines.length) chat.dataset.linkerDirectInquiry = JSON.stringify({ ...JSON.parse(quote.dataset.linkerDirectInquiry), tab: 'wa' });
			else delete chat.dataset.linkerDirectInquiry;
		}
	}

	const query = new URLSearchParams(location.search);
	for (const group of filters) {
		const section = group.parentElement;
		const value = query.get('series-' + section.id);
		const restored = value && Array.from(group.querySelectorAll('[data-series-filter]'))
			.find(button => button.dataset.seriesFilter === value);
		if (restored) select(group, restored);
		group.addEventListener('click', event => {
			const button = event.target.closest('[data-series-filter]');
			if (!button) return;
			select(group, button);
			sync(section);
		});
		group.hidden = false;
	}
	sync();
})();
