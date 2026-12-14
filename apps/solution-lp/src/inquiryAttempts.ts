import type { SourceSlot } from "./landing.ts";

type Credentials = {
	request_id: string;
	receipt_token: string;
	source_slot: SourceSlot;
};
type Pending = { fields: Credentials; expiresAt: number };
const storageKey = "linker-lp-pending-v1";
const lifetime = 30 * 60 * 1000;
const pending = new Map<string, Pending>();
// Keep this non-identifying salt in memory while other digests may be in flight.
// Its stored copy is removed as soon as the final receipt is confirmed.
let salt: string | undefined;
let expiry: number | undefined;

function hex(bytes: Uint8Array) {
	return Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
}

function randomId() {
	return hex(crypto.getRandomValues(new Uint8Array(16)));
}

async function digest(bytes: ArrayBuffer) {
	return hex(new Uint8Array(await crypto.subtle.digest("SHA-256", bytes)));
}

// Store only short-lived retry credentials and salted fingerprints in this tab.
// No raw form, file, campaign, verification or analytics data survives a reload.
function syncPending() {
	const now = Date.now();
	for (const [key, entry] of pending) {
		if (entry.expiresAt <= now) pending.delete(key);
	}
	if (expiry !== undefined) window.clearTimeout(expiry);
	if (pending.size) {
		const next = Math.min(...Array.from(pending.values(), (v) => v.expiresAt));
		expiry = window.setTimeout?.(syncPending, next - now);
	}
	try {
		if (pending.size) {
			window.sessionStorage.setItem(
				storageKey,
				JSON.stringify({ salt, entries: [...pending] }),
			);
		} else window.sessionStorage.removeItem(storageKey);
	} catch {
		// Private browsing or a full quota still allows retries on this page.
	}
}

function restore() {
	try {
		const raw = window.sessionStorage?.getItem(storageKey);
		if (!raw) return;
		const saved = JSON.parse(raw);
		const validId = (value: unknown) =>
			typeof value === "string" && /^[a-f0-9]{32}$/.test(value);
		if (validId(saved.salt) && Array.isArray(saved.entries)) {
			salt = saved.salt;
			for (const [key, { fields, expiresAt }] of saved.entries) {
				const { request_id, receipt_token, source_slot } = fields;
				if (
					typeof key === "string" &&
					/^[a-f0-9]{64}$/.test(key) &&
					validId(request_id) &&
					validId(receipt_token) &&
					[
						"desk_form",
						"drawer_form",
						"side_card",
						"exit_modal",
						"concierge_popover",
					].includes(source_slot) &&
					Number.isSafeInteger(expiresAt) &&
					expiresAt <= Date.now() + lifetime
				)
					pending.set(key, {
						fields: { request_id, receipt_token, source_slot },
						expiresAt,
					});
			}
		}
	} catch {
		// Ignore malformed or inaccessible tab data.
	}
	syncPending();
}
restore();

// The drawer and desktop share a form. Preserve its original source on a retry.
export async function inquiryAttempt(
	{
		source_slot,
		...values
	}: Record<string, string> & { source_slot: SourceSlot },
	file?: File,
	signal?: AbortSignal,
) {
	const credentials = () => ({
		request_id: randomId(),
		receipt_token: randomId(),
		source_slot,
	});
	if (values.gdpr !== "1" || values.website)
		return { fields: credentials(), confirm: () => false };
	const attachment = file && [
		file.name,
		await digest(await file.arrayBuffer()),
	];
	salt ??= randomId();
	const key = await digest(
		new TextEncoder().encode(
			JSON.stringify([salt, Object.entries(values).sort(), attachment]),
		).buffer,
	);
	signal?.throwIfAborted();
	let entry = pending.get(key);
	if (!entry || entry.expiresAt <= Date.now()) {
		entry = { fields: credentials(), expiresAt: Date.now() + lifetime };
		pending.set(key, entry);
		syncPending();
	}
	return {
		fields: entry.fields,
		confirm: () => {
			if (pending.get(key) !== entry) return false;
			pending.delete(key);
			syncPending();
			return true;
		},
	};
}
