"""Build the citation for one authorized passage from the current Woo snapshot.

Supporting manuals, table footnotes and policy conditions keep their own source
identity. A passage with a missing required condition cannot enter either ranking.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import TYPE_CHECKING, Any, NotRequired, TypedDict

from linker_genie import compatibility_esa as esa
from linker_genie.compatibility_physical import (
    inverter_condition,
    iot_condition,
    physical_key,
)
from linker_genie.hs3_evidence import DATA_MODELS, MANUAL_MODEL
from linker_genie.matrix_reference import lynx_conditions
from linker_genie.warranty_scope import CONDITIONAL_CLAIMS_NOTE, terms_text

if TYPE_CHECKING:
    from linker_genie.publication import Snapshot


class Qualification(TypedDict):
    """A verified original condition and its own source page."""

    quote: str
    page: int
    chunk_id: str
    lang: str


class SupportingDocument(TypedDict):
    chunk_id: str
    document_id: str
    document_revision: str
    doc_url: str
    title: str
    page: int
    evidence_product_id: int


def _document_title(document: dict[str, Any], lang: str) -> str:
    """Use only the current association's reviewed display title, when present."""
    german = document.get("title_de")
    if lang == "de" and isinstance(german, str) and german.strip():
        return german
    title = document.get("title")
    return title if isinstance(title, str) else ""


class Permit(TypedDict):
    document_id: str
    document_revision: str
    url: str
    product_ids: list[int]
    evidence_product_id: int
    table_header: NotRequired[str]
    table_text: NotRequired[str]
    scope_note: NotRequired[str]
    qualifications: NotRequired[list[Qualification]]
    qualification_required: NotRequired[bool]
    warranty_terms: NotRequired[bool]
    warranty_procedure: NotRequired[bool]
    product_models: NotRequired[list[str]]
    supporting_documents: NotRequired[list[SupportingDocument]]
    conditional_certificate: NotRequired[bool]
    compatibility_iot: NotRequired[bool]
    title: NotRequired[str]


def _conditions(sources: list[dict[str, Any]]) -> list[Qualification]:
    return [
        Qualification(
            quote=s["quote"], page=s["page"], chunk_id=s["chunk_id"], lang=s["lang"]
        )
        for s in sources
    ]


