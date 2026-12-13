"""Power ceilings can rule out an installation but cannot prove continuous output."""

from copy import deepcopy

import pytest

from linker_engine.planning.equipment_assessment import assess_equipment
from linker_engine.planning.equipment_candidate_store import EquipmentCandidateStore
from linker_engine.planning.equipment_search import search_equipment
from linker_engine.planning.equipment_search_limits import EquipmentSearchLimits
from linker_engine.planning.plant_assessment import assess_plant
from linker_engine.planning.report_model import build_report
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .discharge_fixture import with_power_evidence
from .test_equipment import feed as feed
from .test_equipment import inputs, plant_inputs
from .test_report_review import frozen


def _selection(feed: FixtureObject, requested: int) -> FixtureObject:
    values = inputs(feed, 3)
    selection = values["equipment_selection"]
    selection["required_discharge_ac_kw"] = requested
    assessment = assess_equipment(
        values, {"products": feed["products"], "compatibility": feed["compatibility"]}
    )
    return {"selection": selection, "assessment": json_object(assessment)}


@pytest.mark.parametrize(
    ("requested", "expected"), [(5, "unresolved"), (10, "unresolved"), (12, "violated")]
)
def test_rated_ac_is_a_necessary_ceiling_only(
    feed: FixtureObject, requested: int, expected: str
) -> None:
    assessment = _selection(feed, requested)["assessment"]
    checks = {check["id"]: check for check in assessment["checks"]}
    output = checks["continuous_battery_ac_output"]
    assert output["actual"] == 10 and output["required"] == requested
    assert [f["source"]["figure_key"] for f in output["facts"]] == [
        "ac_output_kw_nominal"
    ]
    assert output["status"] == expected
    assert checks["battery_discharge_path"]["status"] == "unresolved"
    assert assessment["overall_status"] == expected


@pytest.mark.parametrize(
    ("locale", "title", "status"),
    [
        ("en", "Continuous AC discharge power", "Requirements not met"),
        ("de", "AC-Dauerleistung bei Entladung", "Anforderungen nicht erfüllt"),
    ],
)
def test_discharge_shortfall_displays_the_upper_bound_in_both_views(
    feed: FixtureObject, locale: str, title: str, status: str
) -> None:
    selection = _selection(feed, 12)
    source = frozen(
        locale, equipment=selection["assessment"], energy_equipment=selection
    )
    original = deepcopy(source)
    report = build_report(source)
    main = next(s for s in report.sections if s.title == title)
    assert [r.value for r in main.rows[:3]] == [status, "≤ 10 kW", "12 kW"]
    assert any(r.href and r.value == "10000 W" for r in main.rows)
    linked = next(s for s in report.sections if s.id == "energy-equipment")
    assert linked.table
    assert next(r for r in linked.table.rows if r[0] == title) == [
        title,
        status,
        "≤ 10 kW",
        "12 kW",
    ]
    assert source == original


@pytest.mark.parametrize(
    ("requested", "expected"), [(5, "satisfied"), (8, "satisfied"), (9, "violated")]
)
def test_continuous_ac_limit_has_its_own_evidence(
    feed: FixtureObject, requested: int, expected: str
) -> None:
    assessment = _selection(with_power_evidence(feed), requested)["assessment"]
    checks = {check["id"]: check for check in assessment["checks"]}
    output = checks["continuous_battery_ac_output"]
    assert output["actual"] == 8 and output["required"] == requested
    assert output["status"] == expected
    assert checks["battery_discharge_path"]["status"] == "satisfied"
    assert assessment["overall_status"] == expected
    fact = output["facts"][0]
    assert fact["source"]["figure_key"] == "continuous_battery_discharge_ac_power_kw"
    assert fact["source"]["url"].endswith("discharge-fixture-only.pdf")


@pytest.mark.parametrize("dc_only", [True, False])
def test_stricter_dc_ceiling_or_maximum_cannot_prove_continuous_output(
    feed: FixtureObject, dc_only: bool
) -> None:
    source = (
        with_power_evidence(
            with_power_evidence(feed),
            product_id=2090,
            key="system_rated_dc_power_kw",
            kw=6,
        )
        if dc_only
        else with_power_evidence(feed, key="max_battery_discharge_power_kw", kw=6)
    )
    for requested, expected in [(5, "unresolved"), (7, "violated")]:
        assessment = _selection(source, requested)["assessment"]
        checks = {check["id"]: check for check in assessment["checks"]}
        output = checks["continuous_battery_ac_output"]
        assert output["actual"] == 6 and output["status"] == expected
        assert checks["battery_discharge_path"]["status"] == "unresolved"
        report = build_report(frozen("en", equipment=assessment))
        main = next(
            s for s in report.sections if s.title == "Continuous AC discharge power"
        )
        assert main.rows[1].value == "≤ 6 kW"


