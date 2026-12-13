import { useState } from "react";
import type { Json, JsonObject } from "../../data/protocol.ts";
import { sameJson } from "../../domain/draft.ts";
import type { GeometryDocument } from "../../domain/geometry.ts";
import {
	applyGeometryCommand,
	emptyGeometry,
} from "../../domain/geometryCommands.ts";
import type { GeometryCommand } from "../../domain/geometryCommands.ts";
import { readGeometry } from "../../domain/validateGeometry.ts";
import { type CalibrationCommand } from "../design/calibratedRoof.ts";
import policy from "../../contracts/geometry-policy.json" with { type: "json" };
import { readObject } from "../../data/readProtocol.ts";
import {
	referenceDraft,
	referenceInputs,
	KNOWN_PV_MODEL,
	knownReferenceArrays,
	knownArrayCapacity,
	type PvgisReferenceDraft,
} from "../../domain/pvgisReference.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import {
	changeSiteArrayPower,
	demandEquipment,
	usesSiteArrayForEquipment,
} from "../../domain/equipmentPlant.ts";
import { readBrief } from "../../domain/brief.ts";
import { __ } from "../../i18n.ts";

import { solarId as id, type SolarInstallationProps } from "./solarSetup.ts";
interface ReferenceChange {
	before: JsonObject;
	after: PvgisReferenceDraft;
}
type SolarUndo =
	| { geometry: GeometryDocument | null; reference: ReferenceChange | null }
	| {
			calibration: CalibrationCommand;
			hadGeometry: boolean;
			reference: ReferenceChange | null;
	  };
const referenceKeys = [
	"pvgis_reference_setup",
	"pvgis_reference",
	"inactive_known_pv_arrays",
] as const;

function restoreKnownReference(
	current: JsonObject,
	{ before, after }: ReferenceChange,
): JsonObject {
	const active = referenceDraft(current);
	if (active.model !== after.model) throw new Error("solar_reference_changed");
	if (!sameJson(active, after)) {
		// Keep shared settings edited after tracing, and recompile for the known arrays.
		const known = referenceDraft(before);
		return referenceInputs(current, {
			...active,
			model: KNOWN_PV_MODEL,
			...(known.arrays === undefined ? {} : { arrays: known.arrays }),
		});
	}
	const restored: Record<string, Json> = { ...current };
	for (const key of referenceKeys) {
		const value = before[key];
		if (value === undefined) delete restored[key];
		else restored[key] = value;
	}
	return restored;
}

