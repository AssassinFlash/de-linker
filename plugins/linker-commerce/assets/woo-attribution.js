/* Woo 11.3 initializes or erases Sourcebuster as soon as its native script runs. */
(() => {
	'use strict';
	const woo = window.wc_order_attribution;
	const attribution = window.linkerAttribution;
	if (!woo?.params || !attribution) return;
	woo.params.consentCategory = 'statistics';

	function sync(choice) {
		if (choice === null) return;
		if (typeof woo.setOrderTracking === 'function') {
			if (woo.params.allowTracking !== choice) woo.setOrderTracking(choice);
			return;
		}
		woo.params.allowTracking = choice;
		const held = document.querySelector('script[data-linker-woo-attribution]');
		if (!held) return;
		const script = document.createElement('script');
		for (const attribute of held.attributes) {
			if (!['type', 'data-linker-woo-attribution'].includes(attribute.name)) {
				script.setAttribute(attribute.name, attribute.value);
			}
		}
		held.replaceWith(script);
	}
	window.linkerWooConsent = sync;
	sync(attribution.choice());
	document.addEventListener('wp_consent_type_defined', () => {
		const choice = attribution.choice();
		if (choice !== null) attribution.onConsentChange(choice);
	});
})();
