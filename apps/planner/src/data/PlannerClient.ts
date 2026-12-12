import { BuyerTrace, type BuyerOutcome } from "./buyerOutcome.ts";
import { boundedBody } from "./boundedBody.ts";
import {
	ApiError,
	RPC_PATHS,
	readEvidenceIssue,
	readInputFields,
} from "./protocol.ts";
import type { JsonObject, JsonRpcPath, Session } from "./protocol.ts";
import { readObject, readSession, wire } from "./readProtocol.ts";
import { readProfileIssue } from "./profileIssue.ts";

// Matches the reviewed native gateway. These are transport resource policy,
// never a physical limit or a statement of production capacity.
const MAX_REPLY_BYTES = 32 * 1024 * 1024;
// Separate bounded policy for the verified PV interval attachment only.
const MAX_SERIES_BYTES = 128 * 1024 * 1024;
const INITIAL_BODY_BYTES = 16 * 1024 * 1024;
const INITIAL_DEPTH = 32;

// These reads precede choosing a system. Never repeat a creation or a revision.
const RETRYABLE_READS = new Set<JsonRpcPath>([
	"projects/list",
	"projects/read",
	"projects/runs",
	"products/current",
	"equipment/candidates/read",
	"runs/inputs",
	"runs/read",
]);
const READ_DEADLINE_MS = 18000;

export interface ClientOptions {
	baseUrl: string;
	nonceUrl: string;
	origin: string;
	fetch?: typeof fetch;
}

/** Cookie credentials and native nonces only; identity headers are not an API. */
export class PlannerClient {
	get origin(): string {
		return this.base.origin;
	}
	private readonly base: URL;
	private readonly nonceUrl: URL | null;
	private readonly fetcher: typeof fetch;
	private restNonce = "";
	private session: Session | null = null;
	private generation = 0;
	private readonly outcomes: BuyerOutcome[] = [];
	private outcomeTimer: ReturnType<typeof setTimeout> | undefined;

	recordOutcome(detail: BuyerOutcome) {
		if (!this.session) return;
		this.outcomes.push(detail);
		if (this.outcomes.length >= 12) this.flushOutcomes();
		else if (!this.outcomeTimer)
			this.outcomeTimer = setTimeout(() => this.flushOutcomes(), 1000);
	}

	private clearOutcomes() {
		clearTimeout(this.outcomeTimer);
		this.outcomeTimer = undefined;
		this.outcomes.length = 0;
	}

	private flushOutcomes() {
		const events = this.outcomes.slice();
		this.clearOutcomes();
		if (!events.length || !this.session) return;
		void this.post(
			new URL("outcome", this.base),
			JSON.stringify({ events }),
		).catch(() => undefined);
	}

	constructor(options: ClientOptions) {
		this.base = new URL(options.baseUrl);
		this.nonceUrl = options.nonceUrl === "" ? null : new URL(options.nonceUrl);
		for (const url of [this.base, this.nonceUrl]) {
			if (url === null) continue;
			if (
				url.origin !== options.origin ||
				url.username ||
				url.password ||
				url.hash
			)
				throw new Error("cross_origin_planner_configuration");
		}
		if (this.base.search) throw new Error("invalid_planner_base");
		this.base.pathname = this.base.pathname.replace(/\/$/, "") + "/";
		this.fetcher = options.fetch ?? globalThis.fetch.bind(globalThis);
	}

	/** Rechecks native identity without resubmitting any saved or pending mutation. */
	async bootstrap(signal?: AbortSignal): Promise<Session> {
		this.clearOutcomes();
		const generation = ++this.generation;
		this.session = null;
		this.restNonce = "";
		await this.refreshNonce(generation, signal);
		for (let attempt = 0; attempt < 2; attempt++) {
			const value = await this.post(
				new URL("bootstrap", this.base),
				'{"schema_version":1}',
				signal,
			);
			this.checkGeneration(generation);
			const response = readObject(value);
			if (response.schema_version === 1 && response.cookie_confirmed === false)
				continue;
			const session = readSession(response);
			if (session.cookie_confirmed) {
				this.session = session;
				return session;
			}
		}
		throw new ApiError(401, "cookie_confirmation_required");
	}

