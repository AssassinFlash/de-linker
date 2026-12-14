"""POST /roof/outline: the official outline and roof planes at a clicked position.

The postcode gives the state, the state its LoD2 source; the building whose
footprint contains the position (or the nearest one within CLICK_TOLERANCE_M)
is returned with every roof plane, its tilt and facing, and how many
panels of the declared dimensions fit on it.
"""

from __future__ import annotations

import math
from pathlib import Path
from typing import Any

from pyproj import Transformer
from shapely.geometry import Point, Polygon
from shapely.geometry.base import BaseGeometry

from .. import geo
from ..models import (
    Locale,
    PanelDimensions,
    RoofPackRequest,
    RoofPlaneResult,
    RoofRequest,
    RoofResult,
)
from ..texts import t
from . import europe, footprints, lod2
from .citygml import Building, Ring2, RoofPlane
from .packing import pack

# A click on the eaves overhang or the roof edge of the aerial image still
# selects the building: LoD2 footprints follow the walls, roofs reach beyond them.
CLICK_TOLERANCE_M = 3.0

# The rules the roof step's own assumptions paragraph discloses (they describe
# the packing of planes, not the design of a household).
ROOF_ASSUMPTIONS = (
    "roof_flat",
    "roof_max_tilt",
    "roof_north",
    "roof_edge_inset",
    "module_gap",
)

# WGS84 coordinates are rounded to 7 decimals (about 1 cm): the projection
# library's last bits differ between platforms, and a map has no use for more.
COORD_DECIMALS = 7


def _ring(zone: int, ring: list[list[float]]) -> list[tuple[float, float]]:
    return [
        (round(lon, COORD_DECIMALS), round(lat, COORD_DECIMALS))
        for lon, lat in (lod2.to_wgs84(zone, x, y) for x, y in ring)
    ]


def _shape(building: dict[str, Any]) -> BaseGeometry:
    rings = building["footprint"] or [plane["ring"] for plane in building["planes"]]
    polygons = [Polygon(ring) for ring in rings if len(ring) >= 3]
    valid = [p if p.is_valid else p.buffer(0) for p in polygons]
    union: BaseGeometry = valid[0]
    for polygon in valid[1:]:
        union = union.union(polygon)
    return union


