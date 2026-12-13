"""Verified GoodWe cover captions and their native second-page model lists.

The coloured footer on these exact covers was detached from the parsed text.
A family label never grants access on its own. Require the original cover and
axis fragments, a literal complete type on the axis and both current Woo links.
"""

from __future__ import annotations

import hashlib
import json
from collections.abc import Mapping
from typing import Any, NamedTuple

from linker_genie.source_models import model_pattern


class Edition(NamedTuple):
    cover: str
    axis: str
    seal: str
    caption: str
    family: tuple[str, str, str]


SHEETS = {
    "a3c695f1df9e4a8825a2a5c532405f0a7e22ddc01ecfb4eb98b3958e5c695b68": Edition(
        "a3c695f1df9e-p1-a94c59a5",
        "a3c695f1df9e-p2-ef3bcadc",
        "0edd359e67dd42e9cb74686f0a01c21ce9519e2449a9503647ce3746beaf103a",
        "HT 1100V Series · String Inverter I 100 – 120kW",
        ("ht 1100v", "", ""),
    ),
    "4534dd428973160226c57c7e14d364b6f6dbf30bfe1e9761f45e05917cbcedd0": Edition(
        "4534dd428973-p1-ef276611",
        "4534dd428973-p2-a2796388",
        "47e36fd589119ef2023350175e064408c21ef31744a81a6c4ad01786884bece9",
        "ET50 Series · Hybrid Inverter I 40/50kW",
        ("et", "4E+1", "5E+1"),
    ),
    "22c0b75575dc400a85bfc1fef0ae85dacbf112d86d5aa04ac1f60eab1a5e6d4f": Edition(
        "22c0b75575dc-p1-2a5725a7",
        "22c0b75575dc-p2-6100a993",
        "a776069fdbd7a3b5ba4d9a51862dd3bb4564fcec952d0073565146d482d27514",
        "ET Series · 25-50kW",
        ("et", "25", "5E+1"),
    ),
}


def series_proof(
    sheet: Mapping[str, Any],
    model: str,
) -> tuple[str, str, str] | None:
    sha = sheet.get("blob_sha256")
    record = SHEETS.get(sha) if isinstance(sha, str) else None
    if (
        record is None
        or not model
        or sheet.get("cover_quote") != record.caption
        or sheet.get("model_source_page") != 2
    ):
        return None
    axis = sheet.get("model_quote")
    if not isinstance(axis, str) or not model_pattern(model).search(axis):
        return None
    fields = [
        sha,
        sheet.get("cover_chunk_id"),
        sheet.get("cover_fragment"),
        sheet.get("model_chunk_id"),
        axis,
    ]
    if (
        hashlib.sha256(json.dumps(fields, ensure_ascii=False).encode()).hexdigest()
        != record.seal
    ):
        return None
    return record.family
