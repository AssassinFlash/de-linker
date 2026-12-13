"""Power ceilings can rule out an installation but cannot prove continuous output."""

from copy import deepcopy

import pytest

from linker_engine.planning.comparison_inputs import EnergyComparisonSide
from linker_engine.planning.energy_inputs import EnergyInputs
from linker_engine.planning.equipment_assessment import assess_equipment
from linker_engine.planning.equipment_candidate_store import EquipmentCandidateStore
from linker_engine.planning.equipment_search import search_equipment
from linker_engine.planning.equipment_search_limits import EquipmentSearchLimits
from linker_engine.planning.plant_assessment import assess_plant
from linker_engine.planning.records import Run
from linker_engine.planning.report_model import build_report
from linker_engine.planning.workspace import Workspace

from .conftest import FixtureObject, json_object
from .discharge_fixture import with_power_evidence
from .test_equipment import feed as feed
from .test_equipment import inputs, plant_inputs
from .test_report_review import fixture_run, frozen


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


@pytest.mark.parametrize(
    ("requested", "expected"), [(3, "unresolved"), (5, "violated")]
)
def test_backup_discharge_does_not_use_grid_power_or_grid_explanation(
    feed: FixtureObject, requested: int, expected: str
) -> None:
    source = with_power_evidence(feed, key="backup_ac_active_power_kw", kw=4)
    data = inputs(source, 3)
    data["equipment_selection"]["operating_mode"] = "backup"
    data["equipment_selection"]["required_discharge_ac_kw"] = requested
    assessment = json_object(
        assess_equipment(
            data,
            {"products": source["products"], "compatibility": source["compatibility"]},
        )
    )
    checks = {row["id"]: row for row in assessment["checks"]}
    assert "grid_output_ceiling" not in checks
    output = checks["continuous_battery_ac_output"]
    assert output["status"] == expected and output["actual"] == 4
    assert [fact["source"]["figure_key"] for fact in output["facts"]] == [
        "backup_ac_active_power_kw"
    ]
    for locale, title, bound, grid in [
        (
            "en",
            "Continuous AC discharge power",
            "Backup power upper bound",
            "In grid-connected operation",
        ),
        (
            "de",
            "AC-Dauerleistung bei Entladung",
            "Obergrenze der Ersatzstromleistung",
            "Im Netzparallelbetrieb",
        ),
    ]:
        binding = {"selection": data["equipment_selection"], "assessment": assessment}
        report = build_report(
            frozen(locale, equipment=assessment, energy_equipment=binding)
        )
        main = next(s for s in report.sections if s.title == title)
        linked = next(s for s in report.sections if s.id == "energy-equipment")
        assert main.rows[1].value == "≤ 4 kW"
        assert linked.table
        assert next(r for r in linked.table.rows if r[0] == title)[2:] == [
            "≤ 4 kW",
            f"{requested} kW",
        ]
        for section in (main, linked):
            assert bound in section.paragraphs
            assert not any(grid in paragraph for paragraph in section.paragraphs)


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


@pytest.mark.parametrize(
    "key", ["max_battery_discharge_power_kw", "max_battery_terminal_discharge_power_kw"]
)
@pytest.mark.parametrize(
    ("requested", "expected"), [(5, "unresolved"), (7, "violated")]
)
def test_ac_evidence_cannot_override_a_tighter_inverter_limit(
    feed: FixtureObject, key: str, requested: int, expected: str
) -> None:
    source = with_power_evidence(with_power_evidence(feed), key=key, kw=6)
    result = _selection(source, requested)["assessment"]
    checks = {row["id"]: row for row in result["checks"]}
    output = checks["continuous_battery_ac_output"]
    assert output["status"] == expected and output["actual"] == 6
    assert checks["battery_discharge_path"]["status"] == "unresolved"
    assert result["overall_status"] == expected
    for row in [output, checks["battery_discharge_path"]]:
        assert {f["source"]["figure_key"] for f in row["facts"]} >= {
            "continuous_battery_discharge_ac_power_kw",
            key,
        }
    report = build_report(frozen("en", equipment=result))
    main = next(
        s for s in report.sections if s.title == "Continuous AC discharge power"
    )
    assert main.rows[1].value == "≤ 6 kW"
    assert {r.value for r in main.rows if r.href} >= {"8 kW", "6 kW"}


