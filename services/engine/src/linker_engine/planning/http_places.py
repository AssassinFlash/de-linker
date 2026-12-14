"""Resolve private site lookups and select the surveyed building at a map position."""

from __future__ import annotations

import os
from collections.abc import Callable, Iterable
from dataclasses import dataclass
from pathlib import Path
from typing import Any

from fastapi import FastAPI, Request
from shapely.geometry import MultiPolygon, Point, Polygon
from shapely.ops import unary_union

from .. import geo, imagery
from ..models import Imagery
from ..roof import europe, footprints, lod2
from ..roof.citygml import Ring2, RoofPlane
from .access import active_actor
from .canonical import Json, Object, digest, encode
from .errors import NotFound
from .http_documents import PlaceLookup, PlaceOutline
from .service_boundary import verified_actor
from .workspace import Workspace

OUTLINE_SEARCH_RADIUS_M = 60.0


def _reference_numbers(value: Json) -> Json:
    # A browser or PHP can re-encode 37.0 as 37. Normalize this spelling
    # only for the digest. Preserve the coordinates and their order on wire.
    if isinstance(value, float) and value.is_integer():
        return int(value)
    if isinstance(value, list):
        return [_reference_numbers(item) for item in value]
    if isinstance(value, dict):
        return {key: _reference_numbers(item) for key, item in value.items()}
    return value


def _with_reference(data: Object, licence_url: str | None) -> Object:
    """Identify the exact displayed survey, independent of any marker preference."""
    ring = data["outline"]
    if licence_url is None or not isinstance(ring, list) or len(ring) < 3:
        return data
    fields = {
        key: data[key]
        for key in ("country_code", "licence", "source", "outline", "planes")
    }
    fields["licence_url"] = licence_url
    return {
        **data,
        "licence_url": licence_url,
        "reference_sha256": digest(encode(_reference_numbers(fields))),
    }


def _footprint_licence(source: str, licence: str) -> str | None:
    if source == "Microsoft building footprints" and licence == footprints.LICENCE:
        return footprints.LICENCE_URL
    if source == "OpenStreetMap contributors" and licence == footprints.OSM_LICENCE:
        return "https://www.openstreetmap.org/copyright"
    return None


def _model_licence(country: str, model: europe.ModelResult) -> str | None:
    if model.country != country or model.licence != europe.LICENCES.get(country):
        return None
    if country == "NL":
        return "https://docs.3dbag.nl/en/copyright/"
    if country in ("CH", "LI"):
        return "https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices"
    return None


def _tile_licence(state: str, tile: lod2.Tile) -> str | None:
    # Match the complete attribution to the state registry before selecting
    # a fixed licence URL. Do not use a provider-supplied link as authority.
    if tile.state != state or tile.licence != lod2.sources().get(state, {}).get(
        "license"
    ):
        return None
    return {
        "CC BY 4.0": "https://creativecommons.org/licenses/by/4.0/",
        "DL-DE/BY-2.0": "https://www.govdata.de/dl-de/by-2-0",
        "DL-DE/Zero-2.0": "https://www.govdata.de/dl-de/zero-2-0",
    }.get(tile.licence.partition(" (")[0])


def _imagery_reply(service: Imagery | None) -> Object | None:
    """Serialize the aerial layer independently of the address lookup."""
    if service is None:
        return None
    return {
        "tiles": list(service.tiles),
        "credit": service.credit,
        "licence": service.licence,
        "licence_url": service.licence_url,
    }


def _usable(planes: Iterable[RoofPlane]) -> list[RoofPlane]:
    return [
        plane
        for plane in planes
        if 0.0 <= plane.tilt_deg < 90.0
        and 1.0 <= plane.area_m2 <= 3000.0
        and len(plane.ring) >= 3
    ]


def _tile_planes(record: dict[str, Any]) -> Iterable[RoofPlane]:
    for raw in record.get("planes", []):
        yield RoofPlane(
            raw["ring"],
            float(raw.get("tilt", -1)),
            float(raw["azimuth"]),
            float(raw.get("area", 0)),
        )


@dataclass(frozen=True)
class _BuildingPart:
    ground: Ring2 | None
    planes: list[RoofPlane]
    unique_hit: bool