class RoofService:
    def __init__(
        self,
        cache_dir: Path,
        index: lod2.TileIndex | None = None,
    ) -> None:
        self._index = index or lod2.TileIndex(cache_dir)
        # One published part per quadkey cell, kept because a part is tens of
        # megabytes and the next request in the same city reads it again.
        self._footprint_cache = cache_dir / "footprints"
        self._footprint_cache.mkdir(parents=True, exist_ok=True)

    def outline(self, request: RoofRequest) -> RoofResult:
        module = request.module
        locale = request.locale
        place = geo.lookup(request.plz, request.country)
        if place is None:
            raise lod2.Lod2Unavailable(f"unknown postcode {request.plz}")
        latitude, longitude = request.location.latitude, request.location.longitude
        # A country whose official model is published outside the German state
        # scheme is read first; everything else goes through the state table.
        # Measured 2026-11-15: only the Netherlands and Switzerland publish a
        # nationwide model with roof surfaces, and Switzerland's tile lookup is
        # not built yet.
        model = europe.read(place.country, latitude, longitude)
        if model is not None:
            if not model.blocked and not model.buildings:
                return self._from_footprints(
                    place.country,
                    latitude,
                    longitude,
                    locale,
                    module,
                    excluded=model.excluded_wgs84(),
                )
            return self._from_model(model, latitude, longitude, locale, module)
        # No measured roof geometry here. Germany still answers from its states'
        # LoD2; every other country answers from the global building footprints,
        # which give the real outline and leave the pitch to the customer. The
        # outline is what the map draws, so the step never has to say it has no
        # outline at all.
        try:
            tile = lod2.tile_for(place.iso_region, latitude, longitude)
        except lod2.Lod2Unavailable:
            return self._from_footprints(
                place.country, latitude, longitude, locale, module
            )
        index = self._index.load(tile)
        x, y = lod2.to_utm(tile.zone, latitude, longitude)
        point = Point(x, y)
        best: tuple[float, dict[str, Any]] | None = None
        candidates = [] if lod2.excludes(index, point) else index["buildings"]
        for building in candidates:
            distance = _shape(building).distance(point)
            if distance <= CLICK_TOLERANCE_M and (best is None or distance < best[0]):
                best = (distance, building)
        name = f"{module.pmax_w:g} Wp"
        source = f"LoD2 {place.iso_region}"
        assumptions = [t(f"assume.{key}", locale) for key in ROOF_ASSUMPTIONS]
        if best is None:
            return RoofResult(
                found=False,
                building_id=None,
                address=None,
                distance_m=None,
                outline=[],
                planes=[],
                modules=0,
                kwp=0.0,
                module=name,
                module_wp=module.pmax_w,
                source=source,
                licence=tile.licence,
                assumptions=assumptions,
            )
        distance, building = best
        planes: list[RoofPlaneResult] = []
        for number, raw in enumerate(building["planes"], start=1):
            plane = RoofPlane(
                ring=[(float(px), float(py)) for px, py in raw["ring"]],
                tilt_deg=raw["tilt"],
                azimuth_deg=raw["azimuth"],
                area_m2=raw["area"],
            )
            packed = pack(plane, module)
            count = len(packed.modules)
            planes.append(
                RoofPlaneResult(
                    id=number,
                    polygon=_ring(tile.zone, raw["ring"]),
                    tilt_deg=plane.tilt_deg,
                    azimuth_deg=plane.azimuth_deg,
                    area_m2=plane.area_m2,
                    usable=packed.usable,
                    excluded_reason=packed.reason,
                    modules=count,
                    kwp=round(count * module.pmax_w / 1000, 2),
                    module_polygons=[
                        _ring(tile.zone, [list(p) for p in ring])
                        for ring in packed.modules
                    ],
                )
            )
        total = sum(p.modules for p in planes)
        return RoofResult(
            found=True,
            building_id=building["id"],
            address=building["address"],
            distance_m=round(distance, 1),
            outline=[_ring(tile.zone, ring) for ring in building["footprint"]],
            planes=planes,
            modules=total,
            kwp=round(total * module.pmax_w / 1000, 2),
            module=name,
            module_wp=module.pmax_w,
            source=source,
            licence=tile.licence,
            assumptions=assumptions,
        )

    def _from_model(
        self,
        model: europe.ModelResult,
        latitude: float,
        longitude: float,
        locale: Locale,
        module: PanelDimensions,
    ) -> RoofResult:
        """The roof at a position, from a country's own 3D model.

        The model answers in its own projected CRS; the rings are transformed
        back to WGS84 here so the map and the report see the same coordinates
        the German path produces.
        """
        name = f"{module.pmax_w:g} Wp"
        assumptions = [t(f"assume.{key}", locale) for key in ROOF_ASSUMPTIONS]
        to_wgs84 = model.transformer
        to_local = europe.to_model(model.country)
        x, y = to_local.transform(longitude, latitude)
        best: tuple[float, Building] | None = None
        for building in model.buildings:
            footprint = building.footprint[0] if building.footprint else None
            if footprint is None:
                continue
            distance = europe.distance_m(footprint, x, y)
            if distance <= CLICK_TOLERANCE_M and (best is None or distance < best[0]):
                best = (distance, building)
        source = f"{model.country} 3D model"
        if best is None:
            return RoofResult(
                found=False,
                building_id=None,
                address=None,
                distance_m=None,
                outline=[],
                planes=[],
                modules=0,
                kwp=0.0,
                module=name,
                module_wp=module.pmax_w,
                source=source,
                licence=model.licence,
                assumptions=assumptions,
            )
        distance, building = best
        planes: list[RoofPlaneResult] = []
        for number, plane in enumerate(building.planes, start=1):
            packed = pack(plane, module)
            count = len(packed.modules)
            planes.append(
                RoofPlaneResult(
                    id=number,
                    polygon=_wgs84_ring(to_wgs84, plane.ring),
                    tilt_deg=plane.tilt_deg,
                    azimuth_deg=plane.azimuth_deg,
                    area_m2=plane.area_m2,
                    usable=packed.usable,
                    excluded_reason=packed.reason,
                    modules=count,
                    kwp=round(count * module.pmax_w / 1000, 2),
                    module_polygons=[
                        _wgs84_ring(
                            to_wgs84, [(float(px), float(py)) for px, py in ring]
                        )
                        for ring in packed.modules
                    ],
                )
            )
        total = sum(p.modules for p in planes)
        return RoofResult(
            found=True,
            building_id=building.id,
            address=building.address,
            distance_m=round(distance, 1),
            outline=[
                _wgs84_ring(to_wgs84, ring) for ring in (building.footprint or [])
            ],
            planes=planes,
            modules=total,
            kwp=round(total * module.pmax_w / 1000, 2),
            module=name,
            module_wp=module.pmax_w,
            source=source,
            licence=model.licence,
            assumptions=assumptions,
        )

    def _from_footprints(
        self,
        country: str,
        latitude: float,
        longitude: float,
        locale: Locale,
        module: PanelDimensions,
        *,
        excluded: tuple[Ring2, ...] = (),
    ) -> RoofResult:
        """The real outline of the building at a position, with no measured roof.

        Countries outside Germany, the Netherlands and Switzerland publish no
        roof geometry, but the building itself exists and its plan is open data.
        Returning the outline lets the map show the building and the customer
        set the pitch they can see; returning `found: false` would claim the
        tool knows nothing about a building it can draw.
        """
        name = f"{module.pmax_w:g} Wp"
        empty = RoofResult(
            found=False,
            building_id=None,
            address=None,
            distance_m=None,
            outline=[],
            planes=[],
            modules=0,
            kwp=0.0,
            module=name,
            module_wp=module.pmax_w,
            source="Microsoft building footprints",
            licence=footprints.LICENCE,
            assumptions=[t(f"assume.{key}", locale) for key in ROOF_ASSUMPTIONS],
        )
        key = footprints.quadkey(latitude, longitude)
        url = footprints.part_url(country, key)
        if url is None:
            return empty
        cached = self._footprint_cache / f"{country}-{key}.geojsonl.gz"
        try:
            archive = (
                cached.read_bytes() if cached.exists() else footprints.download(url)
            )
        except (OSError, ValueError):
            return empty
        if not cached.exists():
            try:
                cached.write_bytes(archive)
            except OSError:
                pass
        ring = footprints.nearest(
            footprints.outlines(archive, latitude, longitude, excluded=excluded),
            latitude,
            longitude,
        )
        if ring is None:
            return empty
        return RoofResult(
            found=True,
            building_id=f"{country} outline {key}",
            address=None,
            distance_m=0.0,
            outline=[
                [(round(x, COORD_DECIMALS), round(y, COORD_DECIMALS)) for x, y in ring]
            ],
            # No measured plane: the pitch and facing are the customer's, entered
            # on the map. Guessing them would put a number on the offer that no
            # survey supports.
            planes=[],
            modules=0,
            kwp=0.0,
            module=name,
            module_wp=module.pmax_w,
            source="Microsoft building footprints",
            licence=footprints.LICENCE,
            assumptions=[
                *(
                    t(f"assume.{name}", locale)
                    for name in ("roof_edge_inset", "module_gap")
                ),
                t("assume.outline_only", locale),
            ],
        )


