"""Synthetic evidence for positive search/adoption cases, never manufacturer data."""

from copy import deepcopy

from conftest import publication_feed

from .conftest import FixtureObject


def with_power_evidence(
    feed: FixtureObject,
    *,
    product_id: int = 4107,
    key: str = "continuous_battery_discharge_ac_power_kw",
    kw: float = 8,
    qualifier: FixtureObject | None = None,
) -> FixtureObject:
    source = deepcopy(feed)
    product = next(p for p in source["products"] if p["id"] == product_id)
    product["figures"][key] = {
        "value": str(kw),
        "unit": "kW",
        "citation": {
            "url": "https://de-linker.com/wp-content/uploads/fixtures/discharge-fixture-only.pdf",
            "page": 1,
        },
        **({"qualifier": qualifier} if qualifier else {}),
    }
    return publication_feed(source, source["compatibility"])
