import assert from "node:assert/strict";
import { test } from "node:test";
import { IDBFactory } from "fake-indexeddb";
import { clearCreationsForProject } from "./recoveryIntents.ts";
import { DraftStore } from "./DraftStore.ts";

const own = "a".repeat(64),
	claimed = "b".repeat(64),
	foreign = "c".repeat(64);
const removed = "1".repeat(32),
	kept = "2".repeat(32);
function creation(title = "New project") {
	return JSON.stringify({
		schema_version: 1,
		title,
		inputs: {},
		key: crypto.randomUUID(),
	});
}

test("only the acknowledged project ID can retire a creation from this account or its claimed guest", async (t) => {
	const previous = Object.getOwnPropertyDescriptor(globalThis, "indexedDB");
	Object.defineProperty(globalThis, "indexedDB", {
		value: new IDBFactory(),
		configurable: true,
	});
	t.after(() => {
		if (previous) Object.defineProperty(globalThis, "indexedDB", previous);
		else Reflect.deleteProperty(globalThis, "indexedDB");
	});
	const store = new DraftStore();
	const a = creation("A before rename"),
		b = creation(),
		c = creation(),
		d = creation();
	await store.writeCreation(own, a);
	await store.writeCreation(own, b);
	await store.writeCreation(own, c);
	await store.writeCreation(claimed, d);
	await store.writeCreation(foreign, a);
	await store.bindCreation(own, a, removed);
	await store.bindCreation(own, c, kept);
	await store.bindCreation(claimed, d, removed);
	await store.bindCreation(foreign, a, removed);
	await assert.rejects(
		store.bindCreation(own, c, removed),
		/creation_intent_conflict/,
	);
	await assert.rejects(
		store.bindCreation(own, a.replace("before", "after"), kept),
		/creation_intent_conflict/,
	);
	await assert.rejects(
		store.bindCreation(own, creation(), removed),
		/creation_intent_not_found/,
	);
	const reopened = new DraftStore();
	await clearCreationsForProject(
		reopened,
		[own, claimed],
		removed,
		() => false,
	);
	assert.equal((await reopened.readCreations(own)).length, 3);
	await clearCreationsForProject(reopened, [own, claimed], removed, () => true);
	const remain = await store.readCreations(own);
	assert.deepEqual(new Set(remain.map((r) => r.body)), new Set([b, c]));
	assert.equal(remain.find((r) => r.body === b)?.projectId, undefined);
	assert.equal(remain.find((r) => r.body === c)?.projectId, kept);
	assert.deepEqual(await store.readCreations(claimed), []);
	assert.equal((await store.readCreations(foreign))[0]?.body, a);
	const fresh = creation();
	await store.replaceCreation(own, c, fresh);
	assert.equal(
		(await store.readCreations(own)).find((r) => r.body === fresh)?.projectId,
		undefined,
	);
	await clearCreationsForProject(store, [own], kept, () => true);
	assert.equal((await store.readCreations(own)).length, 2);
});

test("same-title creations with one or several unsubmitted input sets remain recoverable", async () => {
	const scope = own;
	const records = [1, 2].map((size) => {
		const key = crypto.randomUUID();
		const title = "Westhalle";
		return {
			key,
			title,
			body: JSON.stringify({ schema_version: 1, key, title, inputs: { size } }),
			destination: null,
			createdAt: size,
		};
	});
	const store = {
		async readCreations() {
			return records;
		},
		async clearCreation() {
			assert.fail("no ID binding");
		},
	} as unknown as DraftStore;
	await clearCreationsForProject(store, [scope], removed, () => true);
	records.pop();
	await clearCreationsForProject(store, [scope], removed, () => true);
});