	/** Lightest identity probe: only the query_scope a revalidation compares. */
	async probeScope(signal?: AbortSignal): Promise<string> {
		const value = await this.post(
			new URL("scope", this.base),
			'{"schema_version":1}',
			signal,
		);
		const scope = readObject(value).query_scope;
		if (typeof scope !== "string" || !/^[a-f0-9]{64}$/.test(scope))
			throw new ApiError(502, "invalid_reply");
		return scope;
	}

	async query(
		path: JsonRpcPath,
		command: JsonObject,
		expectedScope: string,
		signal?: AbortSignal,
		selection?: BuyerTrace,
	): Promise<unknown> {
		const session = this.requireSession();
		const body = wire(
			command,
			session.runtime.limits.max_json_depth,
			session.runtime.limits.max_body_bytes,
		);
		if (!RETRYABLE_READS.has(path))
			return this.send(path, body, expectedScope, signal);
		const generation = this.generation;
		const stage =
			path === "products/current"
				? "products"
				: path === "runs/inputs"
					? "inputs"
					: path === "equipment/candidates/read"
						? "candidate"
						: "run";
		let trace = selection;
		for (let attempt = 0; ; attempt++) {
			this.checkGeneration(generation);
			if (signal?.aborted) throw new DOMException("aborted", "AbortError");
			const controller = new AbortController();
			const cancel = () => controller.abort();
			signal?.addEventListener("abort", cancel, { once: true });
			const timer = setTimeout(cancel, READ_DEADLINE_MS);
			try {
				const response = await this.send(
					path,
					body,
					expectedScope,
					controller.signal,
				);
				if (controller.signal.aborted)
					throw new DOMException("aborted", "AbortError");
				if (attempt > 0) trace?.record(stage, "recovered");
				return response;
			} catch (error) {
				if (
					signal?.aborted ||
					generation !== this.generation ||
					!this.isCurrentScope(expectedScope)
				)
					throw error;
				const failure = controller.signal.aborted
					? new ApiError(504, "read_timeout")
					: error;
				const transient =
					failure instanceof TypeError ||
					(failure instanceof ApiError &&
						[502, 503, 504].includes(failure.status) &&
						![
							"linker_planner_configuration",
							"reply_too_large",
							"invalid_reply_encoding",
						].includes(failure.code));
				if (attempt !== 0 || !transient) {
					if (
						!selection &&
						(attempt > 0 || stage !== "run" || path === "runs/read")
					)
						(trace ?? new BuyerTrace(this, expectedScope)).record(
							stage,
							"failed",
							failure,
						);
					throw failure;
				}
				trace ??= new BuyerTrace(this, expectedScope);
				trace.record(stage, "failed", failure);
				trace.record(stage, "retry", failure);
			} finally {
				clearTimeout(timer);
				signal?.removeEventListener("abort", cancel);
			}
		}
	}

	/** Retries must pass the exact captured body and key, not regenerate either. */
	async send(
		path: JsonRpcPath,
		serializedBody: string,
		expectedScope: string,
		signal?: AbortSignal,
	): Promise<unknown> {
		const session = this.requireSession();
		if (session.query_scope !== expectedScope)
			throw new ApiError(401, "session_changed");
		if (
			!(RPC_PATHS as readonly string[]).includes(path) ||
			path === ("assets/content" as string)
		)
			throw new ApiError(400, "invalid_rpc_path");
		if (
			new TextEncoder().encode(serializedBody).length >
			session.runtime.limits.max_body_bytes
		)
			throw new ApiError(413, "body_too_large");
		let value: unknown;
		try {
			value = JSON.parse(serializedBody);
		} catch {
			throw new ApiError(422, "invalid_json_object");
		}
		wire(
			readObject(value),
			session.runtime.limits.max_json_depth,
			session.runtime.limits.max_body_bytes,
		);
		return this.post(new URL("rpc/" + path, this.base), serializedBody, signal);
	}

