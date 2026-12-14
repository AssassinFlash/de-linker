"""A surveyed opening must survive the fallback chain in both roof APIs."""

from __future__ import annotations

import gzip
import json
from pathlib import Path

import pytest
from conftest import PANEL_SIZE
from fastapi.testclient import TestClient
from pyproj import Transformer
from test_place_outline import _headers
from test_place_outline import outline_client as outline_client

from linker_engine import geo
from linker_engine.roof import europe, footprints, lod2, swiss


def _square(x: float, y: float, radius: float) -> list[tuple[float, float]]:
    return [
        (x - radius, y - radius),
        (x + radius, y - radius),
        (x + radius, y + radius),
        (x - radius, y + radius),
        (x - radius, y - radius),
    ]


def _mesh(
    x: float,
    y: float,
    outer: float,
    inner: float,
    *,
    east: float = 0,
    annex: float = 0,
    shared: bool = False,
) -> swiss.Tile:
    vertices: list[tuple[float, float, float]] = [
        (a, b, 8) for r in (outer, inner) for a, b in _square(x, y, r)[:4]
    ]
    faces = []
    for i in range(4):
        j = (i + 1) % 4
        faces.extend([(i, j, j + 4), (i, j + 4, i + 4)])
    owners = [0] * 8
    if annex:
        vertices.extend(
            (a, b, 8 if shared else 5) for a, b in _square(x + east, y, annex)[:4]
        )
        faces.extend([(8, 9, 10), (8, 10, 11)])
        owners.extend([0 if shared else 1] * 2)
    return swiss.Tile(vertices, faces, owners)


def _survey(
    patch: pytest.MonkeyPatch, country: str, place: geo.Place, lat: float, lon: float
) -> None:
    if country == "AT":
        return
    if country == "DE":
        tile = lod2.tile_for(place.iso_region, lat, lon)
        x, y = lod2.to_utm(tile.zone, lat, lon)

        def positions(radius: int) -> str:
            return " ".join(f"{a} {b} 8" for a, b in _square(x, y, radius))

        def fetch(_tile: lod2.Tile, path: Path) -> None:
            path.write_text(f"""
            <b:Building xmlns:b="http://www.opengis.net/citygml/building/2.0"
             xmlns:g="http://www.opengis.net/gml">
            <b:RoofSurface><g:Polygon>
              <g:exterior><g:LinearRing><g:posList>{positions(5)}</g:posList></g:LinearRing></g:exterior>
              <g:interior><g:LinearRing><g:posList>{positions(2)}</g:posList></g:LinearRing></g:interior>
            </g:Polygon></b:RoofSurface></b:Building>""")

        patch.setattr(lod2, "fetch", fetch)
        return
    x, y = Transformer.from_crs(
        "EPSG:4326", europe.model_crs(country), always_xy=True
    ).transform(lon, lat)
    vertices: list[tuple[float, float, float]] = [
        (a, b, 8) for r in (5, 2) for a, b in _square(x, y, r)[:4]
    ]
    if country == "NL":
        geometry = {
            "type": "MultiSurface",
            "lod": "2.2",
            "boundaries": [[[0, 1, 2, 3], [7, 6, 5, 4]]],
        }
        feature = {
            "vertices": vertices,
            "CityObjects": {"house": {"geometry": [geometry]}},
        }
        patch.setattr(europe, "_fetch_dutch", lambda *a, **kw: {"features": [feature]})
        return
    mesh = _mesh(x, y, 5, 2)
    patch.setattr(europe, "_swiss_tile", lambda *_: mesh)


