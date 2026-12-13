"""Product loading must stay independent of the HTTP application and assessment."""

import os
import subprocess
import sys
from collections.abc import Iterator
from typing import Any, cast

import pytest

from linker_engine.planning.canonical import Object
from linker_engine.planning.equipment_plant import EquipmentPlant
from linker_engine.planning.product_revisions import plant_products

from .test_equipment import feed as feed
from .test_equipment import plant_inputs


def test_retained_deploy_operator_can_read_new_release() -> None:
    from linker_engine import app, site_services

    assert app.Services is site_services.Services
    assert app.Settings is site_services.Settings
    assert app.SOURCE == site_services.SOURCE


def test_plant_validates_each_device_against_one_catalogue_scan(
    feed: dict[str, Any],
) -> None:
    class Rows(list[dict[str, Any]]):
        scans = 0

        def __iter__(self) -> Iterator[dict[str, Any]]:
            self.scans += 1
            return super().__iter__()

    rows = Rows(feed["products"])
    plant = EquipmentPlant.read(plant_inputs(feed, coordinated=True))
    matched = plant_products(plant, cast(Object, {"products": rows}))
    assert 2409 in matched and 4107 in matched
    assert rows.scans == 1


def test_worker_load_does_not_instantiate_site_http() -> None:
    # A regular test process has already imported the API from conftest.
    subprocess.run(
        [
            sys.executable,
            "-B",
            "-c",
            """
import sys
from linker_engine.planning.product_sources import worker_product_provider
try:
    worker_product_provider()
except RuntimeError as exc:
    assert 'LINKER_ENGINE_FEED' in str(exc)
else:
    raise AssertionError('feed configuration required')
assert 'linker_engine.app' not in sys.modules
assert 'linker_engine.site_http' not in sys.modules
""",
        ],
        env={k: v for k, v in os.environ.items() if not k.startswith("LINKER_ENGINE_")},
        check=True,
    )


def test_selected_equipment_revision_mismatch_is_rejected() -> None:
    from types import SimpleNamespace

    from linker_engine.planning.equipment_inputs import EquipmentSelection
    from linker_engine.planning.errors import ProductEvidenceChanged
    from linker_engine.planning.product_revisions import selection_products

    selection = cast(EquipmentSelection, SimpleNamespace(product_revisions={"1": "v1"}))
    with pytest.raises(ProductEvidenceChanged):
        selection_products(
            selection,
            {"products": [{"canonical_product_id": 1, "product_revision": "v2"}]},
        )