def test_uninterpreted_continuous_condition_stays_open(feed: FixtureObject) -> None:
    source = with_power_evidence(
        feed, qualifier={"unknown_condition": "one specific model"}
    )
    assessment = _selection(source, 5)["assessment"]
    checks = {check["id"]: check for check in assessment["checks"]}
    output = checks["continuous_battery_ac_output"]
    assert output["status"] == "unresolved" and output["actual"] is None
    assert output["facts"][0]["status"] == "conditional"
    assert checks["battery_discharge_path"]["status"] == "unresolved"


def test_search_retains_unproven_candidates_without_qualifying_them(
    feed: FixtureObject, workspace: Workspace
) -> None:
    demand: FixtureObject = {
        "brief": {"system_scope": "new_pv_storage"},
        "equipment_requirements": {
            "schema_version": 1,
            "grid_phase": 3,
            "operating_mode": "grid_connected",
            "pv_dc_kw": 10,
            "required_usable_kwh": 15,
            "required_discharge_ac_kw": 5,
        },
    }
    for data, qualified, expected in [
        (feed, 0, "unresolved"),
        (with_power_evidence(feed), 2, "satisfied"),
    ]:
        basis: FixtureObject = {
            "products": [p for p in data["products"] if p["id"] in {4107, 2090, 2092}],
            "compatibility": data["compatibility"],
        }
        result = json_object(
            search_equipment(
                demand,
                basis,
                EquipmentSearchLimits(work_budget=100),
                EquipmentCandidateStore(workspace),
                lambda: None,
            )
        )
        assert result["qualified_count"] == qualified
        assert {
            row["selection"]["modules_per_stack"]: row["status"]
            for row in result["candidates"]
        } == {2: "unresolved", 3: "violated", 4: expected, 5: expected}
        assert result["completion"] == "exhausted_supported_domain"


@pytest.mark.parametrize("requested", [5, 12])
def test_reopening_a_legacy_nominal_approval_preserves_its_source(
    feed: FixtureObject, requested: int
) -> None:
    assessment = _selection(feed, requested)["assessment"]
    checks = {row["id"]: row for row in assessment["checks"]}
    old_status = "satisfied" if requested == 5 else "violated"
    checks["continuous_battery_ac_output"].update(
        status=old_status, reason="published_limit_comparison"
    )
    checks["battery_discharge_path"].update(
        status="satisfied", reason="cited_battery_port_and_converter_output"
    )
    assessment.update(overall_status=old_status, equipment_status=old_status)
    source = frozen("en", equipment=assessment)
    original = deepcopy(source)
    report = build_report(source)
    summary = next(s for s in report.sections if s.id == "equipment")
    output = next(
        s for s in report.sections if s.title == "Continuous AC discharge power"
    )
    path = next(s for s in report.sections if s.title == "Battery discharge path")
    status = "Further checks required" if requested == 5 else "Requirements not met"
    assert summary.rows[0].value == status
    assert path.rows[0].value == "Further checks required"
    assert [r.value for r in output.rows[:3]] == [status, "≤ 10 kW", f"{requested} kW"]
    assert source == original


def test_backup_discharge_does_not_use_grid_power_or_grid_explanation(
    feed: FixtureObject,
) -> None:
    source = with_power_evidence(feed, key="backup_ac_active_power_kw", kw=4)
    data = inputs(source, 3)
    data["equipment_selection"]["operating_mode"] = "backup"
    assessment = json_object(
        assess_equipment(
            data,
            {"products": source["products"], "compatibility": source["compatibility"]},
        )
    )
    checks = {row["id"]: row for row in assessment["checks"]}
    assert "grid_output_ceiling" not in checks
    output = checks["continuous_battery_ac_output"]
    assert output["status"] == "violated" and output["actual"] == 4
    assert [fact["source"]["figure_key"] for fact in output["facts"]] == [
        "backup_ac_active_power_kw"
    ]
    report = build_report(frozen("en", equipment=assessment))
    main = next(
        s for s in report.sections if s.title == "Continuous AC discharge power"
    )
    assert not any("In grid-connected operation" in p for p in main.paragraphs)


def test_each_plant_unit_keeps_its_own_demand_and_bound(feed: FixtureObject) -> None:
    plant = plant_inputs(feed)
    plant["units"][1]["selection"]["required_discharge_ac_kw"] = 12
    assessment = json_object(
        assess_plant(
            {"equipment_plant": plant},
            {"products": feed["products"], "compatibility": feed["compatibility"]},
        )
    )
    checks = [
        row
        for row in assessment["checks"]
        if row.get("semantic_id") == "continuous_battery_ac_output"
    ]
    assert [(r["unit_id"], r["status"], r["required"]) for r in checks] == [
        ("a", "unresolved", 5),
        ("b", "violated", 12),
    ]
    report = build_report(frozen("en", equipment=assessment))
    rows = [
        s.rows for s in report.sections if "Continuous AC discharge power" in s.title
    ]
    assert [[r.value for r in row[:3]] for row in rows] == [
        ["Further checks required", "≤ 10 kW", "5 kW"],
        ["Requirements not met", "≤ 10 kW", "12 kW"],
    ]
