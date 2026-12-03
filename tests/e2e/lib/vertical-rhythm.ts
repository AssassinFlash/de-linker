/**
 * Measure rendered, visible neighbors. Side-by-side columns have a horizontal
 * gap; only neighbors that share horizontal space form a vertical pair.
 */
export function measureVerticalRhythm() {
	const gaps: {
		component: string;
		from: string;
		to: string;
		axis: string;
		px: number;
		minimum: number;
	}[] = [];
	function visible(el: Element) {
		const r = el.getBoundingClientRect();
		return (
			r.width > 0 &&
			r.height > 0 &&
			getComputedStyle(el).visibility === 'visible' &&
			!el.matches('.screen-reader-text, .sr-only')
		);
	}
	function select(selector: string) {
		return Array.from(document.querySelectorAll(selector)).filter(visible);
	}
	function name(el: Element) {
		return el.id
			? '#' + el.id
			: el.tagName.toLowerCase() +
					Array.from(el.classList, (c) => '.' + c).join('');
	}
	function pair(
		component: string,
		a: Element,
		b: Element,
		minimum: number,
		verticalOnly = false
	) {
		const first = a.getBoundingClientRect(),
			second = b.getBoundingClientRect();
		const sideBySide =
			(first.right <= second.left || second.right <= first.left) &&
			Math.min(first.bottom, second.bottom) >
				Math.max(first.top, second.top);
		const stacked = !sideBySide;
		if (verticalOnly && !stacked) return;
		const px = stacked
			? second.top - first.bottom
			: Math.max(second.left - first.right, first.left - second.right);
		gaps.push({
			component,
			from: name(a),
			to: name(b),
			axis: stacked ? 'vertical' : 'horizontal',
			px,
			minimum,
		});
	}
	function neighbor(
		el: Element,
		direction: 'previousElementSibling' | 'nextElementSibling'
	) {
		let other = el[direction];
		while (other && !visible(other)) other = other[direction];
		return other;
	}

	const excluded =
		'.sf-card-actions, .lk-model-card, .lk-ch-model-actions, .lk-inquiry-handoff, .linker-contact-invitation-actions';
	const conversions = select(
		'.lk-inquiry-actions, .lk-inquiry-handoff'
	).filter(
		(el) => el.matches('.lk-inquiry-handoff') || !el.closest(excluded)
	);
	for (const el of conversions) {
		const before = neighbor(el, 'previousElementSibling'),
			after = neighbor(el, 'nextElementSibling');
		if (before) pair('conversion', before, el, 16, true);
		if (after) pair('conversion', el, after, 16, true);
	}
	function vertical(
		component: string,
		a: string,
		b: string,
		minimum: number
	) {
		const first = select(a)[0],
			second = select(b)[0];
		if (first && second) {
			gaps.push({
				component,
				from: name(first),
				to: name(second),
				axis: 'vertical',
				px:
					second.getBoundingClientRect().top -
					first.getBoundingClientRect().bottom,
				minimum,
			});
		}
	}
	function row(component: string, selector: string, minimum: number) {
		for (const el of select(selector)) {
			const next = neighbor(el, 'nextElementSibling');
			if (next?.matches(selector)) pair(component, el, next, minimum);
		}
	}
	vertical(
		'solution toolkit',
		'#engineering-matrices .lk-sol-toolkit-bar',
		'#engineering-matrices > .lk-inquiry-handoff',
		20
	);
	vertical(
		'compare tabs',
		'#linker-compare .lk-cmp-tabs',
		'#linker-compare .lk-cmp-show-all',
		14
	);
	vertical(
		'footer',
		'#tv-footer-v2 .footer-console',
		'#tv-footer-v2 .tv-footer-bar',
		16
	);
	row('footer language', '#tv-footer-v2 .tv-footer-lang-seg > a', 4);
	row('guide pager', '#linker-faq-page .linker-library-pager > button', 8);
	row('home steps', '#living-proof-tools .m3-step-btn', 6);
	row('home mobile steps', '#living-proof-tools .m3-mpill', 6);
	function links(selector: string) {
		return select(selector).map((el) => {
			const css = getComputedStyle(el);
			return {
				border: parseFloat(css.borderTopWidth),
				decoration: css.textDecorationLine,
			};
		});
	}
	return {
		gaps,
		orphans: document.querySelectorAll(
			'section#engineering-matrices > .lk-inquiry-actions, .pdp-content > .pdp-compatibility-actions > .lk-inquiry-actions, .lk-blog-equipment > .lk-inquiry-actions'
		).length,
		conversions: conversions.length,
		sizing: select('.pdp-compatibility-check .lk-inquiry-handoff').length,
		toolkit: select('#engineering-matrices .lk-sol-toolkit-bar > a').length,
		handoffs: select('.lk-inquiry-handoff').length,
		articleInvitations: select('.linker-contact-invitation').length,
		faq: links('#linker-engineering-toolkit .lk-compliance-links a'),
		compatibility: links(
			'#linker-compatibility-matrix .lk-matrix-handoff > a'
		),
		overflow:
			document.documentElement.scrollWidth -
			document.documentElement.clientWidth,
	};
}
