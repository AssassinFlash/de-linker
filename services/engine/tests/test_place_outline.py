"""Tests for /places/outline returning 3D planes (DE/NL/CH/LI) and 2D fallback."""

from __future__ import annotations

import gzip
import json
from collections.abc import Iterator
from pathlib import Path

import pytest
from conftest import TRIFTSTRASSE_5, munich_tile
from fastapi.testclient import TestClient
from pyproj import Transformer

from linker_engine.planning.energy_kernel import EnergyKernel
from linker_engine.planning.energy_service import EnergyService
from linker_engine.planning.http_app import HttpLimits, create_private_app
from linker_engine.planning.numerical_tolerance import Tolerance
from linker_engine.planning.records import Actor
from linker_engine.planning.workspace import Workspace
from linker_engine.roof import europe, lod2
from linker_engine.roof.citygml import Building, RoofPlane

TOKEN = "synthetic-outline-token"
USER = Actor("user", "wordpress:17")


def _headers() -> dict[str, str]:
    return {
        "X-Linker-Service-Token": TOKEN,
        "X-Linker-Planner-Principal-Kind": USER.kind,
        "X-Linker-Planner-Principal-Subject": USER.subject,
    }


@pytest.fixture
def outline_client(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> Iterator[TestClient]:
    monkeypatch.setenv("LINKER_ENGINE_CACHE", str(tmp_path))
    workspace = Workspace(tmp_path / "private")
    kernel = EnergyKernel(workspace, Tolerance(1e-7, 1e-7, 1e-9), max_intervals=100)
    service = EnergyService(workspace, kernel, max_attempts=1)
    app = create_private_app(
        workspace,
        service,
        credential=lambda: TOKEN,
        limits=HttpLimits(100_000, 10_000, 2, 16),
    )
    with TestClient(app, raise_server_exceptions=False) as client:
        yield client


def test_place_outline_returns_german_lod2_planes(
    outline_client: TestClient, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    tile = lod2.tile_for("DE-BY", *TRIFTSTRASSE_5)
    lod2_dir = tmp_path / "lod2"
    lod2_dir.mkdir(parents=True, exist_ok=True)
    # Pre-populate the exact TileIndex cache file so no network fetch occurs.
    lod2.TileIndex(lod2_dir, munich_tile).load(tile)

    response = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "80538",
            "country": "DE",
            "latitude": TRIFTSTRASSE_5[0],
            "longitude": TRIFTSTRASSE_5[1],
        },
        headers=_headers(),
    )
    assert response.status_code == 200
    body = response.json()
    assert body["found"] is True
    assert body["country_code"] == "DE"
    assert body["source"] == "LoD2 DE-BY"
    assert len(body["outline"]) >= 3
    assert len(body["planes"]) >= 2
    for plane in body["planes"]:
        assert 0.0 <= plane["tilt_deg"] < 90.0
        assert 1.0 <= plane["area_m2"] <= 3000.0
        assert len(plane["polygon"]) >= 3


def test_place_outline_returns_3d_planes_for_nl_and_falls_back_to_footprints(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    # 1. NL 3D BAG returns planes
    to_rd = Transformer.from_crs("EPSG:4326", "EPSG:7415", always_xy=True)
    to_wgs84 = Transformer.from_crs("EPSG:7415", "EPSG:4326", always_xy=True)
    lat, lon = 52.3702, 4.8952
    rx, ry = to_rd.transform(lon, lat)
    square = [
        (rx - 5.0, ry - 5.0),
        (rx + 5.0, ry - 5.0),
        (rx + 5.0, ry + 5.0),
        (rx - 5.0, ry + 5.0),
    ]
    model = europe.ModelResult(
        country="NL",
        buildings=[
            Building(
                id="NL.IMBAG.Pand.test",
                address=None,
                footprint=[square],
                planes=[
                    RoofPlane(
                        ring=square, tilt_deg=35.0, azimuth_deg=180.0, area_m2=122.0
                    )
                ],
            )
        ],
        licence=europe.LICENCES["NL"],
        transformer=to_wgs84,
    )
    monkeypatch.setattr(europe, "read", lambda c, la, lo: model if c == "NL" else None)

    nl_res = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "1012JS",
            "country": "NL",
            "latitude": lat,
            "longitude": lon,
        },
        headers=_headers(),
    )
    assert nl_res.status_code == 200
    nl_body = nl_res.json()
    assert nl_body["found"] is True
    assert nl_body["source"] == "NL 3D model"
    assert len(nl_body["planes"]) == 1
    assert nl_body["preferred_plane_id"] == 1
    assert nl_body["planes"][0]["tilt_deg"] == 35.0
    assert nl_body["planes"][0]["azimuth_deg"] == 180.0

    # 2. Fallback to footprints when 3D model is unavailable (e.g. AT)
    monkeypatch.setattr(
        "linker_engine.roof.footprints.outline_payload",
        lambda c, la, lo, **kwargs: {
            "outline": [[16.3738, 48.2082], [16.3740, 48.2082], [16.3740, 48.2084]],
            "source": "Microsoft building footprints",
            "licence": "CDLA-Permissive 2.0 (Microsoft Building Footprints)",
            "planes": [],
        },
    )
    at_res = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "1010",
            "country": "AT",
            "latitude": 48.2082,
            "longitude": 16.3738,
        },
        headers=_headers(),
    )
    assert at_res.status_code == 200
    at_body = at_res.json()
    assert at_body["found"] is True
    assert at_body["source"] == "Microsoft building footprints"
    assert at_body["planes"] == []
    assert "preferred_plane_id" not in at_body


