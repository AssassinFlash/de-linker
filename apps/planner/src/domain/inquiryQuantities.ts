import type { JsonObject } from "../data/protocol.ts";
import { readObject } from "../data/readProtocol.ts";

/** The current report owns purchase counts. The review may already include spares. */
export function inquiryPlan(inputs: JsonObject, purchases: unknown) {
	const plan = purchases === undefined ? undefined : readObject(purchases);
	const saved = readObject(inputs.inquiry_quantities ?? {});
	return (productId: number, current: number): number | null => {
		const key = String(productId);
		const previous = saved[key];
		// Older reports omit the baseline. An existing override makes the
		// displayed count ambiguous after a redesign, so ask for a new report.
		if (!plan) return previous === undefined ? current : null;
		const planned = plan[key];
		if (typeof planned !== "number") return null;
		const request = readObject(previous ?? {});
		const expected =
			request.planned_purchase === planned ? request.requested : planned;
		return expected === current ? planned : null;
	};
}

/** Requested units belong to the inquiry. Engineering inputs still describe the complete system. */
export function changeInquiryQuantity(
	inputs: JsonObject,
	productId: number,
	planned: number,
	next: number,
): JsonObject {
	const quantities = { ...readObject(inputs.inquiry_quantities ?? {}) };
	const key = String(productId);
	if (next === planned) delete quantities[key];
	else quantities[key] = { planned_purchase: planned, requested: next };
	const { inquiry_quantities: _previous, ...project } = inputs;
	return Object.keys(quantities).length
		? { ...project, inquiry_quantities: quantities }
		: project;
}