@pytest.mark.parametrize(
    ("country", "code"),
    [("AT", "1010"), ("DE", "80538"), ("NL", "1012JS"), ("CH", "8001"), ("LI", "9490")],
)
def test_a_known_courtyard_cannot_be_filled_from_a_weaker_source(
    country: str,
    code: str,
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    outline_client: TestClient,
    client: TestClient,
) -> None:
    place = geo.lookup(code, country)
    assert place is not None
    lat, lon = place.latitude + 0.00001, place.longitude
    _survey(monkeypatch, country, place, lat, lon)
    outer = _square(lon, lat, 0.000065)
    holes = [_square(lon, lat, 0.00002)] if country == "AT" else []
    part = tmp_path / "archive.gz"
    geometry = {"type": "Polygon", "coordinates": [outer, *holes]}
    part.write_bytes(gzip.compress(json.dumps({"geometry": geometry}).encode()))
    monkeypatch.setattr(footprints, "part_url", lambda *_: "fixture")
    monkeypatch.setattr(footprints, "_archive_path", lambda *_: part)
    monkeypatch.setattr(footprints, "download", lambda *_: part.read_bytes())
    calls = []

    def osm(*args: object, **kwargs: object) -> list[tuple[float, float]]:
        calls.append("OSM")
        return outer

    monkeypatch.setattr(footprints, "_overpass_outline", osm)
    for east in (0.0, 0.00009, 0.0):
        # The second click is outside the measured roof, but the nearby
        # substitute still paints the courtyard as a usable surface.
        calls.clear()
        position = {"latitude": lat, "longitude": lon + east}
        response = outline_client.post(
            "/places/outline",
            headers=_headers(),
            json={"schema_version": 1, "country": country, "query": code, **position},
        )
        assert response.status_code == 200
        assert response.json() == {
            "schema_version": 1,
            "found": False,
            "country_code": country,
        }
        if not east:
            assert not calls
        legacy = client.post(
            "/roof/outline",
            json={
                "plz": code,
                "country": country,
                "module": PANEL_SIZE.model_dump(),
                "location": position,
            },
        )
        assert legacy.status_code == 200
        assert not legacy.json()["found"] and legacy.json()["modules"] == 0


