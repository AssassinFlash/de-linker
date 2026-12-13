"""Source coordinates of battery and IoT table references.

Use only the selected original heading or marked row. The source fingerprint
includes the complete fragment, its exact PDF, the page and physical TableItem.
A table index locates a model or column. Only a separately proven pairing can
grant a product combination.
"""

from __future__ import annotations

import hashlib
import json
import re
from collections.abc import Mapping, Sequence
from typing import Any, NamedTuple

from linker_genie.compatibility_esa import P6, P9, valid_row
from linker_genie.document_listing import current_subject
from linker_genie.sheet_series import series_proof


class MatrixSource(NamedTuple):
    digest: str
    role: str
    line: int


# fmt: off
MATRIX = {
    "5e40da8282b1-p1-f07aba0a": MatrixSource("f113e671cf1cec882ff1784e631d7f5de9bed4fec7ce8a3306e39e23e14e44ee", "modules", 0),
    "6f33b8361fe2-p3-1f5474f8": MatrixSource("46eb3026a5b33e32bb9c98bc1a66559ee8508f5a5cb468eaba8317fa8db19962", "communications", 3),
    "6f33b8361fe2-p4-76b80b83": MatrixSource("a703e643ebb4cdd731166805c4be7a67ff43fb7f70aa3ebc8a4fe7585de3fac2", "ht", 2),
    "6f33b8361fe2-p6-d2bb94e7": MatrixSource("6ef814e45848d529230e95288ddf0bea9f1ea7e45be66832680fa7eed7a674f7", "meter", 0),
    "6f33b8361fe2-p7-e1584b6a": MatrixSource("a55275c9a31ad7f577d40c9b888ee34b9becf7642df376219ef4bdaef6a3040c", "meter", 0),
    "6f33b8361fe2-p8-aab66ae5": MatrixSource("8b4626cb6674e26dd63a3cec5a3a357d80905cdf3a62d5faa914851ca48a54c8", "meter", 0),
    "6f33b8361fe2-p9-7a4f8c43": MatrixSource("6423de26391a09e022764fd619299f120c1c14abbf17c859bc3462f950913119", "logger", 1),
    "6f33b8361fe2-p10-da777b75": MatrixSource("783fe378081e22c3417ee7aa4df2f20b6e154adbdcfdd48ca18c0426ffc3facd", "logger", 0),
    "6f33b8361fe2-p11-8cda8361": MatrixSource("a8529735438661455a4505e7dd3ee0342e16c0a8ba1e269520e513b488930729", "logger", 1),
    "6f33b8361fe2-p12-6f9b3fa5": MatrixSource("ff094acd463b9ed648c82bc389b8a7dd1681d5e99b5aa0acfc4e8fc8e9478e62", "logger", 1),
    "6f33b8361fe2-p13-eba48a37": MatrixSource("2b9326fabe789d1b57a96b7e5a6fb59193b80daddc9721a14b5c646ba03e9242", "hems", 1),
    "6f33b8361fe2-p14-0ef35c2d": MatrixSource("3d93eef443d761e6cf8cbf9a1c869c371ec4ea61d4f8db0fbf072f49a1e79c7c", "et25", 6),
    "8951dd1d8a64-p3-9ef67d9b": MatrixSource("bf0a24245a0361b6027c2879d4026f6a74ed5c7504d467902e8abdb013797a83", "high_voltage", 3),
    "8951dd1d8a64-p6-6e1225c2": MatrixSource("bfc6ab953d20a5284c94ee36b7661225ad13d13156a13cee0937fa4ae6b0335d", "lynx_limited", 5),
    "8951dd1d8a64-p6-222ff061": MatrixSource("bc3205f6f4c250044917c36454bf1e644b730eecbb40e9dc82c85cc50dd4e2ec", "lynx", 2),
    "8951dd1d8a64-p6-ea419841": MatrixSource("7f5e61cedcb8dc52618db169669125d7156f6d6a41301f2e76cc57a59d8dd256", "et40", 0),
    "ea081f6f6fb2-p3-4e97cfed": MatrixSource("5645b2edf8cff92d3f87b458bb1bc465f09d2b727a89b0e0a0387b4548ae4f89", "high_voltage", 3),
    "ea081f6f6fb2-p6-ea836648": MatrixSource("7fdd50dc6b6d1837876373e8b006cb907b03f40a7f6633d9e8a51a53711c162d", "lynx_limited", 5),
    "ea081f6f6fb2-p6-15aa5a1e": MatrixSource("6cf3c7e7120c87e059f56063a5f9c422099c2996e614c62711e1f7527a952330", "lynx", 2),
    "ea081f6f6fb2-p6-0c05e11d": MatrixSource("6e9c97baed8749554c5982124d6f64021e6d97a5183772d77df8d26be17acd1d", "et40", 0),
}
# fmt: on


