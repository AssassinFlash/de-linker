"""Read a synthetic 3D BAG page through the actual Dutch model adapter."""

from __future__ import annotations

import io
import json
from typing import Any
from urllib.request import Request

import pytest

from linker_engine.roof import europe


def _feature(*geometry: dict[str, Any]) -> dict[str, Any]:
    return {
        "vertices": [
            [0, 0, 5],
            [8, 0, 5],
            [8, 8, 6],
            [0, 8, 6],
            [0, 0, 0],
            [8, 0, 0],
            [8, 8, 0],
            [0, 8, 0],
        ],
        "CityObjects": {"house": {"type": "BuildingPart", "geometry": geometry}},
    }


def _read(
    monkeypatch: pytest.MonkeyPatch, document: dict[str, Any]
) -> europe.ModelResult | None:
    def request(req: Request, timeout: float) -> io.BytesIO:
        assert req.full_url.startswith(europe.DUTCH_ENDPOINT + "?")
        return io.BytesIO(json.dumps(document).encode())

    monkeypatch.setattr("urllib.request.urlopen", request)
    return europe.read("NL", 52.37, 4.89)


@pytest.mark.parametrize(
    ("size", "metadata", "can_suggest"),
    [
        (1, {}, True),
        (
            1,
            {"links": [{"rel": "next", "href": "https://example.invalid/page2"}]},
            False,
        ),
        (1, {"numberReturned": 1, "numberMatched": 2}, False),
        (1, {"numberReturned": 2, "numberMatched": 2}, False),
        (8, {}, False),
        (8, {"numberReturned": 8}, False),
        (8, {"numberReturned": 8, "numberMatched": 8}, True),
    ],
)
def test_incomplete_search_keeps_the_preview_but_cannot_choose_a_roof(
    monkeypatch: pytest.MonkeyPatch,
    size: int,
    metadata: dict[str, Any],
    can_suggest: bool,
) -> None:
    roof = _feature(
        {"type": "MultiSurface", "lod": "2.2", "boundaries": [[[0, 1, 2, 3]]]}
    )
    neighbours: list[dict[str, Any]] = [{"CityObjects": {}} for _ in range(size - 1)]
    model = _read(monkeypatch, {"features": [roof, *neighbours], **metadata})
    assert model is not None
    assert len(model.buildings) == 1 and model.buildings[0].planes[0].tilt_deg == 7.1
    assert model.can_suggest is can_suggest


@pytest.mark.parametrize(
    "kind",
    ["MultiSurface", "CompositeSurface", "Solid", "MultiSolid", "CompositeSolid"],
)
def test_only_roof_surfaces_survive_nested_cityjson_members(
    monkeypatch: pytest.MonkeyPatch, kind: str
) -> None:
    outer = [[[4, 5, 6, 7]], [[0, 1, 2, 3]], [[7, 6, 5, 4]]]
    codes = [1, 0, 2]
    geometry: dict[str, Any] = {
        "type": kind,
        "lod": "2.2",
        "boundaries": outer,
        "semantics": {
            "surfaces": [
                {"type": "RoofSurface"},
                {"type": "GroundSurface"},
                {"type": "WallSurface"},
            ],
            "values": codes,
        },
    }
    if kind.endswith("Solid"):
        geometry["boundaries"] = [outer, [[[4, 5, 6, 7]]]]
        geometry["semantics"]["values"] = [codes, [0]]
        if kind != "Solid":
            geometry["boundaries"] = [geometry["boundaries"]]
            geometry["semantics"]["values"] = [geometry["semantics"]["values"]]
    model = _read(monkeypatch, {"features": [_feature(geometry)]})
    assert model is not None
    assert [p.tilt_deg for p in model.buildings[0].planes] == [7.1]


@pytest.mark.parametrize("code", [1, None, -1, 7, False, "0"])
def test_a_floor_or_unidentified_face_cannot_be_adopted_as_a_flat_roof(
    monkeypatch: pytest.MonkeyPatch, code: object
) -> None:
    geometry = {
        "type": "MultiSurface",
        "lod": "2.2",
        "boundaries": [[[4, 5, 6, 7]]],
        "semantics": {
            "surfaces": [{"type": "RoofSurface"}, {"type": "GroundSurface"}],
            "values": [code],
        },
    }
    assert _read(monkeypatch, {"features": [_feature(geometry)]}) is None


@pytest.mark.parametrize("labelled", [True, False])
def test_courtyard_and_surrounding_surface_are_excluded_without_hiding_other_roofs(
    monkeypatch: pytest.MonkeyPatch, labelled: bool
) -> None:
    geometry: dict[str, Any] = {
        "type": "MultiSurface",
        "lod": "2.2",
        "boundaries": [[[8, 9, 10, 11], [15, 14, 13, 12]], [[0, 1, 2, 3]]],
    }
    if labelled:
        geometry["semantics"] = {
            "surfaces": [{"type": "RoofSurface"}],
            "values": [0, 0],
        }
    feature = _feature(geometry)
    feature["vertices"].extend(
        [
            [8, 0, 5],
            [18, 0, 5],
            [18, 10, 5],
            [8, 10, 5],
            [11, 3, 5],
            [15, 3, 5],
            [15, 7, 5],
            [11, 7, 5],
        ]
    )
    model = _read(monkeypatch, {"features": [feature]})
    assert model is not None
    assert [p.tilt_deg for p in model.buildings[0].planes] == [7.1]


@pytest.mark.parametrize("bad_index", [-1, 8])
def test_invalid_vertex_cannot_substitute_a_floor_or_hide_a_valid_flat_roof(
    monkeypatch: pytest.MonkeyPatch, bad_index: int
) -> None:
    geometry = {
        "type": "MultiSurface",
        "lod": "2.2",
        "boundaries": [[[0, 1, 2, bad_index]], [[4, 5, 6, 7]]],
        "semantics": {"surfaces": [{"type": "RoofSurface"}], "values": [0, 0]},
    }
    model = _read(monkeypatch, {"features": [_feature(geometry)]})
    assert model is not None
    assert [p.tilt_deg for p in model.buildings[0].planes] == [0.0]
