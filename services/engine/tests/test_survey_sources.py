"""The private outline response identifies its actual, reproducible source."""

from __future__ import annotations

import gzip
import json
from hashlib import sha256
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pyproj import Transformer
from test_place_outline import _headers
from test_place_outline import outline_client as outline_client

from linker_engine import geo
from linker_engine.roof import europe, footprints, lod2, swiss
from linker_engine.roof.citygml import Building, RoofPlane


def _response(
    client: TestClient, country: str, code: str, lat: float, lon: float
) -> dict[str, Any]:
    response = client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": code,
            "country": country,
            "latitude": lat,
            "longitude": lon,
        },
        headers=_headers(),
    )
    assert response.status_code == 200
    result = response.json()
    assert (
        isinstance(result, dict)
        and result["found"]
        and result["country_code"] == country
    )
    return result


def _assert_reference(data: dict[str, Any], url: str) -> None:
    assert data["licence_url"] == url

    # A wire decoder can collapse 12.0 to 12 without changing its physical value.
    def number(text: str) -> float | int:
        val = float(text)
        return int(val) if val.is_integer() else val

    fields = {
        k: data[k]
        for k in (
            "country_code",
            "licence",
            "licence_url",
            "outline",
            "planes",
            "source",
        )
    }
    decoded = json.loads(json.dumps(fields), parse_float=number)
    body = json.dumps(
        decoded,
        sort_keys=True,
        ensure_ascii=False,
        separators=(",", ":"),
        allow_nan=False,
    )
    assert data["reference_sha256"] == sha256(body.encode()).hexdigest()


@pytest.mark.parametrize(
    ("name", "licence", "url"),
    [
        (
            "Microsoft building footprints",
            "CDLA-Permissive 2.0 (Microsoft Building Footprints)",
            "https://github.com/microsoft/GlobalMLBuildingFootprints/blob/main/LICENSE",
        ),
        (
            "OpenStreetMap contributors",
            "ODbL 1.0 (OpenStreetMap)",
            "https://www.openstreetmap.org/copyright",
        ),
        ("OpenStreetMap contributors", "https://invalid.example/terms", None),
        ("Other", "ODbL 1.0 (OpenStreetMap)", None),
    ],
)
def test_footprint_links_require_the_exact_registered_source_and_licence(
    outline_client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    name: str,
    licence: str,
    url: str | None,
) -> None:
    ring = [[16.3738, 48.2082], [16.3740, 48.2082], [16.3740, 48.2084]]
    monkeypatch.setattr(
        footprints,
        "outline_payload",
        lambda *_, **kwargs: dict(
            source=name, licence=licence, outline=ring, planes=[]
        ),
    )
    data = _response(outline_client, "AT", "1010", 48.2082, 16.3738)
    assert data["source"] == name and data["licence"] == licence
    assert data["outline"] == ring and not data["planes"]
    if url is None:
        assert "licence_url" not in data and "reference_sha256" not in data
        return
    _assert_reference(data, url)
    ring[2][1] += 0.0001
    changed = _response(outline_client, "AT", "1010", 48.2082, 16.3738)
    _assert_reference(changed, url)
    assert data["reference_sha256"] != changed["reference_sha256"]


def _ring(x: float, y: float) -> list[tuple[float, float]]:
    return [(x - 5, y - 5), (x + 5, y - 5), (x + 5, y + 5), (x - 5, y + 5)]