def _wgs84_ring(
    transformer: Transformer, ring: list[tuple[float, float]]
) -> list[tuple[float, float]]:
    return [
        (round(lon, COORD_DECIMALS), round(lat, COORD_DECIMALS))
        for lon, lat in (transformer.transform(x, y) for x, y in ring)
    ]


def _zone(longitude: float) -> int:
    """The UTM zone of a longitude, by the standard six-degree division.

    This used to be Germany's own split — "32 west of 12° E, 33 east of it" —
    which projected Lisbon into zone 32 and Athens into 33. Measured
    2026-11-15: Lisbon is zone 29, Athens zone 34, and a wrong zone displaces
    every outline by hundreds of kilometres.
    """
    return int(math.floor((longitude + 180.0) / 6.0)) % 60 + 1


def pack_drawn(request: RoofPackRequest) -> RoofPlaneResult:
    """Modules on a plane the user drew on the aerial image, at the tilt and facing they give."""
    module = request.module
    zone = _zone(request.polygon[0][0])
    ring = [
        lod2.to_utm(zone, latitude, longitude)
        for longitude, latitude in request.polygon
    ]
    horizontal = Polygon(ring)
    area = horizontal.area / max(math.cos(math.radians(request.tilt_deg)), 1e-6)
    plane = RoofPlane(
        ring=ring,
        tilt_deg=request.tilt_deg,
        azimuth_deg=request.azimuth_deg,
        area_m2=round(area, 2),
    )
    packed = pack(plane, module)
    count = len(packed.modules)
    return RoofPlaneResult(
        id=1,
        polygon=[(float(lon), float(lat)) for lon, lat in request.polygon],
        tilt_deg=plane.tilt_deg,
        azimuth_deg=plane.azimuth_deg,
        area_m2=plane.area_m2,
        usable=packed.usable,
        excluded_reason=packed.reason,
        modules=count,
        kwp=round(count * module.pmax_w / 1000, 2),
        module_polygons=[
            _ring(zone, [list(p) for p in ring]) for ring in packed.modules
        ],
    )
