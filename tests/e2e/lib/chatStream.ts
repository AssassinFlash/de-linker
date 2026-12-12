import type { Page } from '@playwright/test';

type WindowWithProbe = Window & { observedGenieStream?: Promise<string> };

/** Chromium does not retain SSE bodies for Network.getResponseBody. Tee the
 * browser's next same-origin stream and leave the SDK's own reader intact. */
export async function observeChat(page: Page) {
	await page.evaluate(() => {
		const view = window as WindowWithProbe;
		const native = window.fetch;
		delete view.observedGenieStream;
		window.fetch = async (input, options) => {
			const url = new URL(
				input instanceof Request ? input.url : String(input),
				location.href
			);
			if (
				url.origin !== location.origin ||
				url.pathname !== '/wp-json/linker/v1/genie/chat'
			)
				return native(input, options);
			window.fetch = native;
			const response = native(input, options);
			view.observedGenieStream = response.then((reply) =>
				reply.clone().text()
			);
			return response;
		};
	});
	return async () =>
		page.evaluate(async () => {
			const view = window as WindowWithProbe;
			const captured = view.observedGenieStream;
			if (!captured) throw Error('No Genie stream observed');
			try {
				return await captured;
			} finally {
				delete view.observedGenieStream;
			}
		});
}