@dataclass(frozen=True)
class CitationSources:
    """A request's current titles and links, with this generation's verified anchors."""

    snapshot: Snapshot
    lang: str
    anchors: dict[str, Any]

    def _support(
        self, binding: dict[str, Any], chunk: str, page: int, owner: int
    ) -> SupportingDocument:
        document = self.snapshot.documents[binding["document_id"]]
        return {
            "chunk_id": chunk,
            "document_id": binding["document_id"],
            "document_revision": binding["document_revision"],
            "doc_url": document["url"],
            "title": _document_title(document, self.lang),
            "page": page,
            "evidence_product_id": owner,
        }

    def _hs3(self, proof: dict[str, Any]) -> list[SupportingDocument]:
        refs = proof["source_documents"]
        return [
            self._support(refs["datasheet"], DATA_MODELS, 2, proof["product_id"]),
            self._support(refs["manual"], MANUAL_MODEL, 18, proof["product_id"]),
        ]

    def permit(
        self,
        association: dict[str, Any],
        product_ids: list[int],
        proof: dict[str, Any],
        text: str,
    ) -> Permit | None:
        """Require the entire set of ancillary sources before returning a citation."""
        owner = association["product_id"]
        did = str(association["document_id"])
        result: Permit = {
            "document_id": did,
            "document_revision": str(association["document_revision"]),
            "url": str(association["url"]),
            "product_ids": product_ids,
            "evidence_product_id": owner,
        }
        title = _document_title(self.snapshot.documents[did], self.lang)
        if title:
            result["title"] = title

        basis = proof.get("basis")
        if basis == "matrix_reference":
            self._matrix(result, proof["matrix_reference"], owner)
        elif basis == "compatibility_inverter":
            relation = proof["compatibility_inverter"]
            result["supporting_documents"] = [
                self._support(
                    relation["support_document"],
                    relation["axis_chunk_id"],
                    2,
                    relation["inverter_id"],
                )
            ]
            note = inverter_condition(relation["base_text"])
            if note:
                base = relation["base_scope"]["compatibility_series"]
                anchor = self.anchors[base["table_chunk_id"]]
                original = next(
                    (
                        s
                        for s in anchor["axis_source"]
                        if " ".join(s["text"].splitlines())
                        == " ".join(relation["base_text"].splitlines()[2:])
                    ),
                    None,
                )
                if original is None:
                    return None
                result["qualifications"] = [
                    Qualification(
                        quote=note,
                        page=relation["source_page"],
                        chunk_id=original["chunk_id"],
                        lang=relation["lang"],
                    )
                ]
        elif basis == "compatibility_iot":
            relation = proof["compatibility_iot"]
            result["qualifications"] = [
                Qualification(
                    quote=iot_condition(
                        self.anchors[physical_key(relation[key])]["row_text"], page
                    ),
                    page=page,
                    chunk_id=relation[key],
                    lang="en",
                )
                for key, page in (("first_chunk_id", 7), ("second_chunk_id", 9))
            ]
            result["compatibility_iot"] = True
            result["supporting_documents"] = [
                self._support(association, relation["second_chunk_id"], 9, owner)
            ]
        elif basis == "compatibility_esa":
            self._esa(result, proof["compatibility_esa"], association)
        elif basis == "hs3_conditional_certificate":
            relation = proof["hs3_conditional_certificate"]
            result["conditional_certificate"] = True
            result["product_models"] = [relation["model"]]
            result["supporting_documents"] = self._hs3(relation)
        elif basis in ("warranty_terms", "warranty_procedure"):
            result["product_models"] = [
                str(self.snapshot.products[pid].get("model", "")) for pid in product_ids
            ]
            if basis == "warranty_procedure":
                result["scope_note"] = CONDITIONAL_CLAIMS_NOTE
                result["warranty_procedure"] = True
            else:
                value = proof["warranty_scope"]
                rendered = terms_text(value, proof["source_chunk_ids"])
                if rendered is None or rendered[0] != text:
                    return None
                result["qualifications"] = _conditions(rendered[1])
                result["warranty_terms"] = True
                if value.get("policy", {}).get(
                    "format"
                ) == "hs3_series_standard_warranty" and {
                    "datasheet",
                    "manual",
                }.issubset(value.get("source_documents", {})):
                    result["supporting_documents"] = self._hs3(value)

        projection = proof.get("table_projection", {})
        if isinstance(projection, dict) and projection.get("footnote_sources"):
            result["qualifications"] = _conditions(projection["footnote_sources"])
        if "qualifications" in result:
            result["qualification_required"] = True
        return result

    def _matrix(self, result: Permit, reference: dict[str, Any], owner: int) -> None:
        if "manual" in reference:
            manual = reference["manual"]
            result["supporting_documents"] = [
                self._support(manual, manual["chunk"], manual["page"], owner)
            ]
            result["qualifications"] = [
                Qualification(
                    quote=c.quote, page=c.page, chunk_id=c.chunk_id, lang=c.lang
                )
                for c in lynx_conditions(reference)
            ]
        sheet = reference.get("sheet")
        if sheet:
            document = self.snapshot.documents[sheet["document_id"]]
            result["supporting_documents"] = [
                self._support(document, sheet[key], page, owner)
                for page, key in ((1, "cover_chunk_id"), (2, "model_chunk_id"))
            ]

    def _esa(
        self, result: Permit, relation: dict[str, Any], association: dict[str, Any]
    ) -> None:
        support = relation["support_document"]
        inverter = relation["inverter_id"]
        sources = [self._support(support, esa.AXIS, 4, inverter)]
        if self.snapshot.products[relation["device_id"]]["model"] == "GMK330":
            result["qualifications"] = [
                Qualification(quote=note, page=35, chunk_id=esa.MANUAL_METER, lang="en")
                for note in (esa.METER_CT, esa.METER_PARALLEL)
            ]
            sources.append(self._support(support, esa.MANUAL_METER, 35, inverter))
        else:
            result["qualifications"] = [
                Qualification(quote=esa.IOT_9, page=9, chunk_id=esa.P9, lang="en"),
                Qualification(quote=esa.IOT_13, page=13, chunk_id=esa.P13, lang="en"),
            ]
            sources.append(
                self._support(association, esa.P13, 13, association["product_id"])
            )
        result["supporting_documents"] = sources
