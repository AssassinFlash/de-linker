"""Price responses captured for local Woo accounts (tests/fixtures/prices.json)."""

import json
import time
from pathlib import Path

import httpx

from linker_genie.abilities import USER_CONTEXT_HEADER
from linker_genie.schema import CardsBlock, Locale, TextBlock, TurnOutput

FIXTURE = json.loads(
    (Path(__file__).parent / "fixtures" / "prices.json").read_text(encoding="utf-8")
)


def card_answer(*ids: int, language: Locale = "en") -> TurnOutput:
    text = "Hier ist das Produkt." if language == "de" else "Here is the product."
    return TurnOutput(
        language=language,
        blocks=[
            TextBlock(text=text, refs=[str(i) for i in ids]),
            CardsBlock(product_ids=list(ids)),
        ],
    )


class PriceSite:
    """The abilities endpoint of the fixture: answers get-product as the account
    whose token the request carries, and records what it was sent. `delay`
    holds each answer back that many seconds (a slow ability)."""

    def __init__(self, delay: float = 0.0) -> None:
        self.requests: list[httpx.Request] = []
        self.delay = delay

    def handler(self, request: httpx.Request) -> httpx.Response:
        assert request.method == "GET"
        assert (
            request.url.path
            == "/wp-json/wp-abilities/v1/abilities/linker/get-product/run"
        )
        self.requests.append(request)
        if self.delay:
            time.sleep(self.delay)
        token = request.headers.get(USER_CONTEXT_HEADER, "")
        state = token.removeprefix("token-") if token else "guest"
        product = request.url.params.get("input[product_id]")
        lang = request.url.params.get("input[lang]")
        body = FIXTURE[state][f"product_{product}_{lang}"]
        return httpx.Response(200, json=body, request=request)
