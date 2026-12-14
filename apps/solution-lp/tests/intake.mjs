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
	const { attachment, request_id, receipt_token, ...post } = Object.fromEntries(
		init.body,
	);
	assert.match(request_id, /^[a-f0-9]{32}$/);
	assert.match(receipt_token, /^[a-f0-9]{32}$/);
	assert.notEqual(request_id, receipt_token);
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
	slot.closest = () => element;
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

test("retry after a lost receipt keeps the request ID until confirmation", async (t) => {
	const ids = [];
	t.mock.method(globalThis, "fetch", async (_url, { body }) => {
		ids.push(body.get("request_id"));
		if (ids.length === 1) throw new TypeError("lost response");
		if (ids.length === 2) return new Response("{");
		return Response.json({ ok: true, reference: "DLK-LP-20261213-AB12" });
	});
	const fields = {
		source_slot: "desk_form",
		work_email: "lost@example.test",
		name_company: "Example",
		country: "DE",
		gdpr: true,
	};
	await assert.rejects(submitInquiry(fields, new EventTarget()));
	await assert.rejects(submitInquiry(fields, new EventTarget()));
	await submitInquiry(fields, new EventTarget());
	await submitInquiry(fields, new EventTarget());
	assert.match(ids[0], /^[a-f0-9]{32}$/);
	assert.equal(ids[1], ids[0]);
	assert.equal(ids[2], ids[0]);
	assert.notEqual(ids[3], ids[0]);
});

test("retries preserve the original desk or quick entry and isolate changed drafts and attachment bytes", async (t) => {
	const attempts = [];
	t.mock.method(globalThis, "fetch", async (_url, { body }) => {
		attempts.push({
			id: body.get("request_id"),
			secret: body.get("receipt_token"),
			slot: body.get("source_slot"),
		});
		return Response.json({ message: "Unavailable" }, { status: 503 });
	});
	const file = (bytes) => new File([bytes], "load.csv");
	const fields = {
		source_slot: "desk_form",
		country: "DE",
		work_email: "retry@example.test",
		gdpr: true,
		attachment: file("a,1"),
	};
	for (const change of [
		{},
		{ notes: "new" },
		{ attachment: file("a,2") },
		{ attachment: undefined },
		{ source_slot: "drawer_form", attachment: file("a,1") },
	]) {
		await assert.rejects(
			submitInquiry({ ...fields, ...change }, new EventTarget()),
			/Eingang/,
		);
	}
	assert.equal(new Set(attempts.map(({ id }) => id)).size, 4);
	assert.deepEqual(attempts[4], attempts[0]);
	for (const source_slot of ["side_card", "exit_modal", "concierge_popover"]) {
		await assert.rejects(
			submitInquiry(
				{
					source_slot,
					work_email: "quick@example.test",
					country: "DE",
					gdpr: true,
				},
				new EventTarget(),
			),
		);
	}
	assert.deepEqual(attempts[5], attempts[6]);
	assert.deepEqual(attempts[5], attempts[7]);
	assert.equal(attempts[5].slot, "side_card");
});

test("overlapping submissions share a receipt and only count one conversion, even when tracking throws", async (t) => {
	const requests = [];
	let release;
	const bothSent = new Promise((resolve) => {
		release = resolve;
	});
	t.mock.method(globalThis, "fetch", async (_url, { body }) => {
		requests.push(body.get("request_id"));
		if (requests.length === 2) release();
		await bothSent;
		return Response.json({ ok: true, reference: "DLK-LP-20261213-E123" });
	});
	const track = t.mock.method(window, "linkerTrack", () => {
		throw new Error("analytics disabled");
	});
	const fields = {
		source_slot: "side_card",
		work_email: "duplicate@example.test",
		country: "AT",
		gdpr: true,
	};
	const receipts = await Promise.all([
		submitInquiry(fields, new EventTarget()),
		submitInquiry(fields, new EventTarget()),
	]);
	assert.deepEqual(receipts, ["DLK-LP-20261213-E123", "DLK-LP-20261213-E123"]);
	assert.equal(requests[0], requests[1]);
	assert.equal(track.mock.callCount(), 1);
});

test("a malformed success cannot confirm the original request", async (t) => {
	const requests = [];
	t.mock.method(globalThis, "fetch", async (_url, { body }) => {
		requests.push(body.get("request_id"));
		return Response.json({
			ok: true,
			reference: requests.length === 1 ? "unknown" : "DLK-LP-20261213-T123",
		});
	});
	const fields = {
		source_slot: "side_card",
		work_email: "pending@example.test",
		country: "AT",
		gdpr: true,
	};
	await assert.rejects(submitInquiry(fields, new EventTarget()), /Eingang/);
	assert.equal(
		await submitInquiry(fields, new EventTarget()),
		"DLK-LP-20261213-T123",
	);
	assert.equal(requests[0], requests[1]);
});

