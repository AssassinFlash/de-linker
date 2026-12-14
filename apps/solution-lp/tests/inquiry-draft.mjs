import test from "node:test";
import assert from "node:assert/strict";
import { PORTFOLIO_FAMILIES, familyLabel } from "../src/data/portfolio.ts";
import {
	newInquiry,
	selectAttachment,
	detachSiteSelection,
	updateDraft,
	confirmInquiry,
	inquiryFields,
	clearSelection,
	updateShortlist,
} from "../src/inquiryDraft.ts";

const attachment = new File(["kw\n5\n"], "load.csv");
const selection = { title: "Selection", requirements: "Offer at 5 kW" };
const form = {
	...newInquiry(),
	name: " Installer ",
	email: " hello@example.test ",
	notes: "Keep this note",
	gdpr: true,
	country: "BE",
	selection,
	attachment,
};

test("all five entries submit the selected document, estimate and buyer's own notes", () => {
	for (const slot of [
		"desk_form",
		"drawer_form",
		"concierge_popover",
		"side_card",
		"exit_modal",
	]) {
		const fields = inquiryFields(form, slot, "", true, "Other site");
		assert.equal(fields.source_slot, slot);
		assert.equal(fields.work_email, "hello@example.test");
		assert.equal(fields.name_company, "Installer");
		assert.equal(fields.attachment, attachment);
		assert.equal(fields.attached_blueprint, "Selection");
		assert.equal(fields.notes, "Offer at 5 kW\nKeep this note");
	}
	assert.equal(inquiryFields(form, "side_card", "", false).gdpr, false);
});

test("the program cannot overwrite a draft in flight, including via other entry points", () => {
	const pending = { ...form, pending: true };
	assert.equal(
		updateDraft(pending, (current) => ({ ...current, country: "AT" })),
		pending,
	);
	assert.equal(updateDraft(pending, newInquiry()), pending);
});

test("the reference outlives its contact, upload and consent only until the next inquiry", () => {
	const received = confirmInquiry(
		{ ...form, pending: true },
		"DLK-LP-20261214-TEST",
	);
	assert.equal(received.reference, "DLK-LP-20261214-TEST");
	assert.equal(received.submitted, true);
	assert.equal(received.pending, false);
	assert.equal(received.gdpr, false);
	assert.equal(received.attachment, undefined);
	assert.deepEqual(
		[received.name, received.email, received.notes],
		["", "", ""],
	);
	const next = updateDraft(received, (p) => ({ ...p, submitted: false }));
	assert.equal(next.reference, "");
	assert.equal(next.selection, undefined);
	const fresh = updateDraft(received, (p) => ({
		...p,
		submitted: false,
		selection: { title: "New family" },
	}));
	assert.equal(fresh.selection.title, "New family");
});

test("the shortlist belongs to one draft and follows the buyer across forms", () => {
	assert.deepEqual(newInquiry().shortlistIds, []);
	const base = { ...form, selection: undefined };
	const selected = updateShortlist(base, ["gw-esa-261"]);
	assert.equal(selected.selection.title, "GoodWe ESA 125/261 kWh");
	assert.deepEqual(selected.shortlistIds, ["gw-esa-261"]);
	for (const entry of [
		"desk_form",
		"drawer_form",
		"side_card",
		"exit_modal",
		"concierge_popover",
	]) {
		assert.equal(
			inquiryFields(selected, entry, "", true).attached_blueprint,
			"GoodWe ESA 125/261 kWh",
		);
	}
	assert.equal(updateShortlist(selected, []).selection, undefined);
	assert.deepEqual(clearSelection(selected).shortlistIds, []);
	assert.equal(clearSelection(selected).selection, undefined);
	const receipt = confirmInquiry(selected, "DLK-LP-20261214-TEST");
	assert.deepEqual(receipt.shortlistIds, []);
	const next = updateDraft(receipt, (p) => ({
		...p,
		email: "another@example.test",
	}));
	assert.deepEqual(next.shortlistIds, []);
	assert.equal(
		inquiryFields(next, "exit_modal", "", true).attached_blueprint,
		"",
	);
	const kept = updateShortlist(form, ["gw-esa-261"]);
	assert.equal(kept.selection, selection);
	const attached = updateShortlist(kept, kept.shortlistIds, true);
	assert.equal(attached.selection.title, "GoodWe ESA 125/261 kWh");
	assert.equal(attached.notes, form.notes);
});

test("project edits remove an outdated estimate and keep the buyer's draft", () => {
	const moved = updateDraft(form, (p) => ({ ...p, country: "AT" }));
	assert.equal(moved.selection, undefined);
	assert.equal(moved.estimateRemoved, true);
	assert.equal(moved.notes, form.notes);
	assert.equal(moved.attachment, attachment);
	const independent = { ...form, selection: { title: "Requested product" } };
	assert.equal(
		updateDraft(independent, (p) => ({ ...p, scale: "30-135kw" })).selection,
		independent.selection,
	);
});

test("the whole catalogue reaches both the desk and quick forms without truncating the buyer's note", () => {
	const buyer = { ...form, notes: "Prüfung für den Standort Köln" };
	for (const size of [17, 18, 24]) {
		const items = PORTFOLIO_FAMILIES.slice(0, size);
		const selected = updateShortlist(
			buyer,
			items.map((item) => item.id),
			true,
		);
		for (const slot of [
			"desk_form",
			"drawer_form",
			"side_card",
			"exit_modal",
			"concierge_popover",
		]) {
			const { attached_blueprint, notes } = inquiryFields(
				selected,
				slot,
				"",
				true,
			);
			assert.ok(
				[...attached_blueprint].length <= 500,
				`title length ${attached_blueprint.length}`,
			);
			assert.ok(attached_blueprint.length);
			assert.ok(notes.endsWith(buyer.notes));
			for (const item of items)
				assert.ok(
					(attached_blueprint + "\n" + notes).includes(familyLabel(item)),
				);
			if (size === 17) assert.equal(notes, buyer.notes);
			else assert.equal(attached_blueprint, `Portfolio (${size})`);
		}
		assert.equal(selected.notes, buyer.notes);
	}
});

test("the attachment is a snapshot of the picker, even after its FileList is cleared", async () => {
	const files = [attachment];
	const change = selectAttachment(files, "unavailable");
	files.length = 0;
	assert.equal(change.attachment, attachment);
	assert.equal(change.error, "");
	assert.equal(selectAttachment(files, "unavailable"), null);
	for (const invalid of [
		[new File([], "empty.csv")],
		[{ size: 10 * 1024 * 1024 + 1 }],
		[attachment, attachment],
	]) {
		const next = { ...form, ...selectAttachment(invalid, "unavailable") };
		assert.equal(next.attachment, undefined);
		assert.equal(next.error, "unavailable");
	}
});

test("the hero revises its own selection without detaching a separate product request", async () => {
	const hero = {
		...form,
		selection: { title: "Peak shaving", fromHero: true },
	};
	assert.equal(detachSiteSelection(hero).selection, undefined);
	assert.equal(detachSiteSelection(form).estimateRemoved, true);
	const other = { ...form, selection: { title: "Independent" } };
	assert.equal(detachSiteSelection(other), other);
});