def _comparison_status(binding: FixtureObject) -> object:
    record = fixture_run("energy-run.json")
    record["result"]["equipment_binding"] = binding
    scenario = EnergyInputs.model_validate(fixture_run("energy-inputs.json"))
    return EnergyComparisonSide(
        Run(**record), record["result"], {}, scenario
    ).reference()["equipment_status"]


@pytest.mark.parametrize("direct", [True, False])
def test_historical_approval_requires_consistent_ac_power_across_report_and_comparison(
    feed: FixtureObject, direct: bool
) -> None:
    source = (
        with_power_evidence(
            with_power_evidence(feed),
            product_id=2090,
            key="system_rated_dc_power_kw",
            kw=6,
        )
        if direct
        else feed
    )
    binding = _selection(source, 5)
    assessment = binding["assessment"]
    checks = {row["id"]: row for row in assessment["checks"]}
    checks["continuous_battery_ac_output"].update(
        status="satisfied", reason="published_limit_comparison"
    )
    checks["battery_discharge_path"].update(
        status="satisfied", reason="cited_battery_port_and_converter_output"
    )
    assessment.update(equipment_status="satisfied", overall_status="satisfied")
    original = deepcopy(binding)
    report = build_report(frozen("en", equipment=assessment, energy_equipment=binding))
    path = next(s for s in report.sections if s.title == "Battery discharge path")
    assert path.rows[0].value == "Further checks required"
    assert _comparison_status(binding) == "unresolved"
    assert binding == original
    assert _comparison_status(_selection(with_power_evidence(feed), 5)) == "satisfied"
    assert _comparison_status(_selection(with_power_evidence(feed), 9)) == "violated"


def test_all_limits_and_applicable_terminal_conditions_are_retained(
    feed: FixtureObject,
) -> None:
    source = with_power_evidence(feed)
    for product_id, key, kw in [
        (4107, "max_battery_discharge_power_kw", 7),
        (4107, "ac_output_kw_max", 6),
        (2090, "system_rated_dc_power_kw", 6),
        (2090, "max_input_output_power_kw", 5),
    ]:
        source = with_power_evidence(source, product_id=product_id, key=key, kw=kw)
    source = with_power_evidence(
        source,
        key="max_battery_terminal_discharge_power_kw",
        kw=4,
        qualifier={
            "quantity_kind": "maximum_active_power",
            "scope": "inverter_battery_terminals_total",
        },
    )
    assessment = _selection(source, 5)["assessment"]
    rows = {row["id"]: row for row in assessment["checks"]}
    output = rows["continuous_battery_ac_output"]
    assert output["actual"] == 4 and output["status"] == "violated"
    assert {fact["source"]["figure_key"] for fact in output["facts"]} == {
        "continuous_battery_discharge_ac_power_kw",
        "max_battery_discharge_power_kw",
        "max_battery_terminal_discharge_power_kw",
        "system_rated_dc_power_kw",
        "max_input_output_power_kw",
        "ac_output_kw_max",
    }
    assert rows["battery_discharge_path"]["status"] == "unresolved"


@pytest.mark.parametrize(
    ("qualifier", "expected"),
    [
        (None, "satisfied"),
        ({"scope": "unknown"}, "unresolved"),
    ],
)
def test_a_wider_terminal_ceiling_needs_an_applicable_scope(
    feed: FixtureObject, qualifier: FixtureObject | None, expected: str
) -> None:
    data = with_power_evidence(
        with_power_evidence(feed),
        key="max_battery_terminal_discharge_power_kw",
        kw=9,
        qualifier=qualifier,
    )
    result = _selection(data, 5)["assessment"]
    assert result["overall_status"] == expected
    rows = {row["id"]: row for row in result["checks"]}
    assert rows["continuous_battery_ac_output"]["actual"] == 8
    assert rows["continuous_battery_ac_output"]["status"] == expected
    assert rows["battery_discharge_path"]["status"] == expected