def _digest(payload: object) -> str:
    return hashlib.sha256(json.dumps(payload, ensure_ascii=False).encode()).hexdigest()


_FAMILIES = {
    "ht": ("ht 1100v", "", ""),
    "et25": ("et", "25", "5E+1"),
    "et40": ("et", "4E+1", "5E+1"),
}


def needs_sheet(cid: str) -> bool:
    return MATRIX[cid].role in _FAMILIES


# IoT V18. The current native parser splits the HEMS column header and
# firmware conditions on page 13 across two fragments. Never present even
# the logger column as available when its conditions are missing. This check
# does not confer ESA pair authorization (the separate physical proof does).
_HEMS_HEADER = "6f33b8361fe2-p13-eba48a37"
_HEMS_CONDITIONS = "6f33b8361fe2-p13-2773ab9a"
_HEMS_DIGEST = "1ad5edd88b3bd8a98421a41cced57a89490a2708c0dafcf8b7aaf62d6434ef02"


def physical_row(cid: str) -> str | None:
    role = MATRIX[cid].role
    if role == "meter":
        return P6
    if role in {"logger", "hems"}:
        return P9
    return None


def conditions(cid: str) -> tuple[str, ...]:
    return (_HEMS_HEADER, _HEMS_CONDITIONS) if physical_row(cid) == P9 else ()


def _fragment_digest(src: Mapping[str, Any]) -> str:
    return _digest(
        [
            src.get(key)
            for key in (
                "source_sha256",
                "chunk",
                "page",
                "source_table",
                "text",
                "section",
                "headings",
                "rows",
                "grid",
            )
        ]
    )


# The EMEA overview is incomplete on its own. Both language editions need
# the BMS and serial-date restriction from the manual's Applicable Products
# table. A marked row also requires the overview's own output-power footnote.
_LYNX = {
    "8951dd1d8a640ea133d38bcc7f457000560d9ce9e10263aecfbb1037f24cb661": (
        "0645c1ec940d-p3-cb7906a5",
        "62addb4491225cce74ae95a902d7f9935d2557d457f04f245465cb3073b4a7ca",
        "8951dd1d8a64-p6-1e01fc50",
        "638a0b93a3d7f0b6dfad0da809718589aae3abe4e09627cfdbede3efb849bbde",
    ),
    "ea081f6f6fb21914a6ff94a30715c8d887152ae16bc80a86fbd3f0b4488cf570": (
        "8a8ccff3ef4a-p4-bc6bbdb7",
        "8951b597a4d24cc6c517f6503f919472ea203182dbdcf030e09fa7b63d5aaf7c",
        "ea081f6f6fb2-p6-8928b514",
        "5ed8287f74b31043801354efcd93a00b9f2bb5d449be105f31e1a9376e28c1dd",
    ),
}


def lynx_sources(cid: str, sha: str) -> tuple[str, ...]:
    role = MATRIX[cid].role
    if role not in {"lynx", "lynx_limited"} or sha not in _LYNX:
        return ()
    manual, _, note, _ = _LYNX[sha]
    return (manual, note) if role == "lynx_limited" else (manual,)


class Condition(NamedTuple):
    quote: str
    page: int
    chunk_id: str
    lang: str


