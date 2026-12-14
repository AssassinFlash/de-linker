import test from "node:test";
import assert from "node:assert/strict";
import { inquiryFields, newInquiry } from "../src/inquiryDraft.ts";

globalThis.location = new URL(
	"https://local.example.test/commercial-energy-storage/",
);
globalThis.window = {
	location,
	linkerSolutionLpConfig: { lang: "en", inquiryUrl: "/inquiry" },
};
const { submitInquiry, verificationSlot } = await import("../src/landing.ts");

test("a closing form cannot start a new submission until it is reopened", async (t) => {
	const slot = new EventTarget();
	const form = new EventTarget();
	form.querySelector = () => slot;
	slot.closest = () => form;
	const fields = {
		work_email: "closed@example.test",
		source_slot: "exit_modal",
		country: "DE",
		gdpr: true,
	};
	const send = t.mock.method(globalThis, "fetch", async () =>
		Response.json({ ok: true, reference: "DLK-LP-20261214-TEST" }),
	);
	const mount = t.mock.fn((_slot, _action, success) => {
		success("valid");
		return () => {};
	});
	window.linkerTurnstile = { mount };
	t.after(() => {
		delete window.linkerTurnstile;
		delete window.linkerSolutionLpConfig.turnstileEnabled;
	});
	const close = verificationSlot(slot);
	close();
	for (const verify of [false, true]) {
		window.linkerSolutionLpConfig.turnstileEnabled = verify;
		await assert.rejects(submitInquiry(fields, form), /Verification failed/);
	}
	assert.equal(form.inert, true);
	assert.equal(send.mock.callCount(), 0);
	assert.equal(mount.mock.callCount(), 0);
	const closeAgain = verificationSlot(slot);
	assert.equal(form.inert, false);
	assert.equal(await submitInquiry(fields, form), "DLK-LP-20261214-TEST");
	assert.equal(send.mock.callCount(), 1);
	closeAgain();
});

test("a lost receipt survives different entry points and changing previews until the buyer makes a selection", async (t) => {
	const sent = [];
	t.mock.method(globalThis, "fetch", async (_url, { body }) => {
		sent.push([
			body.get("request_id"),
			body.get("receipt_token"),
			body.get("source_slot"),
			body.get("attached_blueprint"),
		]);
		throw new TypeError("lost receipt");
	});
	const draft = {
		...newInquiry(),
		name: "Installer",
		email: "retry@example.test",
		notes: "Please check the file",
		attachment: new File(["kw\n5\n"], "load.csv"),
	};
	for (const [slot, preview] of [
		["desk_form", ""],
		["exit_modal", "Peak shaving"],
		["side_card", "EV charging"],
		["concierge_popover", "Backup"],
		["drawer_form", ""],
	]) {
		await assert.rejects(
			submitInquiry(
				inquiryFields(draft, slot, "", true, preview),
				new EventTarget(),
			),
			/confirm receipt/,
		);
	}
	assert.equal(sent.length, 5);
	assert.equal(sent[0][2], "desk_form");
	assert.equal(sent[0][3], "");
	for (const request of sent) assert.deepEqual(request, sent[0]);
	const changed = { ...draft, selection: { title: "EV charging" } };
	await assert.rejects(
		submitInquiry(
			inquiryFields(changed, "side_card", "", true),
			new EventTarget(),
		),
		/confirm receipt/,
	);
	assert.notEqual(sent[5][0], sent[0][0]);
	assert.notEqual(sent[5][1], sent[0][1]);
	assert.deepEqual(sent[5].slice(2), ["side_card", "EV charging"]);
});

