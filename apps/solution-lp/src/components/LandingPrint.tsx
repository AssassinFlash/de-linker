import type { SiteCopy } from "../data/copy";

import type {
	ArchitectInputs,
	ArchitectResult,
	MatchedOption,
} from "../data/rlmEngine";
export function LandingPrint({
	t,
	archInputs,
	archResult,
	chosenMatch,
}: {
	t: SiteCopy;
	archInputs: ArchitectInputs;
	archResult: ArchitectResult;
	chosenMatch: MatchedOption | null;
}) {
	const lang = t.langCode;
	return (
		<section className="print-spec-sheet" aria-hidden="true">
			<div
				style={{
					borderBottom: "2px solid #0b1913",
					paddingBottom: 12,
					marginBottom: 16,
				}}
			>
				<strong style={{ fontSize: 18, display: "block" }}>
					Linker Technology GmbH — C&amp;I BESS System &amp; Grid-Code Summary
				</strong>
				<span style={{ fontSize: 12, color: "#444" }}>
					Steinfeldstraße 3, 39179 Barleben, Germany | +49 174 4276991 |
					sales@de-linker.com | chester@de-linker.com
				</span>
			</div>
			<div
				style={{
					display: "grid",
					gridTemplateColumns: "1fr 1fr",
					gap: 16,
					fontSize: 12.5,
				}}
			>
				<div style={{ border: "1px solid #ccc", borderRadius: 8, padding: 12 }}>
					<strong>
						{lang === "de" ? "Standortparameter" : "Site Constraints"}
					</strong>
					<div>Country: {archInputs.country}</div>
					<div>
						Transformer: {archInputs.trafoKva} kVA (Limit {archResult.limitKw}{" "}
						kW)
					</div>
					{archInputs.csvStatus ? (
						<div>
							{lang === "de"
								? "Kein gültiger Lastgang"
								: "No valid load profile"}
						</div>
					) : (
						<div>Peak Load: {archInputs.peakKw} kW</div>
					)}
					<div>Existing PV: {archInputs.existingPvKwp} kWp</div>
					{archResult.profileSummary && <div>{archResult.profileSummary}</div>}
				</div>
				<div style={{ border: "1px solid #ccc", borderRadius: 8, padding: 12 }}>
					<strong>
						{lang === "de" ? "Systemorientierung" : "Preliminary System Match"}
					</strong>
					{chosenMatch ? (
						<>
							<div>
								{chosenMatch.units}&times; {chosenMatch.system.brand}{" "}
								{chosenMatch.system.model}
							</div>
							<div>
								Net Output: {chosenMatch.totalKw} kW / {chosenMatch.totalNetKwh}{" "}
								kWh Net AC
							</div>
							<div>
								Pad &amp; Mass: {chosenMatch.totalAreaM2} m&sup2; /{" "}
								{chosenMatch.totalWeightTons} t
							</div>
							<div>Grid Rule: {archResult.verdict.codeBadge}</div>
						</>
					) : (
						<p>
							{lang === "de"
								? "Keine Geräteauswahl. Bitte lassen Sie die Anforderungen überprüfen."
								: "No equipment selected. Please request an engineering review."}
						</p>
					)}
				</div>
			</div>
		</section>
	);
}
