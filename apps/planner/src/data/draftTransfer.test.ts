import assert from "node:assert/strict";
import test from "node:test";
import { readInquiryForm } from "./draftTransfer.ts";

const project = "1".repeat(32);
const line = {
	product_id: 11,
	label: "Cabinet",
	quantity: 1,
	project_id: project,
};
const form = (items: unknown[]) => ({
	schema_version: 1,
	inquiry_form_html: "<form></form>",
	inquiry_lines: items,
});

test("a report total cannot silently round a fractional or overflowing product count", () => {
	for (const value of [
		null,
		[],
		{ ...line, quantity: 0.5 },
		{ ...line, quantity: Number.MAX_SAFE_INTEGER },
	]) {
		assert.throws(() => readInquiryForm(form([line, value]), project), {
			code:
				value === null || Array.isArray(value)
					? "invalid_json_object"
					: "invalid_draft_receipt",
		});
	}
	const fractional = {
		...line,
		quantity: 0.5,
		cart_key: "one",
		project_id: null,
	};
	assert.equal(readInquiryForm(form([fractional])).lines[0]?.quantity, 0.5);
});

test("nested metadata still receives the complete transport checks", () => {
	for (const [value, code] of [
		[Infinity, "invalid_json_number"],
		[new Date(), "invalid_json_object"],
		[
			{
				get field() {
					throw Error("unexpected read");
				},
			},
			"invalid_json_accessor",
		],
	] as const) {
		assert.throws(
			() => readInquiryForm(form([{ ...line, note: { value } }]), project),
			{ code },
		);
	}
});