test("a stalled receipt releases the buyer to retry the same request", async (t) => {
	const requests = [];
	const inquiries = [];
	let started;
	const dispatched = new Promise((resolve) => {
		started = resolve;
	});
	const timers = new Map();
	t.mock.method(globalThis, "setTimeout", (cb, ms) => {
		timers.set(cb, ms);
		return cb;
	});
	t.mock.method(globalThis, "clearTimeout", (id) => timers.delete(id));
	window.linkerTrack = (name) => inquiries.push(name);
	t.after(() => delete window.linkerTrack);
	t.mock.method(globalThis, "fetch", async (_url, { signal, body }) => {
		requests.push([
			body.get("request_id"),
			body.get("receipt_token"),
			body.get("source_slot"),
		]);
		if (requests.length === 1) {
			started(signal);
			return new Promise((_, reject) =>
				signal?.addEventListener("abort", () => reject(signal.reason)),
			);
		}
		return Response.json({ ok: true, reference: "DLK-LP-20261214-TEST" });
	});
	const buyer = {
		work_email: "example@example.test",
		country: "DE",
		gdpr: true,
	};
	const pending = submitInquiry(
		{ ...buyer, source_slot: "drawer_form" },
		new EventTarget(),
	);
	const signal = await dispatched;
	assert.ok(signal instanceof AbortSignal);
	assert.equal(timers.size, 1);
	const [[expire, ms]] = timers;
	assert.ok(ms > 0 && ms <= 60000);
	expire();
	await assert.rejects(pending, /confirm receipt/);
	assert.deepEqual(inquiries, []);
	assert.equal(timers.size, 0);
	const reference = await submitInquiry(
		{ ...buyer, source_slot: "desk_form" },
		new EventTarget(),
	);
	assert.equal(reference, "DLK-LP-20261214-TEST");
	assert.deepEqual(requests[1], requests[0]);
	assert.deepEqual(inquiries, ["generate_lead"]);
	assert.equal(timers.size, 0);
});

test("the notes limit counts multipart line breaks and UTF-8 bytes without trimming the draft", async (t) => {
	const send = t.mock.method(globalThis, "fetch", async () =>
		Response.json({ ok: true, reference: "DLK-LP-20261214-TEST" }),
	);
	const draft = {
		...newInquiry(),
		name: "Installer",
		email: "limit@example.test",
		selection: { title: "Model", requirements: "Prüfung" },
		notes: "a".repeat(65525),
	};
	const submit = (form) =>
		submitInquiry(
			inquiryFields(form, "desk_form", "", true),
			new EventTarget(),
		);
	const over = { ...draft, notes: draft.notes + "b" };
	await assert.rejects(submit(over), /shorten/i);
	assert.equal(over.notes.length, 65526);
	assert.equal(send.mock.callCount(), 0);
	assert.equal(await submit(draft), "DLK-LP-20261214-TEST");
	assert.equal(send.mock.callCount(), 1);
	assert.equal(
		send.mock.calls[0].arguments[1].body.get("notes"),
		"Prüfung\n" + draft.notes,
	);
});
for (const verified of [false, true]) {
	test(
		"closing the form during attachment preparation cancels dispatch, verification=" +
			verified,
		async (t) => {
			let resume;
			let ready;
			const reading = new Promise((resolve) => (ready = resolve));
			const attachment = new File(["kw\n5\n"], "load.csv");
			const bytes = await attachment.arrayBuffer();
			t.mock.method(attachment, "arrayBuffer", async () => {
				ready();
				return new Promise((resolve) => (resume = () => resolve(bytes)));
			});
			const slot = new EventTarget();
			const form = new EventTarget();
			form.querySelector = () => slot;
			window.linkerSolutionLpConfig.turnstileEnabled = verified;
			window.linkerTurnstile = {
				mount(_, __, success) {
					success("ok");
					return () => {};
				},
			};
			t.after(() => {
				delete window.linkerTurnstile;
				delete window.linkerSolutionLpConfig.turnstileEnabled;
			});
			const send = t.mock.method(globalThis, "fetch", async () =>
				Response.json({ ok: true, reference: "DLK-LP-20261214-TEST" }),
			);
			const request = submitInquiry(
				{
					work_email: "pending@example.test",
					source_slot: "drawer_form",
					country: "DE",
					gdpr: true,
					attachment,
				},
				form,
			);
			await reading;
			slot.dispatchEvent(new Event("cancel"));
			resume();
			await assert.rejects(request, /Verification failed/);
			assert.equal(send.mock.callCount(), 0);
		},
	);
}
