/* Filter this section without removing any declarations from its native disclosures. */
document.querySelectorAll('.lk-matrix-filters').forEach(function (filters) {
	const groups = filters.parentElement.querySelectorAll('[data-matrix-series]');
	const buttons = filters.querySelectorAll('[data-series-filter]');
	filters.addEventListener('click', function (event) {
		const button = event.target.closest('[data-series-filter]');
		if (!button) return;
		const series = button.dataset.seriesFilter;
		buttons.forEach(function (choice) {
			choice.setAttribute('aria-pressed', String(choice === button));
		});
		groups.forEach(function (group) {
			const selected = group.dataset.matrixSeries === series;
			group.dataset.seriesFiltered = series && !selected ? '1' : '0';
			group.open = selected;
		});
	});
	filters.hidden = false;
});
