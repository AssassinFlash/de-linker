import type { PlannerClient } from "./PlannerClient.ts";
import { ApiError } from "./protocol.ts";

export interface BuyerOutcome {
	readonly trace: string;
	readonly stage:
		"candidate" | "products" | "inputs" | "selection" | "revision" | "run";
	readonly outcome: "failed" | "retry" | "recovered" | "ok";
	readonly reason:
		| "timeout"
		| "network"
		| "gateway"
		| "changed"
		| "unknown"
		| "invalid"
		| "unavailable"
		| "ok";
}

export function cancelled(error: unknown) {
	return (
		error instanceof Error &&
		(error.name === "AbortError" ||
			error.name === "CancelledError" ||
			(error instanceof ApiError &&
				(error.code === "session_changed" ||
					error.status === 401 ||
					error.status === 403)))
	);
}

function reason(error: unknown): BuyerOutcome["reason"] {
	if (error instanceof TypeError) return "network";
	if (!(error instanceof ApiError)) return "unknown";
	if (error.code === "network_error") return "network";
	if (
		error.code === "read_timeout" ||
		error.status === 408 ||
		error.status === 504
	)
		return "timeout";
	if (error.status === 409) return "changed";
	if (
		error.code.startsWith("invalid_") ||
		[400, 413, 422].includes(error.status)
	)
		return "invalid";
	if (
		error.code === "linker_planner_configuration" ||
		[404, 429].includes(error.status)
	)
		return "unavailable";
	if (error.status >= 500) return "gateway";
	return "unknown";
}

/** Ephemeral attempt identity. Never reuse a session, run or mutation key. */
export class BuyerTrace {
	private readonly id = globalThis.crypto?.randomUUID?.().replaceAll("-", "");
	private previous: BuyerOutcome["reason"] = "unknown";
	private readonly client: PlannerClient;
	private readonly scope: string;
	constructor(client: PlannerClient, scope: string) {
		this.client = client;
		this.scope = scope;
	}
	record(
		stage: BuyerOutcome["stage"],
		outcome: BuyerOutcome["outcome"],
		error?: unknown,
	) {
		if (!this.id || !this.client.isCurrentScope(this.scope) || cancelled(error))
			return;
		if (outcome === "failed") this.previous = reason(error);
		const detail: BuyerOutcome = Object.freeze({
			trace: this.id,
			stage,
			outcome,
			reason:
				outcome === "ok" || outcome === "recovered" ? "ok" : this.previous,
		});
		this.client.recordOutcome?.(detail);
		if (typeof window !== "undefined")
			window.dispatchEvent(
				new window.CustomEvent("linker:buyer-outcome", { detail }),
			);
	}
	async check<T>(
		stage: BuyerOutcome["stage"],
		work: () => Promise<T>,
	): Promise<T> {
		try {
			return await work();
		} catch (error) {
			this.record(stage, "failed", error);
			throw error;
		}
	}
}