def test_place_outline_hits_ch_3d_model_at_postcode_centroid_distance(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    to_lv95 = Transformer.from_crs("EPSG:4326", "EPSG:2056", always_xy=True)
    to_wgs84 = Transformer.from_crs("EPSG:2056", "EPSG:4326", always_xy=True)
    lat, lon = 47.3723, 8.5425
    cx, cy = to_lv95.transform(lon, lat)
    # Place building ~20 m east of the postcode centroid (matches real CH 8001 offset).
    ring = [
        (cx + 20.0, cy - 5.0),
        (cx + 30.0, cy - 5.0),
        (cx + 30.0, cy + 5.0),
        (cx + 20.0, cy + 5.0),
    ]
    model = europe.ModelResult(
        country="CH",
        buildings=[
            Building(
                id="CH 2683-1247",
                address=None,
                footprint=[ring],
                planes=[
                    RoofPlane(
                        ring=ring, tilt_deg=28.0, azimuth_deg=180.0, area_m2=113.0
                    )
                ],
            )
        ],
        licence=europe.LICENCES["CH"],
        transformer=to_wgs84,
    )
    monkeypatch.setattr(europe, "read", lambda c, la, lo: model if c == "CH" else None)

    ch_res = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "8001 Zürich",
            "country": "CH",
            "latitude": lat,
            "longitude": lon,
        },
        headers=_headers(),
    )
    assert ch_res.status_code == 200
    ch_body = ch_res.json()
    assert ch_body["found"] is True
    assert ch_body["source"] == "CH 3D model"
    assert len(ch_body["planes"]) == 1
    assert ch_body["planes"][0]["tilt_deg"] == 28.0
    assert ch_body["planes"][0]["area_m2"] == 113.0
    assert "preferred_plane_id" not in ch_body


@pytest.mark.parametrize("country", ["DE", "NL"])
@pytest.mark.parametrize("with_ground", [True, False])
@pytest.mark.parametrize("small_roof", [False, True])
def test_selected_building_part_supplies_the_outline(
    outline_client: TestClient,
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    country: str,
    with_ground: bool,
    small_roof: bool,
) -> None:
    """The marker is on the second part. Neither its neighbour nor a gap is a usable roof."""
    if country == "DE":
        lat, lon = TRIFTSTRASSE_5
        tile = lod2.tile_for("DE-BY", lat, lon)
        x, y = lod2.to_utm(tile.zone, lat, lon)
    else:
        lat, lon = 52.3702, 4.8952
        x, y = Transformer.from_crs("EPSG:4326", "EPSG:7415", always_xy=True).transform(
            lon, lat
        )

    def square(offset: int) -> list[tuple[float, float]]:
        return [
            (x + offset + dx, y + dy) for dx, dy in ((-5, -5), (5, -5), (5, 5), (-5, 5))
        ]

    # A sub-square-metre surface can be present in the official model, but is
    # too small to return. It cannot select a main roof 100 m from the marker.
    tiny = [
        (x + dx, y + dy)
        for dx, dy in ((-0.5, -0.4), (0.5, -0.4), (0.5, 0.4), (-0.5, 0.4))
    ]
    ground = [square(-100 if small_roof else -40), square(0)]
    near = square(16)
    first = [(ground[0], 100.0), (tiny, 0.8) if small_roof else (ground[1], 100.0)]
    buildings = [(ground, first, 26), ([near], [(near, 100.0)], 39)]
    if country == "DE":
        folder = tmp_path / "lod2"
        folder.mkdir(exist_ok=True)
        with gzip.open(lod2.TileIndex(folder).path(tile), "wt") as stream:
            json.dump(
                {
                    "buildings": [
                        {
                            "footprint": rings if with_ground else [],
                            "planes": [
                                {
                                    "ring": part,
                                    "area": area,
                                    "azimuth": 180,
                                    "tilt": angle,
                                }
                                for part, area in planes
                            ],
                        }
                        for rings, planes, angle in buildings
                    ]
                },
                stream,
            )
    else:
        model = europe.ModelResult(
            country=country,
            buildings=[
                Building(
                    id=str(angle),
                    address=None,
                    footprint=rings if with_ground else [],
                    planes=[
                        RoofPlane(
                            ring=part, area_m2=area, azimuth_deg=180, tilt_deg=angle
                        )
                        for part, area in planes
                    ],
                )
                for rings, planes, angle in buildings
            ],
            licence=europe.LICENCES[country],
            transformer=Transformer.from_crs("EPSG:7415", "EPSG:4326", always_xy=True),
        )
        monkeypatch.setattr(europe, "read", lambda c, la, lo: model)

    response = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "80538" if country == "DE" else "1012JS",
            "country": country,
            "latitude": lat,
            "longitude": lon,
        },
        headers=_headers(),
    )
    assert response.status_code == 200
    reply = response.json()
    expected_tilt = 39 if small_roof and not with_ground else 26
    assert reply["planes"][0]["tilt_deg"] == expected_tilt
    assert len(reply["planes"]) == (1 if small_roof else 2)
    if not (with_ground and small_roof):
        assert sorted(reply["outline"]) == sorted(reply["planes"][-1]["polygon"])
    if small_roof:
        assert "preferred_plane_id" not in reply
    else:
        assert [row["id"] for row in reply["planes"]] == [1, 2]
        assert reply["preferred_plane_id"] == 2