function tab(t) {
	const storage = new Map();
	window.sessionStorage = {
		getItem: (key) => storage.get(key) ?? null,
		setItem: (key, value) => storage.set(key, value),
		removeItem: (key) => storage.delete(key),
	};
	t.after(() => delete window.sessionStorage);
	return storage;
}

const draft = {
	surface: "de",
	source_slot: "desk_form",
	work_email: "resume@example.test",
	name_company: "Example Private",
	notes: "Private note",
	gdpr: "1",
	gclid: "Click.1",
};
const restart = async (instance) =>
	(await import(`../src/inquiryAttempts.ts?instance=${instance}`))
		.inquiryAttempt;

test("a same-tab restart can recover the matching upload without saving form fields or attribution", async (t) => {
	const storage = tab(t);
	const attempt = await restart("first");
	assert.equal(storage.size, 0);
	const file = (bytes = "private bytes") => new File([bytes], "private.csv");
	const first = await attempt(draft, file());
	assert.equal(storage.size, 1);
	assert.doesNotMatch(
		JSON.stringify([...storage]),
		/example|private|click\.1|gclid|email|notes|csv/i,
	);
	const retry = await restart("after-reload");
	const changed = await retry(draft, file("different bytes"));
	assert.notEqual(changed.fields.request_id, first.fields.request_id);
	const matching = await retry(
		{ ...draft, source_slot: "drawer_form" },
		file(),
	);
	assert.deepEqual(matching.fields, first.fields);
	assert.equal(matching.confirm(), true);
	assert.equal(matching.confirm(), false);
	assert.equal(
		JSON.stringify([...storage]).includes(first.fields.receipt_token),
		false,
	);
	const later = await restart("after-confirm");
	const other = await later(draft, file("different bytes"));
	assert.deepEqual(other.fields, changed.fields);
	other.confirm();
	assert.equal(storage.size, 0);
	assert.notEqual(
		(await later(draft, file())).fields.request_id,
		first.fields.request_id,
	);
});

test("unconfirmed credentials expire and invalid or blocked storage cannot prevent sending", async (t) => {
	const storage = tab(t);
	let now = Date.now();
	t.mock.method(Date, "now", () => now);
	const attempt = await restart("recent");
	const first = await attempt(draft);
	now += 30 * 60 * 1000;
	const expired = await restart("expired");
	const again = await expired(draft);
	assert.notEqual(again.fields.request_id, first.fields.request_id);
	assert.equal(
		JSON.stringify([...storage]).includes(first.fields.receipt_token),
		false,
	);
	const [key] = storage.keys();
	storage.set(key, "{invalid");
	const corrupt = await restart("corrupt");
	assert.notEqual(
		(await corrupt(draft)).fields.request_id,
		again.fields.request_id,
	);
	Object.defineProperty(window, "sessionStorage", {
		configurable: true,
		get: () => {
			throw new DOMException("Blocked", "SecurityError");
		},
	});
	const blocked = await restart("blocked");
	const offline = await blocked(draft);
	assert.deepEqual((await blocked(draft)).fields, offline.fields);
	offline.confirm();
	assert.notEqual(
		(await blocked(draft)).fields.request_id,
		offline.fields.request_id,
	);
});

test("tab recovery requires a valid consent choice and purges expired credentials even without a retry", async (t) => {
	const storage = tab(t);
	let now = Date.now();
	t.mock.method(Date, "now", () => now);
	let release;
	window.setTimeout = (callback, delay) => {
		release = () => {
			now += delay;
			callback();
		};
		return 1;
	};
	window.clearTimeout = () => {};
	t.after(() => {
		delete window.setTimeout;
		delete window.clearTimeout;
	});
	const attempt = await restart("expiry");
	await attempt({ ...draft, gdpr: "0" });
	await attempt({ ...draft, website: "bot" });
	assert.equal(storage.size, 0);
	const first = await attempt(draft);
	assert.equal(storage.size, 1);
	release();
	assert.equal(storage.size, 0);
	assert.notEqual(
		(await attempt(draft)).fields.request_id,
		first.fields.request_id,
	);
});

test("confirming one request during a second digest cannot lose the other tab recovery", async (t) => {
	tab(t);
	const attempt = await restart("overlap");
	const first = await attempt(draft);
	const revised = { ...draft, notes: "another submission" };
	const other = attempt(revised);
	first.confirm();
	const second = await other;
	const reload = await restart("other");
	assert.equal(
		(await reload(revised)).fields.request_id === second.fields.request_id,
		true,
	);
});