	/** Owned immutable PDF bytes; this path never requests a new calculation. */
	async reportPdf(
		projectId: string,
		assetId: string,
		expectedScope: string,
		signal?: AbortSignal,
		expectedSha256?: string,
	): Promise<Blob> {
		return this.reportFile(
			projectId,
			assetId,
			expectedScope,
			"pdf",
			signal,
			expectedSha256,
		);
	}

	async reportCsv(
		projectId: string,
		assetId: string,
		expectedScope: string,
		expectedSha256: string,
		signal?: AbortSignal,
		series = false,
	): Promise<Blob> {
		return this.reportFile(
			projectId,
			assetId,
			expectedScope,
			"csv",
			signal,
			expectedSha256,
			series,
		);
	}

	private async reportFile(
		projectId: string,
		assetId: string,
		expectedScope: string,
		format: "pdf" | "csv",
		signal?: AbortSignal,
		expectedSha256?: string,
		series = false,
	): Promise<Blob> {
		const session = this.requireSession(),
			generation = this.generation;
		if (session.query_scope !== expectedScope)
			throw new ApiError(401, "session_changed");
		const headers: Record<string, string> = {
			"Content-Type": "application/json; charset=utf-8",
		};
		if (this.restNonce) headers["X-WP-Nonce"] = this.restNonce;
		if (session.kind === "guest")
			headers["X-Linker-Planner-Nonce"] = session.nonce;
		const response = await this.fetcher(
			new URL("rpc/assets/content", this.base),
			{
				method: "POST",
				headers,
				body: wire(
					{
						schema_version: 1,
						project_id: projectId,
						asset_id: assetId,
						...(series ? { series_csv: true } : {}),
					},
					session.runtime.limits.max_json_depth,
					session.runtime.limits.max_body_bytes,
				),
				credentials: "same-origin",
				cache: "no-store",
				redirect: "error",
				...(signal ? { signal } : {}),
			},
		);
		this.checkGeneration(generation);
		if (response.status === 401 || response.status === 403) {
			this.invalidate();
			throw new ApiError(response.status, "session_changed");
		}
		if (!response.ok || !response.body)
			throw new ApiError(response.status, "report_download_failed");
		const reader = response.body.getReader(),
			parts: Uint8Array[] = [];
		let size = 0;
		try {
			while (true) {
				const chunk = await reader.read();
				if (chunk.done) break;
				size += chunk.value.byteLength;
				if (size > (series ? MAX_SERIES_BYTES : MAX_REPLY_BYTES)) {
					await reader.cancel();
					throw new ApiError(502, "reply_too_large");
				}
				parts.push(chunk.value);
			}
		} finally {
			reader.releaseLock();
		}
		this.checkGeneration(generation);
		const bytes = new Uint8Array(size);
		let offset = 0;
		for (const part of parts) {
			bytes.set(part, offset);
			offset += part.byteLength;
		}
		if (
			format === "pdf" &&
			new TextDecoder().decode(bytes.subarray(0, 5)) !== "%PDF-"
		)
			throw new ApiError(502, "invalid_report_pdf");
		if (expectedSha256 !== undefined) {
			const digest = new Uint8Array(
				await crypto.subtle.digest("SHA-256", bytes.buffer),
			);
			const actual = Array.from(digest, (byte) =>
				byte.toString(16).padStart(2, "0"),
			).join("");
			this.checkGeneration(generation);
			if (actual !== expectedSha256)
				throw new ApiError(502, "report_download_failed");
		}
		return new Blob([bytes.buffer], {
			type: format === "pdf" ? "application/pdf" : "text/csv;charset=utf-8",
		});
	}

	invalidate(): void {
		this.clearOutcomes();
		this.generation++;
		this.session = null;
		this.restNonce = "";
	}

