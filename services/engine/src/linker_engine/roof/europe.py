"""Documented 3D building models outside Germany, fetched per position.

Germany publishes LoD2 CityGML per federal state and `lod2.py` reads it. Two
other European countries publish a nationwide model with roof surfaces at the
same level, and this module reads them:

- **NL** — 3D BAG (TU Delft / 3DGI), CC BY 4.0. An OGC API returns CityJSON for
  a bounding box; each building carries its roof surfaces as `MultiSurface`
  geometry with an explicit level of detail.
- **CH** — swissBUILDINGS3D, published by swisstopo for free reuse with
  attribution. Its per-tile downloads are read the same way once a tile is
  located for the position.

Measured 2026-11-15 against the live Dutch service: a query at Amsterdam's
centre returns one building with `b3_dak_type=slanted`, ridge height 15.0 m,
eave 7.47 m, four storeys and a `MultiSurface` roof. The response is real
geometry, not footprints.

Anything else in Europe publishes footprints only. There the roof's pitch and
facing come from the customer or from the plane they draw, which `pack_drawn`
already handles.
"""

from __future__ import annotations

import http.client
import json
import math
import os
import re
import tempfile
import urllib.error
import urllib.parse
import urllib.request
from dataclasses import dataclass
from functools import cache
from pathlib import Path
from typing import Any, cast

from pyproj import Transformer

from . import swiss
from .citygml import Building, Ring2, RoofPlane, plane_of
from .cityjson import surface_rings

USER_AGENT = "linker-engine (de-linker.com Solution Configurator)"

# The Dutch model is published in EPSG:7415 (RD New + NAP); a bounding box in
# degrees returns nothing, which the service proves by answering an empty set.
DUTCH_CRS = "EPSG:7415"
DUTCH_ENDPOINT = "https://api.3dbag.nl/collections/pand/items"
# Keep the query bounded. A truncated page can still provide a preview.
DUTCH_LIMIT = 8

# A position is inside this many metres of a building to select it, matching
# the German path's click tolerance.
CLICK_TOLERANCE_M = 3.0

# The largest surface this tool will call a roof plane. The bound is the same
# one a visitor's drawn plane must meet (`MAX_DRAWN_PLANE_M2`), and it is what
# separates a roof from the walls and ground slab that CityJSON puts in the
# same MultiSurface.
MAX_ROOF_PLANE_M2 = 3000.0

LICENCES = {
    "NL": "CC BY 4.0 (3D BAG, TU Delft / 3DGI)",
    "CH": "swisstopo free geodata, attribution required",
    "LI": "swisstopo free geodata, attribution required",
}

# Each model is published in its own national grid; the rings are transformed
# back to WGS84 for the map and the report.
CRS = {"NL": DUTCH_CRS, "CH": "EPSG:2056", "LI": "EPSG:2056"}
MAX_SWISS_CACHE_FILES = 6


def model_crs(country: str) -> str:
    """The projected CRS a country's model answers in."""
    return CRS[country]


@cache
def to_model(country: str) -> Transformer:
    """Use the same projection for source clipping, openings and roof picking."""
    return Transformer.from_crs("EPSG:4326", model_crs(country), always_xy=True)


@cache
def _to_wgs84(country: str) -> Transformer:
    return Transformer.from_crs(model_crs(country), "EPSG:4326", always_xy=True)


class ModelUnavailable(RuntimeError):
    """No documented 3D model could be read for the position."""


@dataclass(frozen=True)
class ModelResult:
    country: str
    buildings: list[Building]
    licence: str
    # Coordinates are returned in the model's own projected CRS so the caller
    # can reproduce the same rings for the map.
    transformer: Transformer
    can_suggest: bool = True
    blocked: bool = False
    excluded: tuple[Ring2, ...] = ()

    def excluded_wgs84(self) -> tuple[Ring2, ...]:
        return tuple(
            [self.transformer.transform(x, y) for x, y in ring]
            for ring in self.excluded
        )


def _dutch_bbox(latitude: float, longitude: float, metres: float) -> str:
    to_rd = to_model("NL")
    x, y = to_rd.transform(longitude, latitude)
    return f"{x - metres},{y - metres},{x + metres},{y + metres}"


