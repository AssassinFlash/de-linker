import assert from "node:assert/strict";
import { test } from "node:test";
import { canAutoOpen, shouldDock } from "../src/inquiryPrompt.ts";

test("automatic prompts yield to a visible form without closing a buyer's active capture", () => {
	const rect = { width: 1100, top: 650, bottom: 728 };
	let focused = false;
	let desktop = true;
	globalThis.window = {
		innerHeight: 900,
		matchMedia: () => ({ matches: desktop }),
	};
	globalThis.document = {
		querySelectorAll: () => [
			{ contains: () => focused, getBoundingClientRect: () => rect },
		],
	};
	try {
		assert.equal(canAutoOpen(), false);
		assert.equal(shouldDock("card", "scroll_depth", canAutoOpen()), true);
		assert.equal(shouldDock("card", "manual", false), false);
		assert.equal(shouldDock("capture", "scroll_depth", false), false);
		rect.top = 1000;
		rect.bottom = 1200;
		assert.equal(canAutoOpen(), true);
		focused = true;
		assert.equal(canAutoOpen(), false);
		focused = false;
		desktop = false;
		assert.equal(canAutoOpen(), false);
	} finally {
		delete globalThis.window;
		delete globalThis.document;
	}
});