def lynx_conditions(ref: Mapping[str, Any]) -> list[Condition]:
    sha = ref.get("source_sha256")
    cid = ref.get("chunk")
    manual = ref.get("manual")
    if (
        not isinstance(sha, str)
        or not isinstance(cid, str)
        or cid not in MATRIX
        or not isinstance(manual, dict)
    ):
        return []
    required = lynx_sources(cid, sha)
    if not required or _fragment_digest(manual) != _LYNX[sha][1]:
        return []
    lang = "de" if sha.startswith("ea081f6f6fb2") else "en"
    condition = manual["text"].split("*", 1)[1].split(").", 1)[0] + ")."
    notes = [Condition("*1: " + condition, manual["page"], required[0], lang)]
    if len(required) == 2:
        note = ref.get("derating")
        if not isinstance(note, dict) or _fragment_digest(note) != _LYNX[sha][3]:
            return []
        line = next(
            line for line in note["text"].splitlines() if line.startswith("*2. ")
        )
        # Project just the row's own subject from the two named battery types.
        selected = line[4:].split(".ET (", 1)[0].rstrip(".").replace(", LX C120-10", "")
        notes.append(
            Condition("*2: " + selected + ".", note["page"], required[1], lang)
        )
    return notes


def source_ids(src: Mapping[str, Any]) -> list[str]:
    cid = src.get("chunk")
    if not isinstance(cid, str) or cid not in MATRIX:
        return []
    if MATRIX[cid].role in {"lynx", "lynx_limited"}:
        notes_for_model = lynx_conditions(src)
        return (
            [cid, *(item.chunk_id for item in notes_for_model)]
            if notes_for_model
            else []
        )
    if "manual" in src or "derating" in src:
        return []
    physical = physical_row(cid)
    if physical:
        evidence = src.get("physical")
        if not isinstance(evidence, dict) or not valid_row(
            evidence,
            str(src.get("source_sha256", "")),
            physical,
            str(evidence.get("source_text", "")),
        ):
            return []
    notes = src.get("conditions", [])
    expected = conditions(cid)
    if not isinstance(notes, list) or len(notes) != len(expected):
        return []
    for key, item in zip(expected, notes, strict=True):
        digest = _HEMS_DIGEST if key == _HEMS_CONDITIONS else MATRIX[key].digest
        if not isinstance(item, dict) or _fragment_digest(item) != digest:
            return []
    return list(dict.fromkeys([cid, *([physical] if physical else []), *expected]))


