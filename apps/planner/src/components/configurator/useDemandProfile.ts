import { attachGrossLoad } from "../../domain/grossLoad.ts";
import { useEffect, useRef, useState } from "react";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import { ApiError } from "../../data/protocol.ts";
import { isPreMutationInputRefusal } from "../../data/inputRefusal.ts";
import type { JsonObject, JsonRpcPath, Session } from "../../data/protocol.ts";
import {
	readAsset,
	readPreview,
	readSelections,
} from "../../domain/profiles.ts";
import type { CsvInspection, ProfilePreview } from "../../domain/profiles.ts";
import { issueLabel } from "../ProfileLabels.ts";
import { revealActionResult } from "../revealActionResult.ts";
import { __ } from "../../i18n.ts";

/** Import and preview are one operation. Only the server-selected asset is attached to the draft. */
export function useDemandProfile({
	active,
	projectId,
	inputs,
	disabled,
	modelsUnavailable,
	edit,
	client,
	session,
	recheck,
}: {
	active: boolean;
	projectId: string;
	inputs: JsonObject;
	disabled: boolean;
	modelsUnavailable: boolean;
	edit: (operation: (inputs: JsonObject) => JsonObject) => boolean;
	client: PlannerClient;
	session: Session;
	recheck: () => void;
}) {
	const [pattern, setPattern] = useState("");
	const [profileMethod, setProfileMethod] = useState<"typical" | "csv" | null>(
		null,
	);
	const csv = profileMethod === "csv";
	const [content, setContent] = useState("");
	const [inspection, setInspection] = useState<CsvInspection | null>(null);
	const [busy, setBusy] = useState(false);
	const [error, setError] = useState("");

	const [loaded, setLoaded] = useState<{
		scope: string;
		value: ProfilePreview;
	} | null>(null);
	const profilePreview =
		loaded?.scope === session.query_scope ? loaded.value : null;
	const setPreview = (value: ProfilePreview | null) =>
		setLoaded(value ? { scope: session.query_scope, value } : null);
	const profileHeading = useRef<HTMLHeadingElement>(null);
	const importedAsset = useRef<string | null>(null);
	const pending = useRef<{ path: JsonRpcPath; body: JsonObject } | null>(null);
	const flight = useRef(false);
	const generation = useRef(0);
	const selected = readSelections(inputs.profile_selections).selected
		.gross_load;
	const preview =
		profilePreview?.asset_id === selected &&
		profilePreview?.project_id === projectId &&
		profilePreview.measurement === "gross_load" &&
		client.isCurrentScope(session.query_scope)
			? profilePreview
			: null;
	const blocked = disabled || busy;
	const demandBlocked = blocked || modelsUnavailable;
	useEffect(() => {
		generation.current++;
		setPreview(null);
		importedAsset.current = null;
		setError("");
		pending.current = null;
		flight.current = false;
		setBusy(false);
		return () => {
			generation.current++;
		};
	}, [projectId, session.query_scope]);
	useEffect(() => {
		if (
			active &&
			preview &&
			importedAsset.current === preview.asset_id &&
			revealActionResult(profileHeading.current, () =>
				client.isCurrentScope(session.query_scope),
			)
		)
			importedAsset.current = null;
	}, [active, preview, client, session.query_scope]);
	function failure(cause: unknown) {
		if (
			cause instanceof ApiError &&
			([401, 403].includes(cause.status) || cause.code === "session_changed")
		) {
			recheck();
			return;
		}
		setError(
			cause instanceof ApiError && cause.profileIssue
				? issueLabel(cause.profileIssue.issue)
				: cause instanceof ApiError && cause.status === 422
					? __(
							"Check the profile columns, units and time interval, then try again.",
							"linker-tools",
						)
					: __("The profile request failed. Please try again.", "linker-tools"),
		);
	}
	async function previewAsset(
		asset: ReturnType<typeof readAsset>,
		signal?: AbortSignal,
	) {
		return readPreview(
			await client.query(
				"profiles/preview",
				{
					schema_version: 1,
					project_id: projectId,
					asset_id: asset.id,
					offset: 0,
					page_size: Math.min(20, session.runtime.limits.max_page_size),
				},
				session.query_scope,
				signal,
			),
			asset,
		);
	}
	useEffect(() => {
		// Import already supplied a verified preview for this exact owned asset.
		// Reopen, scope changes and a different selection still require a fresh read.
		if (!active || !selected || preview) return;
		const request = new AbortController();
		const instance = generation.current;

		void (async () => {
			try {
				const asset = readAsset(
					await client.query(
						"assets/read",
						{ schema_version: 1, project_id: projectId, asset_id: selected },
						session.query_scope,
						request.signal,
					),
					projectId,
				);
				if (
					request.signal.aborted ||
					!client.isCurrentScope(session.query_scope)
				)
					return;
				if (asset.id !== selected)
					throw new ApiError(502, "run_source_mismatch");
				const result = await previewAsset(asset, request.signal);
				if (
					!request.signal.aborted &&
					instance === generation.current &&
					client.isCurrentScope(session.query_scope)
				)
					setPreview(result);
			} catch (cause) {
				if (!request.signal.aborted && instance === generation.current)
					failure(cause);
			}
		})();
		return () => {
			request.abort();
		};
	}, [active, selected, preview, projectId, session.query_scope, client]);
	async function run(action: () => Promise<void>) {
		if (flight.current || disabled || modelsUnavailable) return;
		flight.current = true;
		setBusy(true);
		setError("");
		const instance = generation.current;
		try {
			await action();
		} catch (cause) {
			if (
				instance === generation.current &&
				client.isCurrentScope(session.query_scope)
			) {
				if (isPreMutationInputRefusal(cause)) pending.current = null;
				failure(cause);
			} else if (cause instanceof ApiError && cause.code === "session_changed")
				recheck();
		} finally {
			if (instance === generation.current) {
				flight.current = false;
				setBusy(false);
			}
		}
	}
	async function importProfile(command?: {
		path: JsonRpcPath;
		body: JsonObject;
	}) {
		if (command) pending.current = command;
		const request = pending.current;
		if (!request) return;
		const instance = generation.current;
		const asset = readAsset(
			await client.query(request.path, request.body, session.query_scope),
			projectId,
		);
		if (
			instance !== generation.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		const result = await previewAsset(asset);
		if (
			instance !== generation.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		if (result.measurement !== "gross_load")
			throw new ApiError(422, "gross_load_profile_required");
		if (edit((current) => attachGrossLoad(current, result))) {
			importedAsset.current = asset.id;
			setPreview(result);
			pending.current = null;
			setProfileMethod(null);
			setContent("");
			setInspection(null);
		}
	}

	return {
		pattern,
		setPattern,
		profileMethod,
		setProfileMethod,
		content,
		setContent,
		csv,
		inspection,
		setInspection,
		busy,
		error,
		profileHeading,
		pending,
		selected,
		preview,
		blocked,
		demandBlocked,
		run,
		importProfile,
	};
}
export type DemandProfile = ReturnType<typeof useDemandProfile>;