def _fetch_dutch(
    latitude: float, longitude: float, *, search_m: float = 30.0
) -> dict[str, Any]:
    """The building page for a position, with one retry on a short read.

    Measured 2026-11-15: the same service occasionally closes a chunked body
    before its last chunk (`IncompleteRead: 36731 bytes read, 9998 more
    expected`). A second attempt answers in full, so one retry covers it and a
    persistent failure still surfaces as unavailable.
    """
    query = urllib.parse.urlencode(
        {"limit": DUTCH_LIMIT, "bbox": _dutch_bbox(latitude, longitude, search_m)}
    )
    url = f"{DUTCH_ENDPOINT}?{query}"
    last: Exception | None = None
    for _attempt in range(2):
        request = urllib.request.Request(
            url, headers={"Accept": "application/geo+json", "User-Agent": USER_AGENT}
        )
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                return cast(dict[str, Any], json.load(response))
        except http.client.IncompleteRead as error:
            last = error
            continue
        except (urllib.error.URLError, TimeoutError, ValueError) as error:
            raise ModelUnavailable(f"3D BAG did not answer: {error}") from error
    raise ModelUnavailable(f"3D BAG read was truncated twice: {last}")


def _complete_dutch_page(document: dict[str, Any]) -> bool:
    """A missing neighbour may overlap the marker. Never follow a page link."""
    links = document.get("links", [])
    if not isinstance(links, list) or any(
        not isinstance(link, dict) or link.get("rel") == "next" for link in links
    ):
        return False
    count = len(document["features"])
    for field in ("numberReturned", "numberMatched"):
        if field in document and (
            type(document[field]) is not int or document[field] != count
        ):
            return False
    return count < DUTCH_LIMIT or "numberMatched" in document


def _ring(
    points: list[int],
    vertices: list[list[float]],
    offset: list[float],
    scale: list[float],
) -> list[tuple[float, float, float]]:
    out: list[tuple[float, float, float]] = []
    for index in points:
        if not 0 <= index < len(vertices):
            return []
        vertex = vertices[index]
        out.append(
            (
                vertex[0] * scale[0] + offset[0],
                vertex[1] * scale[1] + offset[1],
                vertex[2] * scale[2] + offset[2],
            )
        )
    return out


def _transform(
    document: dict[str, Any], feature: dict[str, Any]
) -> tuple[list[float], list[float]]:
    """The affine a feature's integer vertices are stored in.

    CityJSON lets the transform sit at three depths and the Dutch service uses
    the deepest: measured 2026-11-15, `document["metadata"]["metadata"]
    ["transform"]` carries `scale 0.001` and a `translate` near 121497, 487042
    — RD New metres — while the document and the feature both have no
    `transform` key at all. Reading the shallow places gave scale 1 and
    translate 0, which turned one building's ground slab into 94 km².
    """
    for holder in (
        feature.get("transform"),
        document.get("transform"),
        (document.get("metadata") or {}).get("transform"),
        ((document.get("metadata") or {}).get("metadata") or {}).get("transform"),
    ):
        if isinstance(holder, dict):
            scale = [float(v) for v in holder.get("scale", [1.0, 1.0, 1.0])]
            offset = [float(v) for v in holder.get("translate", [0.0, 0.0, 0.0])]
            return scale, offset
    return [1.0, 1.0, 1.0], [0.0, 0.0, 0.0]


def _dutch_buildings(document: dict[str, Any]) -> list[Building]:
    """Roof surfaces of every building in the answer.

    The vertex table sits on each feature, not on the document: measured
    2026-11-15 against the live service, `document["vertices"]` is empty and
    `feature["vertices"]` holds 118 entries for one building. Reading the
    document table indexes nothing. Only roof surfaces are kept — a building's
    walls and floor carry no module.
    """
    buildings: list[Building] = []
    for feature in cast(list[dict[str, Any]], document.get("features") or []):
        objects = cast(dict[str, Any], feature.get("CityObjects") or {})
        scale, offset = _transform(document, feature)
        vertices = cast(
            list[list[float]], feature.get("vertices") or document.get("vertices") or []
        )
        for object_id, item in objects.items():
            attributes = cast(dict[str, Any], item.get("attributes") or {})
            # The published roof type is a documented fact about the building,
            # not something derived from a point cloud here.
            if attributes.get("b3_dak_type") == "no_roof":
                continue
            planes: list[RoofPlane] = []
            footprint: list[Ring2] = []
            excluded: list[Ring2] = []
            for geometry in cast(list[dict[str, Any]], item.get("geometry") or []):
                lod = str(geometry.get("lod", ""))
                if not lod.startswith(("0", "1", "2")):
                    continue
                roof = lod.startswith("2")
                kind = "RoofSurface" if roof else "GroundSurface"
                for indices, has_opening in surface_rings(geometry, kind):
                    ring = _ring(indices, vertices, offset, scale)
                    if len(ring) < 3:
                        continue
                    if has_opening:
                        excluded.append([(x, y) for x, y, _ in ring])
                    elif roof:
                        plane = plane_of(ring)
                        if (
                            plane is not None
                            and plane.tilt_deg < 89.0
                            and 0.5 <= plane.area_m2 <= MAX_ROOF_PLANE_M2
                        ):
                            planes.append(plane)
                    else:
                        footprint.append([(x, y) for x, y, _ in ring])
            if planes or excluded:
                buildings.append(
                    Building(
                        id=object_id,
                        address=None,
                        footprint=footprint,
                        planes=planes,
                        excluded=excluded,
                    )
                )
    return buildings