def matrix_entry(
    src: Mapping[str, Any], model: str, sheet: Mapping[str, Any] | None
) -> tuple[str, str] | None:
    cid = src.get("chunk")
    spec = MATRIX.get(cid) if isinstance(cid, str) else None
    sha = src.get("source_sha256")
    body = src.get("text")
    if (
        not spec
        or not model
        or not isinstance(body, str)
        or not isinstance(sha, str)
        or _fragment_digest(src) != spec.digest
        or not source_ids(src)
    ):
        return None
    rows = body.splitlines()
    row = rows[spec.line]
    role = spec.role
    family = _FAMILIES.get(role)
    if family:
        if sheet is None or series_proof(sheet, model) != family:
            return None
    elif sheet is not None:
        return None
    german = sha.startswith("ea081f6f6fb2")
    name = re.sub(r"\s+", "", model).casefold()

    def fields(line: str) -> list[str]:
        return [f.strip() for f in line.strip("|").split("|")]

    def exact(s: str) -> bool:
        return name == re.sub(r"\s+", "", s).casefold()

    if role == "modules":
        headers = fields(row)
        matches = [i for i, value in enumerate(headers) if exact(value)]
        modules = fields(rows[3])
        if (
            len(matches) != 1
            or matches[0] == 0
            or modules[0] != "Modules"
            or len(headers) != len(modules)
        ):
            return None
        text = f"| Model | {model} |\n| Modules | {modules[matches[0]]} |"
    elif role == "communications":
        if not exact(fields(row)[0].split(" ESA")[0]):
            return None
        text = f"Communication module table · {model} · {fields(row)[-1]}"
    elif role in {"meter", "logger", "hems"}:
        if not re.search(
            r"(?<![\w./-])" + re.escape(model) + r"(?![\w./-])", row, re.I
        ):
            return None
        kind = {
            "meter": "Smart meter",
            "logger": "Data logger and communication box",
            "hems": "HEMS parallel operation",
        }[role]
        text = f"{kind} · {model} column. Check the exact model row and its firmware notes."
    elif role == "ht":
        text = f"{model} · {fields(row)[0]} communication module table. Check the firmware conditions on the marked module."
    elif role == "et25":
        text = f"{model} · Rapid shutdown device table, {fields(row)[0]}. Confirm the ETF variant and optional hardware for this installation."
    elif role == "et40":
        text = (
            f"{model} · Spalte ET(40-50kW), Tabelle für BYD BATTERYMAX LITE. Die Fußnote verlangt ARM-Firmware 08 oder höher."
            if german
            else f"{model} · ET(40-50kW) column in the BYD BATTERYMAX LITE table. The footnote requires ARM firmware version 08 or above."
        )
    elif role == "high_voltage":
        if not any(
            exact(fields(rows[i])[2]) and fields(rows[i])[8] == "●"
            for i in (spec.line, spec.line + 2)
        ):
            return None
        text = (
            f"{model} · Für die Serie ET (15-30kW) verlangt Fußnote *6 ARM13 oder höher."
            if german
            else f"{model} · Footnote *6 requires ARM13 or above for the ET (15-30kW) series."
        )
    elif role in {"lynx", "lynx_limited"}:
        lines = [row] if role == "lynx_limited" else rows[spec.line : spec.line + 2]
        if not any(
            exact(fields(line)[2].split("*")[0]) and fields(line)[5] == "●"
            for line in lines
        ):
            return None
        text = f"Lynx C · {model} · ET (40-50kW)"
        text += "".join(
            f"\n{item.quote} (p. {item.page})" for item in lynx_conditions(src)
        )
    else:
        return None
    return f"{sha[:12]}-p{src['page']}-matrix-ref-{_digest([cid, text])[:16]}", text


def valid_matrix(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    ref = scope.get("matrix_reference")
    subject = current_subject(scope, product_ids, products, documents, sha)
    if (
        subject is None
        or scope.get("basis") != "matrix_reference"
        or not isinstance(ref, dict)
        or ref.get("source_sha256") != sha
        or subject[1] not in {"compatibility", "compatibility_list"}
    ):
        return False
    pid = product_ids[0]
    product = subject[0]
    ids = source_ids(ref)
    if not ids:
        return False
    manual = ref.get("manual")
    if manual is not None:
        if not isinstance(manual, dict) or not isinstance(
            manual.get("document_id"), str
        ):
            return False
        linked = documents.get(manual["document_id"])
        if (
            not linked
            or linked.get("blob_sha256") != manual.get("source_sha256")
            or not linked.get("document_revision")
            or linked.get("document_revision") != manual.get("document_revision")
            or (linked.get("role") or linked.get("type")) != "manual"
            or pid not in linked.get("product_ids", [])
            or manual["document_id"] not in product.get("documents", [])
        ):
            return False
    sheet = ref.get("sheet")
    if sheet is not None:
        if not isinstance(sheet, dict) or not isinstance(sheet.get("document_id"), str):
            return False
        proof = documents.get(sheet["document_id"])
        if (
            not proof
            or not isinstance(sheet.get("cover_chunk_id"), str)
            or not isinstance(sheet.get("model_chunk_id"), str)
            or proof.get("blob_sha256") != sheet.get("blob_sha256")
            or proof.get("document_revision") != sheet.get("document_revision")
            or str(proof.get("role") or proof.get("type", "")) != "datasheet"
            or pid not in proof.get("product_ids", [])
            or sheet["document_id"] not in product["documents"]
        ):
            return False
        ids.extend([sheet["cover_chunk_id"], sheet["model_chunk_id"]])
    return scope.get("source_chunk_ids") == ids and matrix_entry(
        ref, str(product.get("model", "")), sheet
    ) == (chunk_id, text)