def test_footprint_opening_blocks_only_its_own_part(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    archive = tmp_path / "part.gz"
    outer, inner = _square(16, 48, 0.00007), _square(16, 48, 0.00002)
    annex = _square(16.00011, 48, 0.00003)
    archive.write_bytes(
        gzip.compress(
            json.dumps(
                {
                    "geometry": {
                        "type": "MultiPolygon",
                        "coordinates": [[outer, inner], [annex]],
                    }
                }
            ).encode()
        )
    )
    monkeypatch.setattr(footprints, "part_url", lambda *_: "fixture")
    monkeypatch.setattr(footprints, "_archive_path", lambda *_: archive)
    monkeypatch.setattr(
        footprints, "_overpass_outline", lambda *a, **kw: _square(17, 48, 0.00007)
    )
    assert footprints.outline_payload("AT", 48, 16.00005) is None
    answer = footprints.outline_payload("AT", 48, 16.00011)
    assert answer and answer["source"] == "Microsoft building footprints"
    fallback = footprints.outline_payload("AT", 48, 17)
    assert fallback and fallback["source"] == "OpenStreetMap contributors"


def test_inside_a_swiss_courtyard_the_nearest_triangle_can_belong_to_an_annex(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    place = geo.lookup("8001", "CH")
    assert place is not None
    lat, lon = place.latitude + 0.00001, place.longitude
    x, y = Transformer.from_crs("EPSG:4326", "EPSG:2056", always_xy=True).transform(
        lon, lat
    )
    # A 2 x 2 m shed inside the 12 x 12 m opening is just 2 metres away.
    mesh = _mesh(x, y, 10, 6, east=3, annex=1)
    monkeypatch.setattr(europe, "_swiss_tile", lambda *_: mesh)
    monkeypatch.setattr(
        footprints, "part_url", lambda *_: pytest.fail("known courtyard")
    )
    to_wgs = Transformer.from_crs("EPSG:2056", "EPSG:4326", always_xy=True)
    for east, expected in [(0, False), (3, True), (0, False)]:
        lng, latitude = to_wgs.transform(x + east, y)
        response = outline_client.post(
            "/places/outline",
            headers=_headers(),
            json={
                "schema_version": 1,
                "country": "CH",
                "query": "8001",
                "latitude": latitude,
                "longitude": lng,
            },
        )
        assert response.status_code == 200 and response.json()["found"] is expected


@pytest.mark.parametrize(("country", "code"), [("CH", "8001"), ("LI", "9490")])
@pytest.mark.parametrize("annex", [2.0, 0.25])
def test_multipart_owner_preserves_a_void_even_if_the_roof_is_too_large(
    country: str,
    code: str,
    annex: float,
    monkeypatch: pytest.MonkeyPatch,
    outline_client: TestClient,
    client: TestClient,
) -> None:
    place = geo.lookup(code, country)
    assert place is not None
    lat, lon = place.latitude + 0.00001, place.longitude
    x, y = europe.to_model(country).transform(lon, lat)
    shape = _mesh(x, y, 30, 3, east=36, annex=annex, shared=True)
    monkeypatch.setattr(europe, "_swiss_tile", lambda *_: shape)
    monkeypatch.setattr(footprints, "part_url", lambda *_: pytest.fail("known opening"))
    to_wgs = Transformer.from_crs("EPSG:2056", "EPSG:4326", always_xy=True)
    for east in [0, 36, 0] if annex == 2 else [0]:
        lng, latitude = to_wgs.transform(x + east, y)
        position = {"latitude": latitude, "longitude": lng}
        response = outline_client.post(
            "/places/outline",
            headers=_headers(),
            json={"schema_version": 1, "country": country, "query": code, **position},
        )
        assert response.status_code == 200 and response.json()["found"] is bool(east)
        if east:
            assert response.json()["planes"][0]["area_m2"] == 16
            assert len(response.json()["outline"]) <= 5
            assert min(p[0] for p in response.json()["outline"]) > lon
        legacy = client.post(
            "/roof/outline",
            json={
                "plz": code,
                "country": country,
                "module": PANEL_SIZE.model_dump(),
                "location": position,
            },
        )
        assert legacy.status_code == 200 and legacy.json()["found"] is bool(east)


@pytest.mark.parametrize("reverse", [True, False])
def test_an_overlapping_solid_record_cannot_win_by_order(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, reverse: bool
) -> None:
    outer, inner = _square(16, 48, 0.00007), _square(16, 48, 0.00002)
    partial = _square(16.00005, 48, 0.00005)
    annex = _square(16.00012, 48, 0.00001)
    records = [[outer, inner], [partial], [annex]]
    if reverse:
        records.reverse()
    archive = tmp_path / "part.gz"
    archive.write_bytes(
        gzip.compress(
            b"\n".join(
                json.dumps(
                    {"geometry": {"type": "Polygon", "coordinates": rings}}
                ).encode()
                for rings in records
            )
        )
    )
    monkeypatch.setattr(footprints, "part_url", lambda *_: "fixture")
    monkeypatch.setattr(footprints, "_archive_path", lambda *_: archive)
    monkeypatch.setattr(footprints, "_overpass_outline", lambda *a, **kw: None)
    result = footprints.outline_payload("AT", 48, 16.00009)
    assert result and min(v[0] for v in result["outline"]) > 16.0001


@pytest.mark.parametrize("rounding", [True, False])
def test_a_clear_source_must_stay_clear_after_simplification_and_export(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, rounding: bool
) -> None:
    # Model submitted from a courtyard with sub-metre precision. The raw
    # setback clears it, but smoothing the corner or rounding fills it.
    if rounding:
        ring = _square(16.00002004, 48, 0.00001)
        excluded = _square(16.00001002, 48, 0.00000001)
    else:
        offsets = [(0, 0), (3, 0), (3, -20), (30, -20), (30, 20), (0, 20), (0, 0)]
        ring = [(16 + x * 1e-6, 48 + y * 1e-6) for x, y in offsets]
        excluded = _square(16.000002, 47.999995, 0.0000003)
    archive = tmp_path / "part.gz"
    archive.write_bytes(
        gzip.compress(
            json.dumps(
                {"geometry": {"type": "Polygon", "coordinates": [ring]}}
            ).encode()
        )
    )
    monkeypatch.setattr(footprints, "part_url", lambda *_: "fixture")
    monkeypatch.setattr(footprints, "_archive_path", lambda *_: archive)
    monkeypatch.setattr(footprints, "_overpass_outline", lambda *a, **kw: None)
    assert footprints.outline_payload("AT", 48, 16.00002, excluded=(excluded,)) is None
    assert footprints.outline_payload("AT", 48, 16.00002) is not None


def test_a_small_swiss_outbuilding_cannot_clear_the_main_buildings_opening(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    place = geo.lookup("8001", "CH")
    assert place is not None
    lat, lon = place.latitude + 0.00001, place.longitude
    x, y = europe.to_model("CH").transform(lon, lat)
    mesh = _mesh(x, y, 5, 2, east=7, annex=0.25)
    monkeypatch.setattr(europe, "_swiss_tile", lambda *_: mesh)
    archive = tmp_path / "part.gz"
    ring = _square(lon, lat, 0.000055)
    archive.write_bytes(
        gzip.compress(
            json.dumps(
                {"geometry": {"type": "Polygon", "coordinates": [ring]}}
            ).encode()
        )
    )
    monkeypatch.setattr(footprints, "part_url", lambda *_: "fixture")
    monkeypatch.setattr(footprints, "_archive_path", lambda *_: archive)
    monkeypatch.setattr(footprints, "_overpass_outline", lambda *a, **kw: None)
    lng, latitude = Transformer.from_crs(
        "EPSG:2056", "EPSG:4326", always_xy=True
    ).transform(x + 7, y)
    response = outline_client.post(
        "/places/outline",
        headers=_headers(),
        json={
            "schema_version": 1,
            "country": "CH",
            "query": "8001",
            "latitude": latitude,
            "longitude": lng,
        },
    )
    assert response.status_code == 200 and not response.json()["found"]
