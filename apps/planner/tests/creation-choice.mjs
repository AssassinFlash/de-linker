import assert from "node:assert/strict";
import { act } from "react";
import { until } from "./dom-fixture.mjs";

export const creationChoice = () =>
	document.querySelector('select[name="stored_creation"]');

export async function chooseCreation(index = 1) {
	await until(() => creationChoice() && !creationChoice().disabled);
	const select = creationChoice();
	assert.ok(select.options[index]);
	await act(async () => {
		select.selectedIndex = index;
		select.dispatchEvent(new window.Event("change", { bubbles: true }));
	});
}