@pytest.mark.parametrize("reason", ["postcode", "overlap", "edge", "other_part"])
def test_outline_does_not_treat_ambiguous_coordinates_as_a_roof_choice(
    outline_client: TestClient, monkeypatch: pytest.MonkeyPatch, reason: str
) -> None:
    request = {"schema_version": 1, "query": "1012JS", "country": "NL"}
    lookup = outline_client.post("/places/lookup", json=request, headers=_headers())
    assert lookup.status_code == 200
    location = lookup.json()
    lat, lon = (
        (location["latitude"], location["longitude"])
        if reason == "postcode"
        else (52.3702, 4.8952)
    )
    x, y = Transformer.from_crs("EPSG:4326", "EPSG:7415", always_xy=True).transform(
        lon, lat
    )

    def ring(start: float, end: float) -> list[tuple[float, float]]:
        return [
            (x + start, y - 5),
            (x + end, y - 5),
            (x + end, y + 5),
            (x + start, y + 5),
        ]

    ground = ring(-10, 10)
    cases = {
        "postcode": [ring(-5, 5)],
        "overlap": [ring(-4, 4), ring(-2, 8)],
        "edge": [ring(-10, 0), ring(0, 10)],
        "other_part": [ring(-2, 12)],
    }
    planes = [
        RoofPlane(
            ring=part, tilt_deg=0, azimuth_deg=0, area_m2=(part[1][0] - part[0][0]) * 10
        )
        for part in cases[reason]
    ]
    model = europe.ModelResult(
        country="NL",
        buildings=[Building(id="A", address=None, footprint=[ground], planes=planes)],
        licence=europe.LICENCES["NL"],
        transformer=Transformer.from_crs("EPSG:7415", "EPSG:4326", always_xy=True),
    )
    monkeypatch.setattr(europe, "read", lambda c, la, lo: model)
    response = outline_client.post(
        "/places/outline",
        json={**request, "latitude": lat, "longitude": lon},
        headers=_headers(),
    )
    assert response.status_code == 200
    payload = response.json()
    assert payload["found"] and len(payload["planes"]) == len(planes)
    assert "preferred_plane_id" not in payload


@pytest.mark.parametrize(
    "scope", ["buildings", "without_ground", "parts", "roof_edges"]
)
@pytest.mark.parametrize("touch", [False, True])
@pytest.mark.parametrize("reverse", [False, True])
def test_competing_surfaces_leave_the_outline_for_manual_review(
    outline_client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    scope: str,
    touch: bool,
    reverse: bool,
) -> None:
    lat, lon = 52.3702, 4.8952
    x, y = Transformer.from_crs("EPSG:4326", "EPSG:7415", always_xy=True).transform(
        lon, lat
    )

    def ring(start: float, end: float) -> list[tuple[float, float]]:
        return [
            (x + start, y - 5),
            (x + end, y - 5),
            (x + end, y + 5),
            (x + start, y + 5),
        ]

    ground = [ring(-9, 7), ring(0 if touch else -4, 10)]
    planes = [
        RoofPlane(ring(-6, 4), 12, 180, 102),
        RoofPlane(ring(0 if touch else -1, 9), 37, 180, 125),
    ]
    if reverse:
        ground.reverse()
        planes.reverse()
    if scope == "parts":
        buildings = [
            Building("parts", None, ground, [RoofPlane(ring(-3, 3), 12, 180, 61)])
        ]
    elif scope == "roof_edges":
        buildings = [Building("building", None, [ring(-10, 10)], planes)]
    else:
        buildings = [
            Building(str(i), None, [part] if scope == "buildings" else [], [plane])
            for i, (part, plane) in enumerate(zip(ground, planes, strict=True))
        ]
    model = europe.ModelResult(
        country="NL",
        buildings=buildings,
        licence=europe.LICENCES["NL"],
        transformer=Transformer.from_crs("EPSG:7415", "EPSG:4326", always_xy=True),
    )
    monkeypatch.setattr(europe, "read", lambda c, la, lo: model)
    response = outline_client.post(
        "/places/outline",
        json={
            "schema_version": 1,
            "query": "1012JS",
            "country": "NL",
            "latitude": lat,
            "longitude": lon,
        },
        headers=_headers(),
    )
    assert response.status_code == 200
    data = response.json()
    assert data["found"] and len(data["outline"]) >= 3 and data["planes"]
    assert "preferred_plane_id" not in data
