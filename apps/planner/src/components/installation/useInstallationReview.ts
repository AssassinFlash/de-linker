import { useEffect, useRef, useState } from "react";
import type { GeometryDocument } from "../../domain/geometry.ts";
import type {
	InstallationInputs,
	InstallationReview,
} from "../../domain/installation.ts";
import {
	readInstallation,
	readInstallationReview,
	mountingBasisIsCurrent,
} from "../../domain/installation.ts";
import { sameJson } from "../../domain/draft.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import { ApiError } from "../../data/protocol.ts";
import { readObject } from "../../data/readProtocol.ts";
import { readPvStringPlan } from "../../domain/pvStrings.ts";
import { readPvPlantStringPlan } from "../../domain/pvPlantStrings.ts";
import type { PvPlantStringPlan } from "../../domain/pvPlantStrings.ts";
import { readEquipmentPlant } from "../../domain/equipmentPlant.ts";
import type { PvStringPlan } from "../../domain/pvStrings.ts";

export function useInstallationReview({
	inputs,
	savedInputs,
	savedRevision,
	geometry,
	client,
	session,
	projectId,
	change,
}: {
	inputs: JsonObject;
	savedInputs: JsonObject;
	savedRevision: number;
	geometry: GeometryDocument;
	client: PlannerClient;
	session: Session;
	projectId: string;
	change: (value: InstallationInputs) => boolean;
}) {
	const plan = readInstallation(inputs.installation);
	const savedInstallation = readInstallation(savedInputs.installation);
	const savedStringInput =
		savedInputs.pv_plant_string_plan === undefined
			? savedInputs.pv_string_plan
			: {
					plan: savedInputs.pv_plant_string_plan,
					plant: savedInputs.equipment_plant,
				};
	const currentStringInput =
		inputs.pv_plant_string_plan === undefined
			? inputs.pv_string_plan
			: { plan: inputs.pv_plant_string_plan, plant: inputs.equipment_plant };
	let savedStrings: PvStringPlan | PvPlantStringPlan | null = null;
	try {
		if (savedInputs.pv_plant_string_plan !== undefined)
			savedStrings = readPvPlantStringPlan(savedInputs.pv_plant_string_plan);
		else if (savedInputs.pv_string_plan !== undefined)
			savedStrings = readPvStringPlan(savedInputs.pv_string_plan);
	} catch {
		// Preserve the declaration; it must be corrected in the string editor.
	}
	const stringPlanChanged = !sameJson(currentStringInput, savedStringInput);
	const [review, setReview] = useState<InstallationReview | null>(null),
		[reviewGeometry, setReviewGeometry] = useState<GeometryDocument | null>(
			null,
		),
		[busy, setBusy] = useState(false),
		[failed, setFailed] = useState(false),
		[conflicted, setConflicted] = useState(false),
		[reviewStrings, setReviewStrings] = useState<unknown>(null),
		[reviewContext, setReviewContext] = useState<{
			projectId: string;
			queryScope: string;
			revision: number;
		} | null>(null);
	const latest = useRef({
		projectId,
		queryScope: session.query_scope,
		savedRevision,
		plan,
		geometry,
		strings: savedStringInput,
		draftStrings: currentStringInput,
	});
	latest.current = {
		projectId,
		queryScope: session.query_scope,
		savedRevision,
		plan,
		geometry,
		strings: savedStringInput,
		draftStrings: currentStringInput,
	};
	const active = useRef(true);
	useEffect(() => {
		active.current = true;
		return () => {
			active.current = false;
		};
	}, []);
	// Saving the prepared inputs advances the revision without changing the
	// accepted review basis. Pending replies still require the exact revision.
	const shown =
		review &&
		reviewContext &&
		reviewContext.projectId === projectId &&
		reviewContext.queryScope === session.query_scope &&
		client.isCurrentScope(reviewContext.queryScope) &&
		reviewContext.revision <= savedRevision &&
		sameJson(plan, review.prepared_inputs) &&
		sameJson(geometry, reviewGeometry) &&
		((plan.pv_string_links === undefined &&
			savedInputs.pv_plant_string_plan === undefined) ||
			(!stringPlanChanged && sameJson(reviewStrings, savedStringInput)))
			? review
			: null;
	const mountingRows =
		!shown &&
		review &&
		reviewContext &&
		reviewContext.projectId === projectId &&
		reviewContext.queryScope === session.query_scope &&
		client.isCurrentScope(reviewContext.queryScope) &&
		reviewContext.revision <= savedRevision
			? review.material_review?.rows.filter((row) => {
					const saved = row.mounting_quantity_basis;
					const current = plan.materials?.find(
						(item) => item.id === row.id,
					)?.mounting_quantity_basis;
					return (
						saved &&
						current &&
						mountingBasisIsCurrent(saved, geometry) &&
						mountingBasisIsCurrent(current, geometry) &&
						saved.per_module === current.per_module &&
						saved.per_segment === current.per_segment &&
						saved.per_adjacency === current.per_adjacency
					);
				})
			: undefined;
	async function check() {
		if (busy) return;
		const before = {
			projectId,
			queryScope: session.query_scope,
			savedRevision,
			plan,
			geometry,
			strings: savedStringInput,
			draftStrings: currentStringInput,
		};
		setBusy(true);
		setFailed(false);
		setConflicted(false);
		try {
			const raw = await client.query(
				"installation/review",
				{
					schema_version: 1,
					project_id: projectId,
					expected_revision: savedRevision,
					geometry: readObject(geometry),
					installation: readObject(plan),
					bind_geometry: true,
				},
				session.query_scope,
			);
			if (
				!active.current ||
				!client.isCurrentScope(session.query_scope) ||
				!sameJson(before, latest.current)
			)
				return;
			const result = readInstallationReview(
				raw,
				plan,
				projectId,
				savedStrings,
				savedRevision,
				savedInputs.equipment_plant === undefined
					? null
					: readEquipmentPlant(savedInputs.equipment_plant),
			);
			if (!change(result.prepared_inputs)) throw new Error("not_applied");
			setReview(result);
			setReviewGeometry(geometry);
			setReviewStrings(savedStringInput);
			setReviewContext({
				projectId,
				queryScope: session.query_scope,
				revision: savedRevision,
			});
		} catch (error) {
			if (
				active.current &&
				client.isCurrentScope(session.query_scope) &&
				sameJson(before, latest.current)
			) {
				if (
					error instanceof ApiError &&
					error.status === 409 &&
					error.code === "conflict"
				) {
					// The server has invalidated this revision. Preserve the user's
					// route declarations, but retire their superseded calculations.
					setReview(null);
					setConflicted(true);
				} else setFailed(true);
			}
		} finally {
			if (active.current) setBusy(false);
		}
	}
	return {
		plan,
		savedInstallation,
		savedStrings,
		stringPlanChanged,
		shown,
		mountingRows,
		failed,
		setFailed,
		busy,
		conflicted,
		check,
	};
}