def test_old_unit_path_is_reviewed_only_against_its_own_saved_ac_limit(
    feed: FixtureObject,
) -> None:
    explicit = with_power_evidence(feed)
    bounded = with_power_evidence(
        explicit, product_id=2090, key="system_rated_dc_power_kw", kw=6
    )
    binding = _selection(explicit, 5)
    assessment = binding["assessment"]
    rows = []
    for uid, data in [("a", bounded), ("b", explicit)]:
        for row in _selection(data, 5)["assessment"]["checks"]:
            key = row["id"]
            if key not in {"continuous_battery_ac_output", "battery_discharge_path"}:
                continue
            rows.append(
                {
                    **row,
                    "id": f"unit:{uid}:{key}",
                    "semantic_id": key,
                    "unit_id": uid,
                    "unit_name": uid.upper(),
                    "status": "satisfied",
                    "reason": "published_limit_comparison"
                    if key == "continuous_battery_ac_output"
                    else "cited_battery_port_and_converter_output",
                }
            )
    assessment["checks"] = list(reversed(rows))
    original = deepcopy(binding)
    report = build_report(frozen("en", equipment=assessment))
    paths = {
        s.title: s.rows[0].value
        for s in report.sections
        if "Battery discharge path" in s.title
    }
    assert paths == {
        "A · Battery discharge path": "Further checks required",
        "B · Battery discharge path": "Checked requirements met",
    }
    assert _comparison_status(binding) == "unresolved"
    assert binding == original


@pytest.mark.parametrize(
    "key", ["max_battery_discharge_power_kw", "max_battery_terminal_discharge_power_kw"]
)
@pytest.mark.parametrize("maximum,status", [(6, "unresolved"), (9, "satisfied")])
def test_saved_checks_that_omitted_an_existing_limit(
    feed: FixtureObject,
    key: str,
    maximum: int,
    status: str,
) -> None:
    source = with_power_evidence(with_power_evidence(feed), key=key, kw=maximum)
    binding = _selection(source, 7)
    assessment = binding["assessment"]
    # Earlier evaluators stopped after the first matching AC field. They
    # retained the entire product revision but never copied its second limit.
    for check in assessment["checks"]:
        if check["id"] not in (
            "continuous_battery_ac_output",
            "battery_discharge_path",
        ):
            continue
        check["facts"] = [
            fact for fact in check["facts"] if fact["source"]["figure_key"] != key
        ]
        check["status"] = "satisfied"
        if check["id"] == "continuous_battery_ac_output":
            check.update(actual=8, reason="published_limit_comparison")
        else:
            check["reason"] = "cited_battery_port_and_converter_output"
    assessment.update(equipment_status="satisfied", overall_status="satisfied")
    immutable = deepcopy(binding)
    assert _comparison_status(binding) == status
    report = build_report(frozen("en", equipment=assessment, energy_equipment=binding))
    for heading in ("Continuous AC discharge power", "Battery discharge path"):
        section = next(s for s in report.sections if s.title == heading)
        assert section.rows[0].value == (
            "Further checks required" if maximum == 6 else "Checked requirements met"
        )
        if heading.startswith("Continuous"):
            assert section.rows[1].value == ("≤ 6 kW" if maximum == 6 else "8 kW")
    assert binding == immutable


@pytest.mark.parametrize("requested,expected", [(5, "unresolved"), (7, "violated")])
@pytest.mark.parametrize(
    "pid,key",
    [
        (4107, "max_battery_terminal_discharge_power_kw"),
        (2090, "system_rated_dc_power_kw"),
    ],
)
def test_backup_power_cannot_exceed_a_known_port_or_bank_limit(
    feed: FixtureObject,
    requested: int,
    expected: str,
    pid: int,
    key: str,
) -> None:
    source = with_power_evidence(feed, product_id=pid, key=key, kw=6)
    data = inputs(source, 3)
    data["equipment_selection"].update(
        operating_mode="backup", required_discharge_ac_kw=requested
    )
    assessment = json_object(
        assess_equipment(
            data,
            {"products": source["products"], "compatibility": source["compatibility"]},
        )
    )
    checks = {r["id"]: r for r in assessment["checks"]}
    assert checks["continuous_battery_ac_output"]["status"] == expected
    assert checks["battery_discharge_path"]["status"] == "unresolved"
    for locale, title, condition in [
        ("en", "Continuous AC discharge power", "Backup power upper bound"),
        ("de", "AC-Dauerleistung bei Entladung", "Obergrenze der Ersatzstromleistung"),
    ]:
        report = build_report(frozen(locale, equipment=assessment))
        section = next(s for s in report.sections if s.title == title)
        assert section.rows[1].value == "≤ 6 kW" and condition in section.paragraphs
