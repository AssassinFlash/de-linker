import { readSiteOutline } from "../../domain/siteOutline.ts";
import { locateProjectSite } from "../../data/googleMaps.ts";
import { onMapConsentChange } from "../../data/roofImageryConsent.ts";
import { useQuery } from "@tanstack/react-query";
import { imagerySourceKey, readPlaceImagery } from "../../domain/place.ts";
import { useCallback, useEffect, useRef, useState } from "react";
import type { PlaceImagery } from "../../domain/place.ts";
import { sameJson } from "../../domain/draft.ts";
import { readObject } from "../../data/readProtocol.ts";
import { invalidateEnergyReplay } from "../../domain/energyScenario.ts";
import { readBrief } from "../../domain/brief.ts";

import { type SolarInstallationProps } from "./solarSetup.ts";

import type { Brief } from "../../domain/brief.ts";
export function useSolarLocation(
	{
		config,
		client,
		session,
		edit,
		active = true,
		takeImageryConsent,
		geometryImport,
	}: SolarInstallationProps,
	{
		site,
		recordedCentre,
		mapReferenced,
		view,
		editingLayout,
		map,
		blocked,
	}: {
		site: Brief["site"];
		recordedCentre: readonly [number, number] | null;
		mapReferenced: boolean;
		view: "map" | "plan" | "scene";
		editingLayout: boolean;
		map: boolean;
		blocked: boolean;
	},
) {
	const placeQuery = site.postal_code || site.location_label;
	const imagery = useQuery({
		queryKey: [
			session.query_scope,
			"sc-solar-imagery",
			geometryImport?.projectId,
			site.country_code,
			site.postal_code,
			site.location_label,
		],
		enabled: editingLayout && !blocked && Boolean(placeQuery.trim()),
		retry: false,
		queryFn: async ({ signal }) => {
			const reply = readObject(
				await client.query(
					"places/lookup",
					{
						schema_version: 1,
						query: placeQuery,
						...(site.country_code ? { country: site.country_code } : {}),
					},
					session.query_scope,
					signal,
				),
			);
			return {
				imagery: readPlaceImagery(reply.imagery),
				viewingImagery: readPlaceImagery(reply.viewing_imagery),
				latitude: reply.latitude,
				longitude: reply.longitude,
				country: reply.country_code,
			};
		},
		refetchOnReconnect: false,
		refetchOnWindowFocus: false,
	});
	const viewingImagery = imagery.data?.viewingImagery ?? null;
	const planImagery = imagery.data?.imagery ?? viewingImagery;
	const requestedImagery = useRef<string | null>(null);
	useEffect(() => {
		const clear = () => {
			requestedImagery.current = null;
		};
		const stop = onMapConsentChange(clear);
		window.addEventListener("pagehide", clear);
		return () => {
			stop();
			window.removeEventListener("pagehide", clear);
		};
	}, []);
	const takeMapConsent = useCallback(
		(source: PlaceImagery) => {
			const matches = requestedImagery.current === imagerySourceKey(source);
			requestedImagery.current = null;
			return matches || (takeImageryConsent?.(source) ?? false);
		},
		[takeImageryConsent],
	);
	const viewOnly = !imagery.data?.imagery && viewingImagery !== null;
	const noAerial =
		map && imagery.isSuccess && !imagery.data.imagery && !viewingImagery;
	const lookedUpLatitude = imagery.data?.latitude;
	const lookedUpLongitude = imagery.data?.longitude;
	const siteCentre =
		recordedCentre ??
		(typeof lookedUpLatitude === "number" &&
		typeof lookedUpLongitude === "number"
			? ([lookedUpLongitude, lookedUpLatitude] as const)
			: null);

	const [manualLocation, setManualLocation] = useState(false);
	const [locating, setLocating] = useState(false);
	const [locationError, setLocationError] = useState(false);
	const locationRequest = useRef(0);
	useEffect(() => {
		setLocating(false);
		setLocationError(false);
		return () => {
			locationRequest.current++;
		};
	}, [view, active, session.query_scope, geometryImport?.projectId]);
	const positioned = siteCentre !== null || mapReferenced;
	const showLocation =
		editingLayout &&
		view !== "scene" &&
		(manualLocation || (!positioned && (map || !!planImagery)));
	async function findAddress() {
		const request = ++locationRequest.current;
		setLocating(true);
		setLocationError(false);
		const located = await locateProjectSite(site, config).catch(() => null);
		if (
			request !== locationRequest.current ||
			!client.isCurrentScope(session.query_scope)
		)
			return;
		setLocating(false);
		if (!located) {
			setLocationError(true);
			setManualLocation(true);
			return;
		}
		edit((current) => {
			const brief = readBrief(current.brief);
			if (!sameJson(brief.site, site)) return current;
			return {
				...invalidateEnergyReplay(current),
				brief: { ...brief, site: located },
			};
		});
	}
	const latitude = site.latitude ?? imagery.data?.latitude,
		longitude = site.longitude ?? imagery.data?.longitude,
		country = site.country_code ?? imagery.data?.country;
	const outline = useQuery({
		queryKey: [
			session.query_scope,
			"sc-solar-outline",
			geometryImport?.projectId,
			site.location_label,
			site.coordinate_basis,
			placeQuery,
			country,
			latitude,
			longitude,
		],
		enabled: map && !blocked && imagery.isSuccess && Boolean(placeQuery.trim()),
		retry: false,
		queryFn: async ({ signal }) => {
			if (
				typeof latitude !== "number" ||
				typeof longitude !== "number" ||
				typeof country !== "string"
			)
				return null;
			const found = readSiteOutline(
				await client.query(
					"places/outline",
					{
						schema_version: 1,
						query: placeQuery,
						country,
						latitude,
						longitude,
					},
					session.query_scope,
					signal,
				),
				country,
			);
			// A postal lookup supplies a map centre, never a chosen building.
			return found &&
				(!recordedCentre || site.coordinate_basis !== "user_entered")
				? { ...found, preferredPlaneId: null }
				: found;
		},
	});
	return {
		imagery,
		viewingImagery,
		planImagery,
		requestedImagery,
		takeMapConsent,
		viewOnly,
		noAerial,
		siteCentre,
		manualLocation,
		setManualLocation,
		locating,
		locationError,
		positioned,
		showLocation,
		findAddress,
		siteOutline:
			map &&
			!blocked &&
			imagery.isSuccess &&
			outline.isSuccess &&
			!outline.isFetching
				? outline.data
				: null,
	};
}