def _nearest(
    buildings: Iterable[tuple[list[Ring2], Iterable[RoofPlane]]], point: Point
) -> _BuildingPart | None:
    """Match each ground surface, keeping the exact part that won the search."""
    radius = OUTLINE_SEARCH_RADIUS_M
    x, y = point.x, point.y
    best: _BuildingPart | None = None
    for ground, source in buildings:
        # Without a surveyed footprint only planes we can actually return
        # may admit this building to the search. Retain that same set.
        planes = None if ground else _usable(source)
        rings = ground if planes is None else [plane.ring for plane in planes]
        for ring in rings:
            # Skip distant parts without building geometry for an entire tile.
            # A large building can contain the point with every vertex far away.
            if (
                len(ring) < 3
                or all(px < x - radius for px, _ in ring)
                or all(px > x + radius for px, _ in ring)
                or all(py < y - radius for _, py in ring)
                or all(py > y + radius for _, py in ring)
            ):
                continue
            polygon = Polygon(ring)
            shape = polygon if polygon.is_valid else polygon.buffer(0)
            distance = shape.distance(point)
            if best is not None and distance == radius == 0:
                # Keep the original display order. A second building or part
                # touching the marker rules out automatic preference.
                return _BuildingPart(best.ground, best.planes, unique_hit=False)
            if distance <= radius and (best is None or distance < radius):
                if planes is None:
                    planes = _usable(source)
                best = _BuildingPart(
                    ring if ground else None, planes, unique_hit=distance == 0
                )
                radius = distance
    return best


def _roof_outline(planes: list[RoofPlane], point: Point) -> Ring2 | None:
    polygons = [Polygon(plane.ring) for plane in planes]
    valid = [p if p.is_valid else p.buffer(0) for p in polygons if not p.is_empty]
    if not valid:
        return None
    merged = unary_union(valid)
    # CityGML can merge disconnected building parts into one feature.
    # A convex hull would add usable map area across the gap.
    target = (
        min(merged.geoms, key=point.distance, default=None)
        if isinstance(merged, MultiPolygon)
        else merged
    )
    if isinstance(target, Polygon) and len(target.exterior.coords) >= 4:
        return [(float(x), float(y)) for x, y in target.exterior.coords[:-1]]
    return None


def _preferred_plane(outer: Ring2, planes: list[RoofPlane], point: Point) -> int | None:
    """Only suggest a unique roof that contains the marker on this building part."""
    outline = Polygon(outer)
    if not outline.is_valid or not outline.contains(point):
        return None
    selected = None
    for number, plane in enumerate(planes, start=1):
        shape = Polygon(plane.ring)
        if not shape.is_valid or not shape.covers(point):
            continue
        if (
            selected is not None
            or not shape.contains(point)
            or not outline.covers(shape)
        ):
            return None
        selected = number
    return selected


def _survey(
    country: str,
    source: str,
    licence: str,
    ground: Ring2 | None,
    point: Point,
    valid: list[RoofPlane],
    to_wgs84: Callable[[float, float], tuple[float, float]],
    *,
    licence_url: str | None,
    suggest: bool,
) -> Object | None:
    if not valid:
        return None
    outer = ground or _roof_outline(valid, point)
    if outer is None:
        return None

    def projected(ring: Ring2) -> Json:
        return [
            [round(float(lon), 7), round(float(lat), 7)]
            for lon, lat in (to_wgs84(x, y) for x, y in ring)
        ]

    preferred = _preferred_plane(outer, valid, point) if suggest else None
    data: Object = {
        "schema_version": 1,
        "found": True,
        "country_code": country,
        **({"preferred_plane_id": preferred} if preferred is not None else {}),
        "outline": projected(outer),
        "source": source,
        "licence": licence,
        "planes": [
            {
                "id": index,
                "polygon": projected(plane.ring),
                "tilt_deg": round(plane.tilt_deg, 1),
                "azimuth_deg": round(plane.azimuth_deg, 1),
                "area_m2": round(plane.area_m2, 2),
            }
            for index, plane in enumerate(valid, start=1)
        ],
    }
    return _with_reference(data, licence_url)


def _no_outline(country: str) -> Object:
    return {"schema_version": 1, "found": False, "country_code": country}