def _at_marker(
    country: str, buildings: list[Building], x: float, y: float, *, can_suggest: bool
) -> ModelResult | None:
    # Retain exclusions even if no usable roof was returned. A second
    # provider may snap to a building outside the submitted position.
    excluded = tuple(ring for b in buildings for ring in b.excluded)
    blocked = any(distance_m(ring, x, y) == 0 for ring in excluded)
    available = [] if blocked else [b for b in buildings if b.planes]
    if not available and not excluded:
        return None
    return ModelResult(
        country=country,
        buildings=available,
        licence=LICENCES[country],
        transformer=_to_wgs84(country),
        can_suggest=bool(available) and can_suggest,
        excluded=excluded,
        blocked=blocked,
    )


def documented_models() -> dict[str, str]:
    """The countries whose official model this module can read, and its licence."""
    return dict(LICENCES)


def read(country: str, latitude: float, longitude: float) -> ModelResult | None:
    """The official 3D model at a position, or None where none is published.

    The Netherlands and Switzerland both publish a nationwide model with roof
    surfaces. Every other country in the service area publishes footprints
    only, and there the pitch and facing come from the customer or from the
    plane they draw, which `pack_drawn` already handles.
    """
    if country == "NL":
        x, y = to_model("NL").transform(longitude, latitude)
        nearby: list[Building] = []
        for radius in (30.0, 60.0):
            try:
                document = _fetch_dutch(latitude, longitude, search_m=radius)
            except ModelUnavailable:
                if nearby:
                    return _at_marker("NL", nearby, x, y, can_suggest=False)
                raise
            nearby.extend(_dutch_buildings(document))
            model = _at_marker(
                "NL", nearby, x, y, can_suggest=_complete_dutch_page(document)
            )
            if model is not None and (model.blocked or model.buildings):
                return model
        return model
    if country in ("CH", "LI"):
        return _read_swiss(latitude, longitude, country=country, tolerance_m=60.0)
    return None


# swisstopo publishes swissBUILDINGS3D as 1 km² tiles on a fixed EPSG:2056 grid.
SWISS_STAC = "https://data.geo.admin.ch/api/stac/v0.9"
SWISS_COLLECTION = "ch.swisstopo.swissbuildings3d_2"
# The tile grid step in metres: measured 2026-11-16, tile `1166-42` covers
# 7.414-7.471 E and 46.924-46.951 N, so one step is 1000 m of the projected grid.
SWISS_TILE_M = 1000.0


def _swiss_tile_name(x: float, y: float) -> str:
    """The tile identifier covering a position on the published grid."""
    return f"{int(x // SWISS_TILE_M)}-{int(y // SWISS_TILE_M)}"


def _swiss_cache_dir() -> Path:
    root = Path(os.environ.get("LINKER_ENGINE_CACHE") or "/tmp/linker-engine-cache")
    directory = root / "swiss"
    directory.mkdir(parents=True, exist_ok=True)
    return directory


def _prune_swiss_cache(directory: Path) -> None:
    files = sorted(
        directory.glob("*.dxf.zip"),
        key=lambda item: item.stat().st_mtime,
    )
    for stale in files[:-MAX_SWISS_CACHE_FILES]:
        stale.unlink(missing_ok=True)


def _read_swiss(
    latitude: float,
    longitude: float,
    *,
    country: str = "CH",
    tolerance_m: float = CLICK_TOLERANCE_M * 4,
) -> ModelResult | None:
    """Roof surfaces of the buildings near a Swiss or Liechtenstein position.

    The tile is 16 MB compressed and hundreds of MB expanded, so the zip is
    cached on disk (bounded LRU) and streamed with target filtering.

    The STAC search takes a WGS84 bbox, not the model's own metres: measured
    2026-11-16, sending EPSG:2056 metres answers `HTTP 400 Bad Request`.
    """
    to_lv95 = to_model(country)
    x, y = to_lv95.transform(longitude, latitude)
    tile = _swiss_tile(x, y, latitude, longitude)
    if tile is None:
        return None
    found = tile.nearest(x, y, tolerance_m)
    if found is None:
        return None
    building = Building(
        id=f"{country} {_swiss_tile_name(x, y)}",
        address=None,
        footprint=[found.footprint],
        excluded=found.excluded,
        planes=[
            RoofPlane(
                ring=surface.outline,
                tilt_deg=surface.tilt_deg,
                azimuth_deg=surface.azimuth_deg,
                area_m2=surface.area_m2,
            )
            for surface in found.surfaces
        ],
    )
    return _at_marker(country, [building], x, y, can_suggest=found.unique_hit)


