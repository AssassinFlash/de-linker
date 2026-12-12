import assert from "node:assert/strict";
import { test } from "node:test";

const config = {
	lang: "de",
	assetBaseUrl: "/wp-content/plugins/linker-commerce/assets/solution-lp/media/",
	inquiryUrl: "/wp-json/linker/v1/lp-inquiry",
	arrivalUrl: "/wp-json/linker/v1/lp-arrival",
};
const { origin, pathname, search } = new URL(
	"https://example.test/de/gewerbespeicher-systeme/?gclid=Click.1&wbraid=other&utm_campaign=PV+Fr%C3%BChjahr&q=private",
);
globalThis.location = { origin, pathname, search };
const events = [];
globalThis.window = {
	location,
	linkerSolutionLpConfig: config,
	linkerTrack: (...args) => events.push(args),
};
const { lpAsset, otherLanguageUrl, recordArrival, submitInquiry } =
	await import("../src/landing.ts");

test("language navigation preserves the exact query and media resolves beside the compiled bundle", () => {
	assert.equal(otherLanguageUrl(), "/commercial-energy-storage/" + search);
	config.lang = "en";
	try {
		assert.equal(otherLanguageUrl(), "/de/gewerbespeicher-systeme/" + search);
	} finally {
		config.lang = "de";
	}
	assert.equal(
		lpAsset("assets/raw/site.webp"),
		config.assetBaseUrl + "raw/site.webp",
	);
});

test("arrival is a cookie-free aggregate, excluding reload and history traversals", (t) => {
	const requests = [];
	t.mock.method(globalThis, "fetch", async (...args) => {
		requests.push(args);
	});
	const entries = t.mock.method(performance, "getEntriesByType", () => [
		{ type: "navigate" },
	]);
	recordArrival();
	for (const type of ["reload", "back_forward"]) {
		entries.mock.mockImplementation(() => [{ type }]);
		recordArrival();
	}
	assert.equal(requests.length, 1);
	const [[url, options]] = requests;
	assert.equal(url, config.arrivalUrl);
	assert.equal(options.method, "POST");
	assert.equal(options.credentials, "omit");
	assert.equal(options.referrerPolicy, "origin");
	assert.equal(options.keepalive, true);
	assert.deepEqual(JSON.parse(options.body), {
		surface: "de",
		click_kind: "gclid",
	});
});

test("a landing inquiry can send with verification disabled and no provider", async (t) => {
	const requests = [];
	t.mock.method(globalThis, "fetch", async (url, { body }) => {
		requests.push(body);
		return Response.json({ ok: true, reference: "DLK-LP-20261211-TEST" });
	});
	const id = await submitInquiry(
		{
			source_slot: "side_card",
			work_email: "project@example.test",
			country: "DE",
			gdpr: true,
			website: "",
		},
		new EventTarget(),
	);
	assert.equal(id, "DLK-LP-20261211-TEST");
	assert.equal(requests.length, 1);
	assert.equal(requests[0].has("cf-turnstile-response"), false);
	events.length = 0;
});

test("a fresh LP proof accompanies each attempt and only a confirmed HTTP 200 counts", async (t) => {
	const requests = [];
	config.turnstileEnabled = true;
	t.after(() => delete config.turnstileEnabled);
	const statuses = [422, 201, 200];
	const element = new EventTarget();
	const slot = new EventTarget();
	element.querySelector = () => slot;
	let releases = 0;
	let issued = 0;
	window.linkerTurnstile = {
		mount(node, action, callback) {
			assert.equal(node, slot);
			assert.equal(action, "lp_inquiry");
			queueMicrotask(() => callback("", "retrying"));
			queueMicrotask(() => callback("proof-" + ++issued));
			return () => releases++;
		},
	};
	t.after(() => delete window.linkerTurnstile);
	t.mock.method(globalThis, "fetch", async (...args) => {
		requests.push(args);
		const status = statuses.shift();
		const body =
			status === 422
				? { ok: false, message: "Invalid input" }
				: { ok: true, reference: "DLK-LP-20261211-TEST" };
		return Response.json(body, { status });
	});
	const fields = {
		source_slot: "desk_form",
		scale: "135-500kw",
		country: "EU",
		work_email: "project@example.test",
		name_company: "Solar GmbH",
		notes: "",
		attached_blueprint: "",
		gdpr: true,
		website: "",
		attachment: new File(["load"], "load.csv"),
	};
	await assert.rejects(submitInquiry(fields, element), /Invalid input/);
	await assert.rejects(submitInquiry(fields, element));
	assert.deepEqual(events, []);
	assert.equal(await submitInquiry(fields, element), "DLK-LP-20261211-TEST");
	assert.deepEqual(events, [["generate_lead", { lead_surface: "lp_de" }]]);
	assert.equal(releases, 3);
	assert.deepEqual(
		requests.map(([, req]) => req.body.get("cf-turnstile-response")),
		["proof-1", "proof-2", "proof-3"],
	);
	const [[url, init]] = requests;
	assert.equal(url, config.inquiryUrl);
	assert.equal(init.credentials, "same-origin");
	assert.equal(init.referrerPolicy, "origin");
	const { attachment, ...post } = Object.fromEntries(init.body);
	assert.equal(attachment.name, "load.csv");
	assert.deepEqual(post, {
		"cf-turnstile-response": "proof-1",
		source_slot: "desk_form",
		scale: "135-500kw",
		country: "OTHER",
		work_email: "project@example.test",
		name_company: "Solar GmbH",
		notes: "",
		attached_blueprint: "",
		gdpr: "1",
		website: "",
		gclid: "Click.1",
		wbraid: "other",
		utm_campaign: "PV Frühjahr",
		surface: "de",
		landing_path: pathname,
	});
});

test("when enabled, a missing widget, expired proof or closed form never sends inquiry data", async (t) => {
	config.turnstileEnabled = true;
	t.after(() => delete config.turnstileEnabled);
	const fetch = t.mock.method(globalThis, "fetch", async () =>
		Response.json({ ok: true, reference: "unexpected" }),
	);
	const element = new EventTarget();
	const slot = new EventTarget();
	element.querySelector = () => slot;
	const fields = {
		source_slot: "concierge_popover",
		gdpr: true,
		work_email: "epc@example.test",
	};
	await assert.rejects(
		submitInquiry(fields, element),
		/Überprüfung.*sales@de-linker\.com/,
	);
	let cleanup = 0;
	let deliver;
	window.linkerTurnstile = {
		mount(node, action, onToken) {
			deliver = onToken;
			return () => cleanup++;
		},
	};
	t.after(() => delete window.linkerTurnstile);
	const { verificationSlot } = await import("../src/landing.ts");
	const detach = verificationSlot(slot);
	for (const cancel of [
		() => deliver(""),
		() => element.dispatchEvent(new Event("input")),
		detach,
	]) {
		const pending = submitInquiry(fields, element);
		cancel();
		deliver("stale-late-token");
		await assert.rejects(pending, /Überprüfung/);
	}
	assert.equal(cleanup, 3);
	assert.equal(fetch.mock.callCount(), 0);
});