def _official_3d_outline(
    place: geo.Place,
    latitude: float,
    longitude: float,
    *,
    exclusions: list[Ring2] | None = None,
) -> Object | None:
    # The planner also calls this endpoint with its postcode fallback. Such
    # a position can find a building, but cannot identify a preferred roof.
    suggest = (round(latitude, 7), round(longitude, 7)) != (
        round(place.latitude, 7),
        round(place.longitude, 7),
    )
    if place.country in ("NL", "CH", "LI"):
        try:
            model = europe.read(place.country, latitude, longitude)
        except europe.ModelUnavailable:
            return None
        if model is None:
            return None
        if model.blocked:
            return _no_outline(place.country)
        if exclusions is not None:
            exclusions.extend(model.excluded_wgs84())
        point = Point(europe.to_model(model.country).transform(longitude, latitude))
        match = _nearest(
            ((item.footprint, item.planes) for item in model.buildings),
            point,
        )
        if match is None:
            return None
        return _survey(
            place.country,
            f"{model.country} 3D model",
            model.licence,
            match.ground,
            point,
            match.planes,
            model.transformer.transform,
            licence_url=_model_licence(place.country, model),
            suggest=suggest and model.can_suggest and match.unique_hit,
        )
    if place.country != "DE":
        return None
    cache_dir = (
        Path(os.environ.get("LINKER_ENGINE_CACHE") or "/tmp/linker-engine-cache")
        / "lod2"
    )
    try:
        tile = lod2.tile_for(place.iso_region, latitude, longitude)
        index = lod2.TileIndex(cache_dir).load(tile)
    except lod2.Lod2Unavailable:
        return None
    point = Point(lod2.to_utm(tile.zone, latitude, longitude))
    if lod2.excludes(index, point):
        return _no_outline(place.country)
    selected = _nearest(
        (
            (item.get("footprint") or [], _tile_planes(item))
            for item in index["buildings"]
        ),
        point,
    )
    if selected is None or not selected.planes:
        if exclusions is not None:
            exclusions.extend(
                [lod2.to_wgs84(tile.zone, x, y) for x, y in ring]
                for ring in index.get("excluded", ())
            )
        return None
    return _survey(
        place.country,
        f"LoD2 {place.iso_region}",
        tile.licence,
        selected.ground,
        point,
        selected.planes,
        lambda x, y: lod2.to_wgs84(tile.zone, x, y),
        licence_url=_tile_licence(place.iso_region, tile),
        suggest=suggest and selected.unique_hit,
    )


def register_places(app: FastAPI, workspace: Workspace) -> None:
    geo.countries()

    def check_owner(request: Request) -> None:
        actor = verified_actor(request.scope)
        with workspace.database.read() as connection:
            active_actor(connection, actor)

    @app.post("/places/lookup")
    def lookup_place(body: PlaceLookup, request: Request) -> Object:
        """Resolve postcode, country and map layers without assigning ambiguous postcodes."""
        check_owner(request)
        query = body.query.strip()
        if not query:
            raise NotFound("place not found")
        found = geo.lookup(query, body.country)
        country = (
            found.country if found else body.country.upper() if body.country else None
        )
        editing = (
            imagery.for_editing(country, found.iso_region if found else None)
            if country
            else None
        )
        # Keep viewing pixels separate from the editing source consumed by the design tools.
        viewing = imagery.for_viewing(country) if country and editing is None else None
        layers = {
            "imagery": _imagery_reply(editing),
            "viewing_imagery": _imagery_reply(viewing),
        }
        if found is None:
            # A postcode several countries write the same way is not a failure
            # of the visitor's input; the screen asks for the country instead of
            # claiming the place does not exist.
            shared = body.country is None and len(geo.countries_of(query)) > 1
            return {
                "schema_version": 1,
                "found": False,
                "query": query,
                "needs_country": shared,
                "attribution": geo.ATTRIBUTION,
                # A street address resolved by the browser's Google geocoder
                # need not exist in the postal table. Its saved coordinates
                # still need the selected country's aerial layer.
                **layers,
            }
        return {
            "schema_version": 1,
            "found": True,
            "query": query,
            "country_code": found.country,
            "location_label": f"{found.postcode} {found.name}",
            "latitude": found.latitude,
            "longitude": found.longitude,
            "region": found.region,
            "timezone": found.timezone,
            "attribution": geo.ATTRIBUTION,
            **layers,
        }

    @app.post("/places/outline")
    def place_outline(body: PlaceOutline, request: Request) -> Object:
        """Use surveyed planes first, then a 2D outline if available."""
        check_owner(request)
        place = geo.lookup(body.query.strip(), body.country)
        if place is None:
            raise NotFound("place not found")
        exclusions: list[Ring2] = []
        official = _official_3d_outline(
            place, body.latitude, body.longitude, exclusions=exclusions
        )
        if official is not None:
            return official
        found = footprints.outline_payload(
            place.country, body.latitude, body.longitude, excluded=tuple(exclusions)
        )
        if found is None:
            return _no_outline(place.country)
        return _with_reference(
            {
                "schema_version": 1,
                "found": True,
                "country_code": place.country,
                "outline": found["outline"],
                "source": found["source"],
                "licence": found["licence"],
                "planes": found.get("planes", []),
            },
            _footprint_licence(found["source"], found["licence"]),
        )
