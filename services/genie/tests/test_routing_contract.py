"""One turn owns its evidence, including under concurrent preparation."""

import asyncio
from threading import Barrier

from linker_genie.routing.contract import NamedModel
from linker_genie.routing.lookups import absence_allowed, lookup_models


def test_parallel_lookups_do_not_transfer_an_outage_or_evidence_between_turns() -> None:
    # Reuse the same immutable catalog match, but each turn has its own tool log.
    code = "GW50K-ETA-G20"
    model = NamedModel(code, searched=False, unknown=True)
    ready = Barrier(3)

    def resolve(success: bool | None) -> tuple[str, bool]:
        calls = (
            []
            if success is None
            else [
                {
                    "name": "linker/search-products",
                    "arguments": {"text": code},
                    "ok": success,
                }
            ]
        )
        ready.wait(timeout=10)
        (result,) = lookup_models((model,), calls, set())
        return result.outcome, absence_allowed(result)

    async def parallel() -> list[tuple[str, bool]]:
        return list(
            await asyncio.gather(
                *(asyncio.to_thread(resolve, state) for state in (True, False, None))
            )
        )

    assert asyncio.run(parallel()) == [
        ("empty", True),
        ("failed", False),
        ("unsearched", False),
    ]
    assert model.searched is False


def test_concurrent_catalog_turns_keep_language_stock_and_delivery_separate() -> None:
    from linker_genie.jev import Reading
    from linker_genie.lexicon import Match
    from linker_genie.routing.contract import Call, Route, Subject
    from linker_genie.routing.turn import plan

    code = "H2-10K-T3"
    catalog = Subject((4107,), {4107: "inverters"}, {4107: code})
    matches = [Match("model", code, code, frozenset({4107}), code)]
    ready = Barrier(4)

    def prepare(index: int) -> Route:
        ready.wait(timeout=10)
        if index == 0:
            return plan(
                "Where is my inquiry?",
                [],
                Reading("inquiry_status", 0.99, 0, 0, 0, 0, 0),
                catalog,
                "en",
            )
        if index == 1:
            return plan(
                "Wie groß sollte der Speicher bei 12 kWp sein?",
                [],
                Reading("sizing", 0.99, 0, 0, 0, 0, 0),
                catalog,
                "de",
            )
        language = "en" if index == 2 else "de"
        message = (
            "Is H2-10K-T3 in stock and what are the shipping costs?"
            if index == 2
            else "Ist H2-10K-T3 auf Lager?"
        )
        return plan(
            message,
            matches,
            Reading("company_logistics_service", 0.99, 0, 0, 0, 0, 0),
            catalog,
            language,
        )

    async def together() -> list[Route]:
        return list(
            await asyncio.gather(*(asyncio.to_thread(prepare, i) for i in range(4)))
        )

    inquiry, sizing, shipping, stock = asyncio.run(together())
    assert inquiry.calls == (Call("linker/inquiry-status", {}),)
    assert sizing.calls == (Call("linker/size-hint", {"pv_kwp": 12.0}),)
    assert shipping.stock and shipping.delivery
    assert [call.ability for call in shipping.calls] == [
        "linker/search-products",
        "linker/handoff-team",
    ]
    assert shipping.calls[0].arguments["lang"] == "en"
    assert stock.stock and not stock.delivery
    assert stock.calls == (
        Call("linker/search-products", {"text": code, "lang": "de", "limit": 6}),
    )
