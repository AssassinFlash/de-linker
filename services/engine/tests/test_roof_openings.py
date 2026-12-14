"""A single editable boundary cannot represent a courtyard."""

import gzip
import io
import json
from pathlib import Path

import pytest

from linker_engine.roof import footprints, lod2, swiss


def _building() -> bytes:
    return b"""
<b:Building xmlns:b="http://www.opengis.net/citygml/building/2.0"
 xmlns:gml="http://www.opengis.net/gml">
 <b:RoofSurface>
  <gml:Polygon>
   <gml:exterior><gml:LinearRing><gml:posList>
    0 0 8 10 0 8 10 10 8 0 10 8 0 0 8
   </gml:posList></gml:LinearRing></gml:exterior>
   <gml:interior><gml:LinearRing><gml:posList>
    3 3 8 3 7 8 7 7 8 7 3 8 3 3 8
   </gml:posList></gml:LinearRing></gml:interior>
  </gml:Polygon>
  <gml:Polygon><gml:exterior><gml:LinearRing><gml:posList>
    20 0 8 25 0 8 25 5 8 20 5 8 20 0 8
  </gml:posList></gml:LinearRing></gml:exterior></gml:Polygon>
 </b:RoofSurface>
</b:Building>
"""


def test_the_solid_annex_is_kept_without_filling_or_roofing_the_courtyard() -> None:
    index = lod2.build_index(io.BytesIO(_building()))
    assert [p["area"] for p in index["buildings"][0]["planes"]] == [25]


@pytest.mark.parametrize("version", ["", ".v2"])
def test_an_old_flattened_index_cannot_reinstate_the_hole(
    tmp_path: Path, version: str
) -> None:
    tile = lod2.tile_for("DE-BY", 48.140278, 11.588411)
    old = tmp_path / f"{tile.key}{version}.index.json.gz"
    with gzip.open(old, "wt") as f:
        json.dump({"buildings": [{"planes": [{"area": 100}, {"area": 16}]}]}, f)
    prior = old.read_bytes()
    calls = []

    def fetch(request: lod2.Tile, path: Path) -> None:
        calls.append(request.key)
        path.write_bytes(_building())

    cache = lod2.TileIndex(tmp_path, fetch)
    for _ in range(2):
        assert [p["area"] for p in cache.load(tile)["buildings"][0]["planes"]] == [25]
    assert old.read_bytes() == prior
    assert calls == [tile.key]


def test_swiss_mesh_must_never_return_an_exterior_which_fills_a_void() -> None:
    points: list[tuple[float, float, float]] = [
        (0, 0, 8),
        (10, 0, 8),
        (10, 10, 8),
        (0, 10, 8),
        (3, 3, 8),
        (7, 3, 8),
        (7, 7, 8),
        (3, 7, 8),
    ]
    faces = []
    for i in range(4):
        j = (i + 1) % 4
        faces.extend([(i, j, j + 4), (i, j + 4, i + 4)])
    tile = swiss.Tile(points, faces, [0] * 8)
    found = tile.nearest(5, 1, 4)
    assert found is not None and not found.surfaces


@pytest.mark.parametrize("multi", [True, False])
def test_two_dimensional_openings_cannot_be_flattened_either(multi: bool) -> None:
    outer = [[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]
    inner = [[3, 3], [3, 7], [7, 7], [7, 3], [3, 3]]
    other = [[20, 0], [25, 0], [25, 5], [20, 5], [20, 0]]
    coordinates = [[outer, inner], [other]] if multi else [outer, inner]
    item = {
        "geometry": {
            "type": "MultiPolygon" if multi else "Polygon",
            "coordinates": coordinates,
        }
    }
    archive = gzip.compress(json.dumps(item).encode())
    assert footprints.outlines(archive, 1, 1) == []
    assert footprints.outlines(archive, 1, 21) == (
        [[(x, y) for x, y in other]] if multi else []
    )
