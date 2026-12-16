import {
	useCallback,
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from "react";
import { isPreMutationInputRefusal } from "../data/inputRefusal.ts";
import type { PlannerClient } from "../data/PlannerClient.ts";
import type { DraftStore } from "../data/DraftStore.ts";
import { profileIntents, intentId } from "../data/recoveryIntents.ts";
import type { ScopedProfileImport } from "../data/recoveryIntents.ts";
import type { Session } from "../data/protocol.ts";
import { ApiError } from "../data/protocol.ts";
import { wire } from "../data/readProtocol.ts";
import {
	fileBase64,
	readAsset,
	readProfileImport,
	isStandardProfile,
	readInspection,
} from "../domain/profiles.ts";
import type {
	Measurement,
	ProfileAsset,
	ProfilePreview,
} from "../domain/profiles.ts";
import { __ } from "../i18n.ts";
import {
	CsvProfileForm,
	emptyCsvSource,
	recoveredCsvSource,
	type CsvInput,
} from "./CsvProfileForm.tsx";
import {
	TypicalProfileForm,
	type TypicalInput,
	type TypicalProfile,
} from "./TypicalProfileForm.tsx";
import { Notice } from "./Notice.tsx";
import { OwnedProfile } from "./OwnedProfile.tsx";
import { ProfileError } from "./ProfileError.tsx";
import { ProfileImportSettings } from "./ProfileImportSettings.tsx";
import { revealActionResult } from "./revealActionResult.ts";

export function ProfileIntake({
	projectId,
	session,
	client,
	store,
	locale,
	timezone,
	annualKwh = null,
	recheck,
	attach,
	registerGuard,
	confirmedAssetIds = [],
	currentAssetIds = [],
	recoveryScopes,
	recoveryChecking = false,
}: {
	projectId: string;
	session: Session;
	client: PlannerClient;
	store: DraftStore;
	locale: string;
	timezone: string | null;
	annualKwh?: number | null;
	recheck: () => void;
	attach: (assetId: string, role: Measurement) => Promise<boolean>;
	registerGuard: (guard: () => boolean) => void;
	confirmedAssetIds?: readonly string[];
	currentAssetIds: readonly string[];
	recoveryScopes?: readonly string[] | undefined;
	recoveryChecking?: boolean;
}) {
	const id = useId();
	const [standard, setStandard] = useState(false);
	const [typical, setTypical] = useState<TypicalProfile>(() => ({
		annual: annualKwh,
		year: new Date().getFullYear(),
		pattern: "H0",
		standardZone: timezone ?? "",
	}));
	const [csv, setCsv] = useState(() => emptyCsvSource(timezone));
	const [readingFile, setReadingFile] = useState(false);
	const [open, setOpen] = useState(false),
		[busy, setBusy] = useState(false),
		[checking, setChecking] = useState(true);
	const [error, setError] = useState<unknown>(null),
		[recoveryFailed, setRecoveryFailed] = useState(false),
		[closeBlocked, setCloseBlocked] = useState(false);
	const [requests, setRequests] = useState<readonly ScopedProfileImport[]>([]),
		[pending, setPending] = useState<string | null>(null);
	const [asset, setAsset] = useState<ProfileAsset | null>(null),
		[durable, setDurable] = useState(false);
	const pendingScope = useRef(session.query_scope);
	const command = useMemo(
		() => (pending ? readProfileImport(JSON.parse(pending)) : null),
		[pending],
	);
	const [selected, setSelected] = useState<string | null>(null);
	const importTrigger = useRef<HTMLButtonElement>(null);
	const selectionNotice = useRef<HTMLDivElement>(null);
	const feedback = useRef<"selection" | "cancel" | null>(null);
	const selectedInDraft =
		selected !== null && currentAssetIds.includes(selected);
	const canReveal = useCallback(
		() => client.isCurrentScope(session.query_scope),
		[client, session.query_scope],
	);
	const admitted = canReveal();
	const openWork = useRef(false);
	openWork.current = Boolean(
		pending || csv.content || readingFile || (open && standard),
	);
	const lifetime = useRef(0),
		flight = useRef(false),
		form = useRef<HTMLDivElement>(null);
	const current = (instance: number) =>
		instance === lifetime.current && client.isCurrentScope(session.query_scope);
	useEffect(() => {
		if (
			open ||
			!feedback.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		const target =
			feedback.current === "selection" && selectedInDraft
				? selectionNotice.current
				: importTrigger.current;
		if (revealActionResult(target, canReveal)) feedback.current = null;
	}, [
		open,
		selected,
		selectedInDraft,
		client,
		session.query_scope,
		canReveal,
		admitted,
	]);
	function restore(body: string, scope: string) {
		const saved = readProfileImport(JSON.parse(body));
		if (saved.project_id !== projectId)
			throw new Error("wrong_profile_project");
		pendingScope.current = scope;
		if (isStandardProfile(saved)) {
			setStandard(true);
			setTypical({
				annual: saved.annual_kwh,
				year: saved.year,
				pattern: saved.profile,
				standardZone: saved.timezone,
			});
			setCsv(emptyCsvSource(timezone));
		} else {
			setStandard(false);
			setCsv(recoveredCsvSource(saved));
		}
		setPending(body);
		setAsset(null);
		setDurable(true);
		setOpen(true);
	}
	useEffect(() => {
		lifetime.current++;
		return () => {
			lifetime.current++;
		};
	}, [projectId, session.query_scope]);
	useEffect(() => {
		if (recoveryChecking || !admitted) return;
		const instance = lifetime.current;
		let active = true;
		setChecking(true);
		void profileIntents(
			store,
			recoveryScopes ?? [session.query_scope],
			projectId,
		)
			.then((records) => {
				if (
					!active ||
					instance !== lifetime.current ||
					!client.isCurrentScope(session.query_scope)
				)
					return;
				setRequests(records);
				if (!openWork.current && records[0])
					restore(records[0].body, records[0].scope);
			})
			.catch(() => {
				if (active && instance === lifetime.current) setRecoveryFailed(true);
			})
			.finally(() => {
				if (active && instance === lifetime.current) setChecking(false);
			});
		return () => {
			active = false;
		};
	}, [
		admitted,
		client,
		projectId,
		session.query_scope,
		store,
		recoveryScopes,
		recoveryChecking,
	]);
	const serverRecorded = asset !== null && confirmedAssetIds.includes(asset.id);
	const unprotected =
		(Boolean(csv.content) || readingFile || (open && standard)) &&
		!durable &&
		!serverRecorded;
	useEffect(() => {
		if (
			!serverRecorded ||
			!asset ||
			!pending ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		// The owned import receipt and the server-confirmed project baseline
		// now protect this selection independently of browser recovery storage.
		const body = pending,
			originScope = pendingScope.current,
			instance = lifetime.current;
		setSelected(asset.id);
		setRequests((previous) =>
			previous.filter(
				(request) => request.body !== body || request.scope !== originScope,
			),
		);
		setPending(null);
		setCsv(emptyCsvSource(timezone));
		setAsset(null);
		setDurable(false);
		feedback.current = "selection";
		setOpen(false);
		void store.clearProfileImport(originScope, body).catch(() => {
			if (
				instance === lifetime.current &&
				client.isCurrentScope(session.query_scope)
			)
				setRecoveryFailed(true);
		});
	}, [serverRecorded, asset, pending, client, session.query_scope, store]);
	useEffect(() => {
		registerGuard(() => {
			if (!unprotected) return true;
			setCloseBlocked(true);
			form.current
				?.querySelector<HTMLElement>(
					"button:not(:disabled),input:not(:disabled)",
				)
				?.focus();
			return false;
		});
		return () => registerGuard(() => true);
	}, [registerGuard, unprotected]);
	useEffect(() => {
		if (!unprotected) return;
		const guard = (event: BeforeUnloadEvent) => {
			event.preventDefault();
			event.returnValue = "";
		};
		window.addEventListener("beforeunload", guard);
		return () => window.removeEventListener("beforeunload", guard);
	}, [unprotected]);
	function failure(cause: unknown, instance: number) {
		if (instance !== lifetime.current) return;
		if (
			cause instanceof ApiError &&
			([401, 403].includes(cause.status) || cause.code === "session_changed")
		) {
			recheck();
			return;
		}
		if (current(instance)) setError(cause);
	}
	async function chooseFile(file: File) {
		if (flight.current) return;
		const instance = lifetime.current;
		flight.current = true;
		setBusy(true);
		setReadingFile(true);
		setError(null);
		const source = emptyCsvSource(timezone, csv.delimiter);
		setCsv(source);
		setDurable(false);
		setAsset(null);
		try {
			const encoded = await fileBase64(
				file,
				session.runtime.limits.max_csv_bytes,
			);
			if (instance !== lifetime.current) return;
			setCsv({ ...source, content: encoded, fileName: file.name });
		} catch (cause) {
			failure(cause, instance);
		} finally {
			if (instance === lifetime.current) {
				flight.current = false;
				setReadingFile(false);
				setBusy(false);
			}
		}
	}
	async function inspect() {
		const { content, delimiter } = csv;
		if (!content || !delimiter || flight.current) return;
		const instance = lifetime.current;
		flight.current = true;
		setBusy(true);
		setError(null);
		try {
			const result = readInspection(
				await client.query(
					"profiles/inspect",
					{
						schema_version: 1,
						project_id: projectId,
						content_base64: content,
						delimiter,
						page_size: Math.min(10, session.runtime.limits.max_page_size),
					},
					session.query_scope,
				),
				delimiter,
			);
			if (current(instance)) setCsv({ ...csv, inspection: result });
		} catch (cause) {
			failure(cause, instance);
		} finally {
			if (instance === lifetime.current) {
				flight.current = false;
				setBusy(false);
			}
		}
	}
	async function importSource(input?: CsvInput | TypicalInput) {
		if (flight.current || (!pending && !input)) return;
		const instance = lifetime.current;
		flight.current = true;
		setBusy(true);
		setError(null);
		let body = pending;
		if (!body) pendingScope.current = session.query_scope;
		const originScope = pendingScope.current;
		try {
			const request =
				command ??
				readProfileImport({
					schema_version: 1,
					project_id: projectId,
					...input,
					key: crypto.randomUUID(),
				});
			body ??= wire(
				request,
				session.runtime.limits.max_json_depth,
				session.runtime.limits.max_body_bytes,
			);
			setPending(body);
			try {
				await store.writeProfileImport(originScope, body);
				if (instance === lifetime.current) setDurable(true);
			} catch {
				if (instance === lifetime.current) setRecoveryFailed(true);
			}
			if (!current(instance)) return;
			const confirmed = readAsset(
				await client.send(
					isStandardProfile(request) ? "profiles/standard" : "profiles/csv",
					body,
					session.query_scope,
				),
				projectId,
			);
			if (current(instance)) setAsset(confirmed);
		} catch (cause) {
			failure(cause, instance);
			// A typed input refusal guarantees no asset publication. An unknown
			// acknowledgement or transient failure retains the exact wire/key.
			if (body && current(instance) && isPreMutationInputRefusal(cause)) {
				// A definitive pre-publication refusal makes this editable input,
				// even if the browser cannot clean up its older recovery record.
				// Revoke the durable admission before awaiting that cleanup.
				setPending(null);
				setDurable(false);
				const refusedBody = body;
				setRequests((previous) =>
					previous.filter(
						(request) =>
							request.body !== refusedBody || request.scope !== originScope,
					),
				);
				try {
					await store.clearProfileImport(originScope, body);
				} catch {
					if (current(instance)) setRecoveryFailed(true);
				}
			}
		} finally {
			if (instance === lifetime.current) {
				flight.current = false;
				setBusy(false);
			}
		}
	}
	async function select(confirmed: ProfileAsset, preview: ProfilePreview) {
		if (flight.current || !pending) return;
		const instance = lifetime.current;
		flight.current = true;
		setBusy(true);
		try {
			if (
				!current(instance) ||
				!(await attach(confirmed.id, preview.measurement)) ||
				!current(instance)
			)
				return;
			setSelected(confirmed.id);
			await store.clearProfileImport(pendingScope.current, pending);
			if (!current(instance)) return;
			const remaining = await profileIntents(
				store,
				recoveryScopes ?? [session.query_scope],
				projectId,
			);
			// Only finish this component's already-persisted local operation.
			// Native verification may hide it between the final read and this
			// continuation. No server mutation/navigation/cache write occurs here;
			// feedback still waits for live admission, and another scope unmounts
			// this editor. Refusing local completion would strand the user until
			// another click after a same-scope verification.
			if (instance !== lifetime.current) return;
			setRequests(remaining);
			setPending(null);
			setCsv(emptyCsvSource(timezone));
			setAsset(null);
			setDurable(false);
			feedback.current = "selection";
			setOpen(false);
		} catch (cause) {
			failure(cause, instance);
			if (current(instance)) setRecoveryFailed(true);
		} finally {
			if (instance === lifetime.current) {
				flight.current = false;
				setBusy(false);
			}
		}
	}
	function cancel() {
		feedback.current = "cancel";
		setCsv(emptyCsvSource(timezone));
		setOpen(false);
		setStandard(false);
		setError(null);
		setCloseBlocked(false);
	}
	const selectedRequest = requests.find(
		(request) =>
			request.body === pending && request.scope === pendingScope.current,
	);
	if (!open)
		return (
			<>
				{selected && selectedInDraft && (
					<div ref={selectionNotice} tabIndex={-1} className="sc-focus-target">
						<Notice>
							{confirmedAssetIds.includes(selected)
								? __(
										"This profile selection is saved with the project.",
										"linker-tools",
									)
								: __(
										"The profile is selected in the open draft. Save the project to record this selection.",
										"linker-tools",
									)}
						</Notice>
					</div>
				)}
				<button
					ref={importTrigger}
					className="sc-button sc-focus-target"
					type="button"
					disabled={checking || recoveryChecking}
					onClick={() => {
						setStandard(false);
						setOpen(true);
					}}
				>
					{__("Import interval data", "linker-tools")}
				</button>
				<button
					className="sc-button"
					type="button"
					disabled={checking || recoveryChecking}
					onClick={() => {
						setTypical({
							...typical,
							annual: annualKwh,
							standardZone: timezone ?? "",
						});
						setStandard(true);
						setOpen(true);
					}}
				>
					{__("Use a typical load profile", "linker-tools")}
				</button>
			</>
		);
	return (
		<div className="sc-profile-intake" ref={form}>
			{requests.length > 0 && (
				<label className="sc-field">
					<span id={id + "-requests"}>
						{__("Imports to review", "linker-tools")}
					</span>
					<select
						aria-labelledby={id + "-requests"}
						disabled={busy || unprotected}
						value={selectedRequest ? intentId(selectedRequest) : ""}
						onChange={(event) => {
							const request = requests.find(
								(item) => intentId(item) === event.currentTarget.value,
							);
							if (request) restore(request.body, request.scope);
						}}
					>
						<option value="" disabled>
							{__("Select…", "linker-tools")}
						</option>
						{requests.map((request) => (
							<option key={intentId(request)} value={intentId(request)}>
								{request.label}
							</option>
						))}
					</select>
				</label>
			)}
			{closeBlocked && unprotected && (
				<Notice error>
					{__(
						"Finish importing or cancel the open file before leaving this project.",
						"linker-tools",
					)}
				</Notice>
			)}
			{recoveryFailed && (
				<Notice error>
					{__(
						"Browser recovery could not be stored or read. The open import may be lost if this page closes. After selecting the profile, the project still needs to be saved.",
						"linker-tools",
					)}
				</Notice>
			)}
			<ProfileError error={error} focus={admitted} canReveal={canReveal} />
			{command ? (
				<>
					<p>
						{asset
							? __(
									"The source is stored. Review its interpretation before selecting it in the open draft.",
									"linker-tools",
								)
							: __(
									"The import result is not confirmed. Retrying uses the original file, mapping and request key.",
									"linker-tools",
								)}
					</p>
					<details className="sc-disclosure">
						<summary>{__("Original import settings", "linker-tools")}</summary>
						{isStandardProfile(command) ? (
							<p>
								{__("BDEW/VDEW template · German calendar", "linker-tools")}{" "}
								{`BDEW ${command.edition} · ${command.profile} · ${command.year} · ${new Intl.NumberFormat(locale).format(command.annual_kwh)} kWh · ${command.timezone}`}
							</p>
						) : (
							<ProfileImportSettings command={command} locale={locale} />
						)}
					</details>
					{!asset && (
						<button
							className="sc-button sc-primary"
							type="button"
							disabled={busy}
							onClick={() => {
								void importSource();
							}}
						>
							{__("Check or retry this import", "linker-tools")}
						</button>
					)}
				</>
			) : standard ? (
				<TypicalProfileForm
					source={typical}
					locale={locale}
					busy={busy}
					onChange={setTypical}
					onImport={importSource}
					onCancel={cancel}
				/>
			) : (
				<CsvProfileForm
					source={csv}
					locale={locale}
					busy={busy}
					onChange={setCsv}
					onFile={chooseFile}
					onInspect={inspect}
					onImport={importSource}
					onCancel={cancel}
				/>
			)}
			{busy && (
				<p role="status">{__("Processing interval data…", "linker-tools")}</p>
			)}
			{asset && (
				<OwnedProfile
					key={asset.id}
					projectId={projectId}
					assetId={asset.id}
					session={session}
					client={client}
					locale={locale}
					recheck={recheck}
					onSelect={(confirmed, preview) => {
						void select(confirmed, preview);
					}}
				/>
			)}
		</div>
	);
}