export function useSolarProject(
	{ inputs, edit, onLayoutChange }: SolarInstallationProps,
	{
		geometry,
		reference,
		mode,
		setMode,
		setLayoutOpen,
		setError,
		blocked,
	}: {
		geometry: GeometryDocument;
		reference: PvgisReferenceDraft;
		mode: "roof" | "known";
		setMode: (mode: "known" | "roof") => void;
		setLayoutOpen: (open: boolean) => void;
		setError: (error: string) => void;
		blocked: boolean;
	},
) {
	const knownArrays = knownReferenceArrays(inputs);
	const known = knownArrays?.[0];
	const knownPanels = inputs.known_panel_details as
		| {
				count: number | null;
				power_w: number | null;
				system_kwp: number | null;
		  }
		| undefined;
	const declaredPower = usesSiteArrayForEquipment(inputs)
		? demandEquipment(inputs).pv_dc_kw
		: null;
	const sitePower = typeof declaredPower === "number" ? declaredPower : null;
	const knownPower =
		known?.peak_power_kwp ??
		(knownArrays && knownArrays.length > 1 ? null : sitePower);
	const knownTotal = knownArrayCapacity(knownArrays) ?? sitePower;
	const typedPower =
		knownPanels?.system_kwp ??
		(knownPanels?.count && knownPanels.power_w ? null : knownPower);
	const [undo, setUndo] = useState<readonly SolarUndo[]>([]);
	function commit(
		editCommand: GeometryCommand | { calibration: CalibrationCommand },
	) {
		if (blocked) return false;
		const calibration =
			"calibration" in editCommand ? editCommand.calibration : null;
		const command =
			"calibration" in editCommand ? editCommand.calibration : editCommand;
		let entry: SolarUndo | undefined;
		try {
			const ok = edit((current) => {
				const before =
					current.geometry === undefined
						? emptyGeometry()
						: readGeometry(current.geometry, policy);
				const after = applyGeometryCommand(before, command);
				const updated = {
					...invalidateEnergyReplay(current),
					geometry: readObject(after),
				};
				const switchesReference =
					referenceDraft(current).model === KNOWN_PV_MODEL &&
					(calibration !== null ||
						(mode === "roof" &&
							before.roofs.length === 0 &&
							after.roofs.length > 0));
				const nextInputs = switchesReference
					? roofReferenceInputs(updated)
					: updated;
				const reference = switchesReference
					? { before: current, after: referenceDraft(nextInputs) }
					: null;
				entry = calibration
					? {
							calibration,
							hadGeometry: current.geometry !== undefined,
							reference,
						}
					: {
							geometry: current.geometry === undefined ? null : before,
							reference,
						};
				return nextInputs;
			});
			if (ok && entry) {
				if (mode === "roof") onLayoutChange?.();
				const applied = entry;
				setUndo((previous) => [...previous, applied]);
				setError("");
			}
			return ok;
		} catch {
			setError(
				__(
					"This edit could not be applied. Check the selected roof and dimensions.",
					"linker-tools",
				),
			);
			return false;
		}
	}
	function undoRoofEdit() {
		const previous = undo.at(-1);
		if (blocked || !previous) return;
		let restoredMode: "known" | null = null;
		try {
			const ok = edit((current) => {
				const next = { ...invalidateEnergyReplay(current) };
				if ("geometry" in previous) {
					if (previous.geometry === null) delete next.geometry;
					else next.geometry = readObject(previous.geometry);
				} else {
					const [source, roof] = previous.calibration.edits;
					const currentGeometry = readGeometry(current.geometry, policy);
					if (
						!sameJson(
							currentGeometry.sources.find(
								(item) => item.id === source.value.id,
							),
							source.value,
						) ||
						!sameJson(
							currentGeometry.roofs.find((item) => item.id === roof.value.id),
							roof.value,
						)
					)
						throw new Error("geometry_object_changed");
					const restored = applyGeometryCommand(currentGeometry, {
						type: "group",
						edits: [
							roof.before
								? { type: "put_roof", before: roof.value, value: roof.before }
								: {
										type: "delete_roof",
										id: roof.value.id,
										expected_dependents: [],
									},
							{ type: "delete_object", id: source.value.id },
						],
					});
					if (!previous.hadGeometry && sameJson(restored, emptyGeometry()))
						delete next.geometry;
					else next.geometry = readObject(restored);
				}
				if (!previous.reference) return next;
				const restoredInputs = restoreKnownReference(next, previous.reference);
				if (referenceDraft(restoredInputs).model === KNOWN_PV_MODEL)
					restoredMode = "known";
				return restoredInputs;
			});
			if (!ok) return;
			onLayoutChange?.();
			setUndo(undo.slice(0, -1));
			setError("");
			if (restoredMode) {
				setMode(restoredMode);
				setLayoutOpen(false);
			}
		} catch {
			setError(
				__(
					"This edit could not be applied. Some values or references may be invalid or may have changed. The current design is unchanged.",
					"linker-tools",
				),
			);
		}
	}
	function knownChange(patch: JsonObject, panels?: JsonObject) {
		if (blocked) return;
		edit((current) => {
			const draft = referenceDraft(current);
			const existing = knownReferenceArrays(current) ?? [];
			const first = existing[0] ?? {
				id: id(),
				peak_power_kwp: knownPower,
				tilt_deg: null,
				azimuth_north_clockwise_deg: null,
				source_note: "",
			};
			const arrays = [{ ...first, ...patch }, ...existing.slice(1)];
			const next = referenceInputs(current, {
				...draft,
				model: KNOWN_PV_MODEL,
				arrays,
			});
			if (panels === undefined) return next;
			const power = knownArrayCapacity(arrays);
			const updateDemand =
				usesSiteArrayForEquipment(current) &&
				(power !== null || arrays.length === 1) &&
				power !== demandEquipment(current).pv_dc_kw;
			return {
				...(updateDemand ? changeSiteArrayPower(next, power) : next),
				known_panel_details: panels,
			};
		});
	}
	function panelPowerChange(
		field: "count" | "power_w" | "system_kwp",
		value: number | null,
	) {
		const details = {
			count: knownPanels?.count ?? null,
			power_w: knownPanels?.power_w ?? null,
			system_kwp: typedPower,
			[field]: value,
		};
		const computed =
			details.count && details.power_w
				? (details.count * details.power_w) / 1000
				: null;
		knownChange({ peak_power_kwp: details.system_kwp ?? computed }, details);
	}
	function roofReferenceInputs(
		current: JsonObject,
		patch: Partial<PvgisReferenceDraft> = {},
	) {
		const { arrays: _known, ...settings } = referenceDraft(current);
		return referenceInputs(current, {
			...settings,
			...patch,
			model: "pvgis_5_3_roof_ac_reference_v1",
		});
	}
	function referenceChange(
		patch: Partial<PvgisReferenceDraft>,
		method = mode === "roof" &&
		!geometry.roofs.length &&
		reference.model === KNOWN_PV_MODEL
			? "known"
			: mode,
	) {
		if (blocked) return;
		edit((current) => {
			if (method === "roof") return roofReferenceInputs(current, patch);
			const { arrays: _active, ...settings } = referenceDraft(current);
			const arrays = knownReferenceArrays(current);
			return referenceInputs(current, {
				...settings,
				...patch,
				model: KNOWN_PV_MODEL,
				arrays: arrays?.length
					? arrays
					: [
							{
								id: id(),
								peak_power_kwp: knownPower,
								tilt_deg: null,
								azimuth_north_clockwise_deg: null,
								source_note: "",
							},
						],
			});
		});
	}
	function coordinateChange(
		key: "latitude" | "longitude",
		value: number | null,
	) {
		if (blocked) return;
		edit((current) => {
			const brief = readBrief(current.brief);
			const site = { ...brief.site, [key]: value };
			return {
				...invalidateEnergyReplay(current),
				brief: {
					...brief,
					site: {
						...site,
						coordinate_basis:
							site.latitude === null || site.longitude === null
								? "not_provided"
								: "user_entered",
					},
				},
			};
		});
	}
	return {
		known,
		knownPanels,
		knownTotal,
		typedPower,
		undo,
		commit,
		undoRoofEdit,
		knownChange,
		panelPowerChange,
		roofReferenceInputs,
		referenceChange,
		coordinateChange,
	};
}
