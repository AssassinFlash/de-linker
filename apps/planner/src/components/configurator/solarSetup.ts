import { parseDecimal } from "../../domain/decimal.ts";
import type { ReactNode } from "react";
import type { PlaceImagery } from "../../domain/place.ts";
import type { JsonObject, Session } from "../../data/protocol.ts";
import type { Configuration } from "../../data/config.ts";
import type { PlannerClient } from "../../data/PlannerClient.ts";

export interface SolarInstallationProps {
	inputs: JsonObject;
	config: Configuration;
	client: PlannerClient;
	session: Session;
	disabled: boolean;
	edit: (op: (inputs: JsonObject) => JsonObject) => boolean;
	next: () => void;
	wiring?: ReactNode;
	initialMap?: boolean;
	initialPlan?: boolean;
	annualGenerationKwh?: number | null;
	takeImageryConsent?: (source: PlaceImagery) => boolean;
	onEditing?: (editing: boolean) => void;
	onLayoutChange?: () => void;
	onCoordinateValidity?: (valid: boolean) => void;
	active?: boolean;
	geometryImport?: {
		projectId: string;
		recheck: () => void;
		confirmedInputs: JsonObject;
		onActivity: (open: boolean) => void;
		recoveryScopes?: readonly string[] | undefined;
		recoveryChecking?: boolean | undefined;
	};
}
export const solarId = () => "solar_" + crypto.randomUUID();
export function measurement(raw: string, locale: string): number {
	try {
		return parseDecimal(raw, locale, "point-or-comma") ?? NaN;
	} catch {
		return NaN;
	}
}
