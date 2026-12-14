import { ApiError, type Json } from "../data/protocol.ts";
import { readNestedObject, readObject } from "../data/readProtocol.ts";
import { quantizeMapPosition } from "./mapDrawingGeometry.ts";
import policy from "../contracts/geometry-policy.json" with { type: "json" };

type Ring = readonly [number, number][];
export interface SurveyPlane {
	readonly id: number;
	readonly polygon: Ring;
	readonly tilt_deg: number;
	readonly azimuth_deg: number;
	readonly area_m2: number;
}
export interface SiteOutline {
	readonly ring: Ring;
	readonly source: string;
	readonly licence: string;
	readonly reference: { readonly url: string; readonly sha256: string } | null;
	readonly planes: readonly SurveyPlane[];
	readonly preferredPlaneId: number | null;
}

function invalid(): never {
	throw new ApiError(502, "invalid_place_reply");
}

// Only link to the public terms used by the supported outline providers.
// Older answers without provenance can still be shown on the map.
const licenceLinks = new Set([
	"https://creativecommons.org/licenses/by/4.0/",
	"https://www.govdata.de/dl-de/by-2-0",
	"https://www.govdata.de/dl-de/zero-2-0",
	"https://docs.3dbag.nl/en/copyright/",
	"https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices",
	"https://github.com/microsoft/GlobalMLBuildingFootprints/blob/main/LICENSE",
	"https://www.openstreetmap.org/copyright",
]);

function readReference(
	url: unknown,
	sha256: unknown,
): SiteOutline["reference"] {
	if (url === undefined && sha256 === undefined) return null;
	if (
		typeof url !== "string" ||
		!licenceLinks.has(url) ||
		typeof sha256 !== "string" ||
		!/^[0-9a-f]{64}$/.test(sha256)
	)
		invalid();
	return { url, sha256 };
}

// Map handles must remain distinct. Only a repeated closing vertex may be removed.
function boundary(raw: unknown): Ring {
	if (
		!Array.isArray(raw) ||
		raw.length < 3 ||
		raw.length > policy.max_vertices + 1
	)
		invalid();
	const points = raw.map((point): [number, number] => [
		...quantizeMapPosition(point),
	]);
	const [x, y] = points[0]!;
	const last = points.at(-1)!;
	if (last[0] === x && last[1] === y) points.pop();
	if (
		points.length < 3 ||
		points.length > policy.max_vertices ||
		new Set(points.map(([u, v]) => u + "," + v)).size !== points.length
	)
		invalid();
	let area = 0;
	for (let i = 1; i + 1 < points.length; i++) {
		const [a, b] = points[i]!,
			[c, d] = points[i + 1]!;
		area += (a - x) * (d - y) - (b - y) * (c - x);
	}
	if (!area) invalid();
	return points;
}

function plane(value: Json): SurveyPlane {
	const { id, polygon, tilt_deg, azimuth_deg, area_m2 } =
		readNestedObject(value);
	if (
		typeof id !== "number" ||
		!Number.isSafeInteger(id) ||
		id < 1 ||
		typeof tilt_deg !== "number" ||
		tilt_deg < 0 ||
		tilt_deg >= 90 ||
		typeof azimuth_deg !== "number" ||
		azimuth_deg < 0 ||
		azimuth_deg > 360 ||
		typeof area_m2 !== "number" ||
		area_m2 < 1 ||
		area_m2 > 3000
	)
		invalid();
	return {
		id,
		polygon: boundary(polygon),
		tilt_deg,
		azimuth_deg: azimuth_deg === 360 ? 0 : azimuth_deg,
		area_m2,
	};
}

/** Survey and footprint responses share one contract. An invalid survey is never a 2D fallback. */
export function readSiteOutline(
	raw: unknown,
	country: string,
): SiteOutline | null {
	const data = readObject(raw);
	if (
		data.schema_version !== 1 ||
		typeof data.found !== "boolean" ||
		data.country_code !== country
	)
		invalid();
	if (!data.found) return null;
	const { source, licence, preferred_plane_id: preferred } = data;
	if (
		typeof source !== "string" ||
		!source.trim() ||
		source.length > 4096 ||
		typeof licence !== "string" ||
		!licence.trim() ||
		licence.length > 4096
	)
		invalid();
	const supplied = data.planes === undefined ? [] : data.planes;
	if (!Array.isArray(supplied)) invalid();
	const planes = supplied.map(plane);
	const ids = new Set(planes.map((face) => face.id));
	if (
		ids.size !== planes.length ||
		(preferred !== undefined &&
			(typeof preferred !== "number" || !ids.has(preferred)))
	)
		invalid();
	return {
		ring: boundary(data.outline),
		source,
		licence,
		reference: readReference(data.licence_url, data.reference_sha256),
		planes,
		preferredPlaneId: preferred ?? null,
	};
}