def test_german_outline_uses_the_licence_of_the_registered_state(
    outline_client: TestClient,
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    by = "https://www.govdata.de/dl-de/by-2-0"
    cc = "https://creativecommons.org/licenses/by/4.0/"
    zero = "https://www.govdata.de/dl-de/zero-2-0"
    codes = {
        "40213": zero,
        "80538": cc,
        "30159": cc,
        "55116": by,
        "70173": by,
        "01067": by,
        "10115": zero,
        "14467": by,
        "99084": by,
        "19053": by,
        "24103": cc,
        "20095": by,
        "28195": cc,
        "66111": by,
        "39104": by,
        "60311": zero,
    }
    folder = tmp_path / "lod2"
    folder.mkdir(exist_ok=True)
    states = set()
    monkeypatch.setattr(
        lod2, "fetch", lambda *_: pytest.fail("unexpected tile download")
    )
    for code, url in codes.items():
        place = geo.lookup(code, "DE")
        assert place is not None
        tile = lod2.tile_for(place.iso_region, place.latitude, place.longitude)
        states.add(tile.state)
        ring = _ring(*lod2.to_utm(tile.zone, place.latitude, place.longitude))
        with gzip.open(lod2.TileIndex(folder).path(tile), "wt") as stream:
            json.dump(
                {
                    "buildings": [
                        {
                            "footprint": [ring],
                            "planes": [
                                {
                                    "ring": ring,
                                    "tilt": 0.0,
                                    "area": 100.0,
                                    "azimuth": 180.0,
                                }
                            ],
                        }
                    ]
                },
                stream,
            )
        data = _response(outline_client, "DE", code, place.latitude, place.longitude)
        assert data["source"] == f"LoD2 {place.iso_region}"
        assert data["licence"] == tile.licence
        assert "preferred_plane_id" not in data
        _assert_reference(data, url)
    assert states == set(lod2.sources())


@pytest.mark.parametrize(
    ("country", "code"), [("NL", "1012JS"), ("CH", "8001"), ("LI", "9490")]
)
def test_official_reference_binds_the_survey_not_the_selected_marker(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch, country: str, code: str
) -> None:
    url = (
        "https://docs.3dbag.nl/en/copyright/"
        if country == "NL"
        else "https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices"
    )
    place = geo.lookup(code, country)
    assert place is not None
    crs = europe.model_crs(country)
    x, y = Transformer.from_crs("EPSG:4326", crs, always_xy=True).transform(
        place.longitude, place.latitude
    )
    ring = _ring(x, y)

    def read(
        licence: str, azimuth: float = 210.0, delta: float = 0.0
    ) -> dict[str, Any]:
        plane = RoofPlane(ring=ring, tilt_deg=15.0, azimuth_deg=azimuth, area_m2=103.53)
        model = europe.ModelResult(
            country=country,
            buildings=[Building("test", None, [ring], [plane])],
            licence=licence,
            transformer=Transformer.from_crs(crs, "EPSG:4326", always_xy=True),
        )
        monkeypatch.setattr(europe, "read", lambda *_: model)
        return _response(
            outline_client, country, code, place.latitude + delta, place.longitude
        )

    licence = europe.LICENCES[country]
    postal = read(licence)
    marker = read(licence, delta=0.00001)
    other = read(licence, azimuth=211.0)
    for result in (postal, marker, other):
        _assert_reference(result, url)
    assert "preferred_plane_id" not in postal and marker["preferred_plane_id"] == 1
    assert (
        postal["reference_sha256"]
        == marker["reference_sha256"]
        != other["reference_sha256"]
    )
    unknown = read("No registered licence")
    assert "licence_url" not in unknown and "reference_sha256" not in unknown


@pytest.mark.parametrize(("country", "code"), [("CH", "8001"), ("LI", "9490")])
@pytest.mark.parametrize("reverse", [False, True])
@pytest.mark.parametrize(
    ("offset", "expect_suggestion"), [(1, False), (5, False), (6, True)]
)
def test_swiss_recommendation_requires_one_building_at_the_marker(
    outline_client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    country: str,
    code: str,
    reverse: bool,
    offset: int,
    expect_suggestion: bool,
) -> None:
    place = geo.lookup(code, country)
    assert place is not None
    lat, lon = place.latitude + 0.00001, place.longitude
    x, y = Transformer.from_crs("EPSG:4326", "EPSG:2056", always_xy=True).transform(
        lon, lat
    )
    roofs = [(1, 0), (6, offset)]
    vertices: list[tuple[float, float, float]] = []
    faces: list[tuple[int, int, int]] = []
    for rise, east in roofs[::-1] if reverse else roofs:
        n = len(vertices)
        vertices.extend(
            [
                (x - 5 + east, y - 5, 10),
                (x + 5 + east, y - 5, 10),
                (x + 5 + east, y + 5, 10 + rise),
                (x - 5 + east, y + 5, 10 + rise),
            ]
        )
        faces.extend([(n, n + 1, n + 2), (n, n + 2, n + 3)])
    tile = swiss.Tile(vertices, faces, [0, 0, 1, 1])
    monkeypatch.setattr(europe, "_swiss_tile", lambda *_: tile)
    answer = _response(outline_client, country, code, lat, lon)
    assert answer["planes"] and answer["reference_sha256"]
    if expect_suggestion:
        assert answer["preferred_plane_id"] == 1
        assert answer["planes"][0]["tilt_deg"] == 5.7
    else:
        assert "preferred_plane_id" not in answer
