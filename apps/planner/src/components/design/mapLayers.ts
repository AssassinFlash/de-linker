import type { SiteOutline, SurveyPlane } from "../../domain/siteOutline.ts";
import type {
	Map as MapLibreMap,
	FilterSpecification,
	GeoJSONSource,
} from "maplibre-gl";
import type { PlaceImagery } from "../../domain/place.ts";
export const SOURCE = "linker-project-geometry";
export const SELECTED = "linker-map-selected";
export const KINDS = ["roof", "keepout", "obstacle", "module"] as const;
export const LAYERS = KINDS.map((kind) => `linker-map-${kind}`);
// Official public style, checked in the Apify provider dossier. It is never
// requested until the visitor explicitly asks to load this external service.
export const STREET_STYLE = "https://tiles.openfreemap.org/styles/liberty";
// The selected aerial mosaic has a separate grant from the street style.
export const IMAGERY_SOURCE = "linker-site-imagery";
export const IMAGERY_LAYER = "linker-site-imagery";
// The mapped building at the site, drawn dashed until the visitor adopts it.
export const SITE_OUTLINE_SOURCE = "linker-site-outline";
export const SITE_OUTLINE_LAYER = "linker-site-outline";

export function selectedFilter(selected: string | null): FilterSpecification {
	return [
		"any",
		["==", ["get", "object_id"], selected ?? ""],
		["==", ["get", "array_id"], selected ?? ""],
	];
}

export function aerialOriginsOf(mosaic: PlaceImagery | null): string[] {
	const tile = mosaic?.tiles[0];
	if (!tile) return [];
	try {
		return [new URL(tile).origin];
	} catch {
		return [];
	}
}

export function imageryBeforeLayer(map: MapLibreMap): string | undefined {
	if (map.getLayer(SITE_OUTLINE_LAYER)) return SITE_OUTLINE_LAYER;
	return map.getLayer(`linker-map-${KINDS[0]}`)
		? `linker-map-${KINDS[0]}`
		: undefined;
}

function siteOutlineBeforeLayer(map: MapLibreMap): string | undefined {
	return map.getLayer(`linker-map-${KINDS[0]}`)
		? `linker-map-${KINDS[0]}`
		: undefined;
}

/** Both the initial map and later choices draw the boundary that can be adopted. */
export function syncSiteOutline(
	map: MapLibreMap,
	outline: SiteOutline | null,
	plane: SurveyPlane | null,
	colour: string,
) {
	const points = plane?.polygon ?? outline?.ring;
	if (!points || points.length < 3) {
		if (map.getLayer(SITE_OUTLINE_LAYER)) map.removeLayer(SITE_OUTLINE_LAYER);
		if (map.getSource(SITE_OUTLINE_SOURCE))
			map.removeSource(SITE_OUTLINE_SOURCE);
		return;
	}
	const ring = [...points];
	const first = ring[0]!,
		last = ring.at(-1)!;
	if (first[0] !== last[0] || first[1] !== last[1]) ring.push(first);
	const data = {
		type: "FeatureCollection" as const,
		features: [
			{
				type: "Feature" as const,
				properties: {},
				geometry: { type: "Polygon" as const, coordinates: [ring] },
			},
		],
	};
	const existing = map.getSource(SITE_OUTLINE_SOURCE) as
		GeoJSONSource | undefined;
	if (existing) {
		existing.setData(data);
		return;
	}
	map.addSource(SITE_OUTLINE_SOURCE, { type: "geojson", data });
	map.addLayer(
		{
			id: SITE_OUTLINE_LAYER,
			type: "line",
			source: SITE_OUTLINE_SOURCE,
			paint: {
				"line-color": colour,
				"line-width": 2.5,
				"line-dasharray": [2, 1.5],
			},
		},
		siteOutlineBeforeLayer(map),
	);
}

/** Bounded renderer diagnostics exclude message bodies, URL paths/queries,
 * project data and source contents. They identify a failed runtime boundary. */
export function failureDiagnostic(stage: string, cause: unknown): string {
	const error = cause instanceof Error ? cause : null;
	const extra = cause as { status?: unknown; url?: unknown } | null;
	let origin: string | null = null;
	try {
		if (typeof extra?.url === "string") origin = new URL(extra.url).origin;
	} catch {
		/* Not a URL. */
	}
	return JSON.stringify({
		stage,
		name: error?.name ?? "unknown",
		http_status: typeof extra?.status === "number" ? extra.status : null,
		origin,
		frames:
			error?.stack
				?.split("\n")
				.filter((line) => /^\s+at /.test(line))
				.slice(0, 5)
				.map((line) => line.replace(/[?#][^:)\s]*/g, "")) ?? [],
	});
}
