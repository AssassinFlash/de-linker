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
    faces = []
    for i in range(4):
        j = (i + 1) % 4
        faces.extend([(i, j, j + 4), (i, j + 4, i + 4)])
    mesh = swiss.Tile(vertices, faces, [0] * 8)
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
    for _ in range(2):
        position = {"latitude": lat, "longitude": lon}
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
    vertices: list[tuple[float, float, float]] = [
        (a, b, 8) for r in (10, 6) for a, b in _square(x, y, r)[:4]
    ]
    faces = []
    for i in range(4):
        j = (i + 1) % 4
        faces.extend([(i, j, j + 4), (i, j + 4, i + 4)])
    # A 2 x 2 m shed inside the 12 x 12 m opening is just 2 metres away.
    vertices.extend((a, b, 5) for a, b in _square(x + 3, y, 1)[:4])
    mesh = swiss.Tile(vertices, faces + [(8, 9, 10), (8, 10, 11)], [0] * 8 + [1, 1])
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
