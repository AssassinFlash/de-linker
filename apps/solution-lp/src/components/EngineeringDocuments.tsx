import type { Lang } from "../data/systems";

const documents = {
	de: [
		[
			"Gewerbespeicher 100–261 kWh",
			"linker-eu-gewerbespeicher-100-261-kwh-2026-de.pdf",
		],
		[
			"ZEREZ-ID und NELEV § 4",
			"linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf",
		],
		[
			"EnWG § 14a und Solarspitzengesetz",
			"linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf",
		],
		[
			"Projekterfassungsbogen",
			"linker-projekterfassungsbogen-gewerbespeicher-de.pdf",
		],
	],
	en: [
		[
			"Commercial battery cabinets 100–261 kWh",
			"linker-eu-ci-battery-cabinets-100-261-kwh-2026-en.pdf",
		],
		[
			"ZEREZ ID and NELEV § 4",
			"linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf",
		],
		[
			"EnWG § 14a and the Solar Peak Act",
			"linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf",
		],
		["Project intake sheet", "linker-ci-storage-project-intake-sheet-en.pdf"],
	],
};

export function EngineeringDocuments({
	lang,
	dossierOnly = false,
}: {
	lang: Lang;
	dossierOnly?: boolean;
}) {
	const entries = dossierOnly ? [documents[lang][1]] : documents[lang];
	return (
		<div
			className={
				dossierOnly
					? "mt-2 text-xs"
					: "mt-4 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4"
			}
		>
			{entries.map(([label, file]) => (
				<a
					key={file}
					href={"/downloads/engineering-toolkit/" + file}
					target="_blank"
					rel="noopener noreferrer"
					data-doc-kind="engineering_toolkit"
					data-doc-brand="linker"
					className="font-semibold underline decoration-current/40 underline-offset-4 hover:decoration-current"
				>
					{label} (PDF)
				</a>
			))}
		</div>
	);
}