	/** Synchronous admission fence for callbacks that outlive an awaited local
	 * operation. React cleanup may occur after a different native scope is
	 * confirmed; an old component's props or lifetime are not current admission.
	 * The server still checks ownership on every request.
	 */
	isCurrentScope(scope: string): boolean {
		return Boolean(
			this.session?.cookie_confirmed && this.session.query_scope === scope,
		);
	}

	private requireSession(): Session {
		if (!this.session?.cookie_confirmed)
			throw new ApiError(401, "session_confirmation_required");
		return this.session;
	}

	/** Core wp_ajax_rest_nonce, inspected in the installed WordPress 7.1.3. */
	private async refreshNonce(
		generation: number,
		signal?: AbortSignal,
	): Promise<void> {
		// A guest is never offered the endpoint: it answers only a signed-in
		// cookie, so the request could not do anything but return the `400`/`0`
		// the branch below already handles. Measured 2026-11-15 on production:
		// that round trip cost 700ms of the workspace's first paint.
		if (this.nonceUrl === null) {
			this.restNonce = "";
			return;
		}
		const response = await this.fetcher(this.nonceUrl, {
			credentials: "same-origin",
			cache: "no-store",
			redirect: "error",
			...(signal ? { signal } : {}),
		});
		const text = (await boundedBody(response, 1024)).trim();
		this.checkGeneration(generation);
		if (response.status === 400 && text === "0") {
			this.restNonce = "";
			return;
		}
		if (!response.ok || !/^[a-zA-Z0-9]{10}$/.test(text))
			throw new ApiError(503, "session_unavailable");
		this.restNonce = text;
	}

	private async post(
		url: URL,
		body: string,
		signal?: AbortSignal,
	): Promise<unknown> {
		const generation = this.generation;
		if (
			new TextEncoder().encode(body).length >
			(this.session?.runtime.limits.max_body_bytes ?? INITIAL_BODY_BYTES)
		)
			throw new ApiError(413, "body_too_large");
		const headers: Record<string, string> = {
			"Content-Type": "application/json; charset=utf-8",
		};
		if (this.restNonce) headers["X-WP-Nonce"] = this.restNonce;
		if (this.session?.kind === "guest")
			headers["X-Linker-Planner-Nonce"] = this.session.nonce;
		const response = await this.fetcher(url, {
			method: "POST",
			body,
			headers,
			credentials: "same-origin",
			cache: "no-store",
			redirect: "error",
			...(signal ? { signal } : {}),
		});
		this.checkGeneration(generation);
		// A rejected monitoring batch cannot change the active buyer session.
		if (
			(response.status === 401 || response.status === 403) &&
			url.pathname !== this.base.pathname + "outcome"
		)
			this.invalidate();
		const text = await boundedBody(response, MAX_REPLY_BYTES);
		if (response.status !== 401 && response.status !== 403)
			this.checkGeneration(generation);
		let value: unknown;
		try {
			value = JSON.parse(text);
		} catch {
			throw new ApiError(502, "invalid_reply");
		}
		if (!response.ok) {
			const data = readObject(value);
			const nested =
				data.error !== null &&
				typeof data.error === "object" &&
				!Array.isArray(data.error)
					? (data.error as JsonObject)
					: null;
			const code = nested?.code ?? data.code;
			throw new ApiError(
				response.status,
				typeof code === "string" && /^[a-zA-Z0-9_]{1,128}$/.test(code)
					? code
					: "request_failed",
				readProfileIssue(nested?.profile_issue),
				readEvidenceIssue(nested?.details),
				readInputFields(nested?.fields),
			);
		}
		if (
			!response.headers
				.get("content-type")
				?.toLowerCase()
				.startsWith("application/json")
		)
			throw new ApiError(502, "invalid_reply");
		return value;
	}

	private checkGeneration(generation: number): void {
		if (generation !== this.generation)
			throw new ApiError(409, "session_changed");
	}
}

export const initialWirePolicy = {
	maxBytes: INITIAL_BODY_BYTES,
	maxDepth: INITIAL_DEPTH,
} as const;
