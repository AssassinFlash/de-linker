"""Answer from the exact parameter selected in a verified uploaded column."""

from __future__ import annotations

import json
import re
from dataclasses import dataclass
from typing import Any

from linker_genie.schema import Block, Locale, Strict, TextBlock, TurnOutput

INSTRUCTIONS = (
    "Choose the printed row IDs that directly answer the customer's question about "
    "this uploaded model. Match the quantity, conditions and units, translating the "
    "question where needed. If no row establishes the requested parameter, return "
    "an empty list. Return a JSON object with a row_ids array. The service writes "
    "each selected value and its original PDF page."
)


class UploadSelection(Strict):
    row_ids: list[str]


@dataclass
class UploadTable:
    attachment: str
    model: str
    page: str
    rows: dict[str, str]

    @classmethod
    def read(cls, payload: dict[str, Any]) -> UploadTable:
        """Read the attachment tool's tagged form of the projected two-column table."""
        attachment = str(payload["id"])
        page = ""
        section = ""
        rows: dict[str, str] = {}
        for line in payload["text"].splitlines():
            marker = re.fullmatch(r"--- page \[(n\d+)=\d+\] ---", line)
            if marker:
                page = f"{attachment}.{marker[1]}"
                continue
            cells = [cell.strip() for cell in line.strip("|").split("|")]
            if len(cells) != 2 or cells[0].casefold() in {"model", "modell"}:
                continue
            label, value = cells
            if not value:
                section = label
                continue
            figure = re.fullmatch(r"\[(n\d+)=[^\]]+\]", value)
            if figure:
                ref = f"{attachment}.{figure[1]}"
                if ref in payload["figures"]:
                    rows[ref] = " · ".join(part for part in (section, label) if part)
        return cls(attachment, str(payload["model"]), page, rows)

    def prompt(self, question: str) -> str:
        return json.dumps(
            {"question": question, "model": self.model, "rows": self.rows},
            ensure_ascii=False,
        )

    def answer(self, selection: UploadSelection, language: Locale) -> TurnOutput:
        selected = list(dict.fromkeys(selection.row_ids))
        if (
            not self.page
            or not selected
            or not all(ref in self.rows for ref in selected)
        ):
            text = (
                f"Die geprüfte Spalte für {self.model} enthält keine eindeutige Angabe dazu."
                if language == "de"
                else f"The verified column for {self.model} does not establish that value."
            )
            return TurnOutput(
                language=language, blocks=[TextBlock(text=text, refs=[self.attachment])]
            )
        blocks: list[Block] = []
        for ref in selected:
            value = "{fact:" + ref + "}"
            page = "{fact:" + self.page + "}"
            label = self.rows[ref]
            text = (
                f"Für {self.model} nennt das Datenblatt unter „{label}“ {value} (Seite {page})."
                if language == "de"
                else f"The datasheet gives {value} for {self.model} under “{label}” (page {page})."
            )
            blocks.append(TextBlock(text=text, refs=[self.attachment]))
        return TurnOutput(language=language, blocks=blocks)
