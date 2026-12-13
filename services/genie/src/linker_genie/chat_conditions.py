"""Answer a narrowly scoped compatibility question from approved matrix notes."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any

from linker_genie.chat_documents import named
from linker_genie.facts import knowledge_qualifications
from linker_genie.publication import Snapshot

type Json = dict[str, Any]
_CONDITIONS = re.compile(
    r"\b(?:conditions?|requirements?|bedingungen|voraussetzungen)\b", re.I
)
_INVERTER = re.compile(r"\bET[ -]?50\s*kW\b", re.I)
_WORDS = frozenset(
    (
        "what which does the this that a an are apply state give for pairing with combination of to and under source please include inverter goodwe lynx c "
        "welche gelten laut für die der mit kombination aus und wechselrichter quelle bitte goodwe"
    ).split()
)


@dataclass(frozen=True)
class MatrixQuestion:
    pid: int
    model: str

    def query(self, lang: str) -> str:
        terms = (
            "Wechselrichter BMS-Version kompatibel"
            if lang == "de"
            else "inverter compatible BMS version"
        )
        return f"{self.model} ET 50kW {terms}"

    def approved(self, row: Json, permission: Snapshot, kind: str) -> bool:
        did = row.get("document_id", "")
        d = permission.documents.get(did)
        page = row.get("page")
        sha = d.get("blob_sha256", "") if d else ""
        return bool(
            d
            and len(sha) == 64
            and d.get("type") == kind
            and row.get("doc_url") == d.get("url")
            and d.get("document_revision")
            and d["document_revision"] == row.get("document_revision")
            and self.pid in d.get("product_ids", [])
            and self.pid == row.get("evidence_product_id")
            and did in permission.products[self.pid].get("documents", [])
            and type(page) is int
            and page > 0
            and str(row.get("chunk_id", "")).startswith(f"{sha[:12]}-p{page}-")
        )

    def answer(
        self, hits: list[Json], permission: Snapshot, lang: str
    ) -> tuple[str, Json, Json] | None:
        for row in hits:
            if (
                row.get("doc_type") != "compatibility"
                or not self.approved(row, permission, "compatibility")
                or "-matrix-ref-" not in row["chunk_id"]
                or row.get("product_ids") != [self.pid]
            ):
                continue
            heading = re.sub(
                r"\[n\d+=([^\]]+)\]", r"\1", str(row.get("text", "")).partition("\n")[0]
            )
            if heading != f"Lynx C · {self.model} · ET (40-50kW)":
                continue
            notes = knowledge_qualifications(row)
            supporting = row.get("supporting_documents", [])
            if (
                not notes
                or len(supporting) != 1
                or any(note.lang != lang for note in notes)
            ):
                continue
            manual = supporting[0]
            if (
                not self.approved(manual, permission, "manual")
                or manual["chunk_id"] != notes[0].chunk_id
                or manual["page"] != notes[0].page
                or any(
                    n.page != row["page"]
                    or not n.chunk_id.startswith(
                        row["chunk_id"].split("-p")[0] + f"-p{n.page}-"
                    )
                    for n in notes[1:]
                )
            ):
                continue
            # The evidence compiler requires all conditions, including output
            # limits. Keep the quoted conditions together with their own sources.
            subject = f"{self.model} + ET 50 kW"
            intro = (
                f"GoodWe nennt für {subject} folgende Bedingungen."
                if lang == "de"
                else f"GoodWe gives the following conditions for {subject}."
            )
            summary = intro + " " + " ".join(n.quote.partition(": ")[2] for n in notes)
            support = {
                **manual,
                "section": "",
                "doc_type": "manual",
                "text": notes[0].quote,
            }
            return summary, row, support
        return None


def request(text: str, permission: Snapshot) -> MatrixQuestion | None:
    if (
        len(text) > 420
        or not _CONDITIONS.search(text)
        or len(_INVERTER.findall(text)) != 1
    ):
        return None
    models = [
        (i, p["model"])
        for i, p in permission.products.items()
        if re.fullmatch(r"LX C\d+-\d+", str(p.get("model") or ""), re.I)
        and named(p["model"], text)
    ]
    if len(models) != 1:
        return None
    pid, model = models[0]
    rest = _INVERTER.sub(
        " ", _CONDITIONS.sub(" ", text.casefold().replace(model.casefold(), " "))
    )
    if set(re.findall(r"\w+", rest)) - _WORDS:
        return None
    return MatrixQuestion(pid, model)