def _swiss_tile(
    x: float, y: float, latitude: float, longitude: float
) -> swiss.Tile | None:
    """Download to bounded disk LRU cache and stream-parse around `(x, y)`."""
    span = 0.01
    url = (
        f"{SWISS_STAC}/collections/{SWISS_COLLECTION}/items"
        f"?bbox={longitude - span},{latitude - span},"
        f"{longitude + span},{latitude + span}&limit=50"
    )
    try:
        with urllib.request.urlopen(
            urllib.request.Request(url, headers={"User-Agent": USER_AGENT}),
            timeout=120,
        ) as response:
            document = cast(dict[str, Any], json.load(response))
    except (urllib.error.URLError, TimeoutError, ValueError) as error:
        raise ModelUnavailable(
            f"swissBUILDINGS3D index did not answer: {error}"
        ) from error

    candidates: list[tuple[float, str, str]] = []
    for feature in cast(list[dict[str, Any]], document.get("features") or []):
        assets = cast(dict[str, Any], feature.get("assets") or {})
        href = next(
            (
                str(asset.get("href", ""))
                for asset in assets.values()
                if str(asset.get("href", "")).endswith(".dxf.zip")
            ),
            None,
        )
        if href is None:
            continue
        bbox = feature.get("bbox")
        if not isinstance(bbox, list) or len(bbox) != 4:
            continue
        west, south, east, north = (float(value) for value in bbox)
        if not (west <= longitude <= east and south <= latitude <= north):
            continue
        raw_id = str(
            feature.get("id")
            or Path(urllib.parse.urlparse(href).path).name.removesuffix(".dxf.zip")
            or _swiss_tile_name(x, y)
        )
        tile_id = re.sub(r"[^A-Za-z0-9_.-]+", "_", raw_id) or _swiss_tile_name(x, y)
        candidates.append(((east - west) * (north - south), tile_id, href))
    if not candidates:
        return None
    candidates.sort()
    _, tile_id, href = candidates[0]
    directory = _swiss_cache_dir()
    zip_path = directory / f"{tile_id}.dxf.zip"
    if zip_path.exists():
        zip_path.touch()
    else:
        tmp_path: Path | None = None
        try:
            with urllib.request.urlopen(
                urllib.request.Request(href, headers={"User-Agent": USER_AGENT}),
                timeout=180,
            ) as response:
                with tempfile.NamedTemporaryFile(
                    dir=directory, suffix=".part", delete=False
                ) as handle:
                    tmp_path = Path(handle.name)
                    while chunk := response.read(65536):
                        handle.write(chunk)
            os.replace(tmp_path, zip_path)
            _prune_swiss_cache(directory)
        except (urllib.error.URLError, TimeoutError, OSError) as error:
            if tmp_path is not None:
                tmp_path.unlink(missing_ok=True)
            raise ModelUnavailable(
                f"swissBUILDINGS3D tile did not download: {error}"
            ) from error
    return swiss.read_archive(
        zip_path, target=(x, y), radius_m=max(60.0, CLICK_TOLERANCE_M * 8)
    )


def distance_m(ring: list[tuple[float, float]], x: float, y: float) -> float:
    """Distance from a point to a footprint, in the model's own metres.

    Zero inside the ring: a click within a building selects that building, and
    the caller compares the answer with a tolerance. The edge distance alone
    would report a point in the middle of a large building as metres away.
    """
    if _inside(ring, x, y):
        return 0.0
    best = math.inf
    for index in range(len(ring)):
        x1, y1 = ring[index]
        x2, y2 = ring[(index + 1) % len(ring)]
        dx, dy = x2 - x1, y2 - y1
        span = dx * dx + dy * dy
        if span <= 0:
            best = min(best, math.hypot(x - x1, y - y1))
            continue
        t = max(0.0, min(1.0, ((x - x1) * dx + (y - y1) * dy) / span))
        best = min(best, math.hypot(x - (x1 + t * dx), y - (y1 + t * dy)))
    return best


def _inside(ring: list[tuple[float, float]], x: float, y: float) -> bool:
    """Crossing-number test: odd crossings mean the point is inside."""
    inside = False
    for index in range(len(ring)):
        x1, y1 = ring[index]
        x2, y2 = ring[(index + 1) % len(ring)]
        if (y1 > y) != (y2 > y):
            crossing = x1 + (y - y1) * (x2 - x1) / (y2 - y1)
            if x < crossing:
                inside = not inside
    return inside
