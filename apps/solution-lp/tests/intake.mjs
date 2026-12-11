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

test("inquiry sends only contact and campaign fields and counts a confirmed HTTP 200 once", async (t) => {
	const requests = [];
	const statuses = [422, 201, 200];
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
	await assert.rejects(submitInquiry(fields), /Invalid input/);
	await assert.rejects(submitInquiry(fields));
	assert.deepEqual(events, []);
	assert.equal(await submitInquiry(fields), "DLK-LP-20261211-TEST");
	assert.deepEqual(events, [["generate_lead", { lead_surface: "lp_de" }]]);
	const [[url, init]] = requests;
	assert.equal(url, config.inquiryUrl);
	assert.equal(init.credentials, "same-origin");
	assert.equal(init.referrerPolicy, "origin");
	const { attachment, ...post } = Object.fromEntries(init.body);
	assert.equal(attachment.name, "load.csv");
	assert.deepEqual(post, {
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
