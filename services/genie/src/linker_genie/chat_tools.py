"""Read-only, publication-scoped tools shared by chat shortcuts and DeepSeek."""

from __future__ import annotations

import re
from dataclasses import dataclass, field
from typing import Any, Literal

from linker_genie import jev, knowledge, parts, solution, timing
from linker_genie.abilities import Abilities
from linker_genie.chat_cards import ORIGIN as ORIGIN
from linker_genie.chat_cards import comparison_table, prefill_summary, product_specs
from linker_genie.chat_cards import display_value as display_value
from linker_genie.chat_cards import public_url as public_url
from linker_genie.chat_conditions import MatrixQuestion
from linker_genie.chat_documents import FileRequest, title
from linker_genie.chat_report import report_summary as report_summary
from linker_genie.parts_uploads import photo_source
from linker_genie.prefill import stated_size_hint
from linker_genie.publication import PublicationClient, PublicationUnavailable, Snapshot
from linker_genie.routing.contract import Route
from linker_genie.schema import AttachmentReading, Locale, PageContext, TurnMessage
from linker_genie.storeapi import StoreVocabulary

type Json = dict[str, Any]
COMPARE = {"en": "Compare models", "de": "Modelle vergleichen"}
ENGINEER = {"en": "Ask an engineer", "de": "Technikteam fragen"}
# Keep earlier backup prompts actionable when a customer revisits a saved answer.
BACKUP = {"en": "Built-in backup", "de": "Integrierter Ersatzstrom (4-Pol-STS)"}
BRANDS = {"saj", "goodwe", "pylontech", "sungrow", "huawei", "deye", "ecoflow"}


# Reviewed editions. Page 1 lists the CHS2 series and the built-in STS
# feature. The model list is the scoped anchor, not a compatibility verdict.
_CHS2_PAGES = {
    "2e4e566cf46d-p1-0a4c169b": "2e4e566cf46d3ed094a59335386827348bec79ae10d71116fde8d1deb8b3c9d3",
    "6f3b2db569cc-p1-bff850b9": "6f3b2db569ccaadccad5dc4c2aef5801213f1586c3aee50db507bf4b04744c25",
    "bd64908d87dd-p1-0a4c169b": "bd64908d87dd1dab007f3b0bbbff0b817cd4390212bfc0ebcd2a28b600907fa7",
}


def untag(text: str) -> str:
    return re.sub(r"\[n\d+=([^\]]+)\]", r"\1", text)


@dataclass
class Desk:
    lang: Locale
    question: str
    page: PageContext
    permission: Snapshot
    authority: PublicationClient
    abilities: Abilities
    vocabulary: StoreVocabulary
    history: list[Json]
    fresh: list[AttachmentReading]
    prior: list[AttachmentReading]
    draft: list[Json]
    knowledge_search: knowledge.KnowledgeSearch
    planning_context: Json | None = None
    user_context: str | None = field(default=None, repr=False)
    sees_prices: bool = False
    brand_products: Json | None = None
    intent: jev.Reading | None = None
    prices: dict[int, Json] = field(default_factory=dict)
    calls: list[Json] = field(default_factory=list)
    file_request: FileRequest | None = None
    condition_request: MatrixQuestion | None = None
    correction: Route | None = None
    selection_ids: frozenset[int] | None = None
    clock: timing.Timing = field(default_factory=timing.Timing)
    rated_reference: str | None = None

    def wording(self, en: str, de: str) -> str:
        return de if self.lang == "de" else en

    def toolset(self) -> list[Any]:
        return [
            self.search_ci_products,
            self.compare_ci_products,
            self.check_compatibility_and_docs,
            self.build_configurator_prefill,
            self.match_bom_or_nameplate,
            self.open_b2b_handoff_or_draft_inquiry,
        ]

    def read(self, name: str, **arguments: Any) -> Json:
        ability = "linker/" + name
        if name not in {"check-compatibility", "inquiry-status"}:
            arguments["lang"] = self.lang
        with self.clock.phase(timing.call_key(ability)):
            payload = self.abilities.run(ability, arguments, self.user_context)
        self.calls.append(
            {"name": ability, "arguments": arguments, "ok": True, "result": payload}
        )
        return dict(payload)

    def classify(self, reader: jev.Jev) -> None:
        """Use the established Jev intent channel only for open-ended requests."""
        recent = [
            (
                m["role"],
                " ".join(p["text"] for p in m["parts"] if p.get("type") == "text"),
            )
            for m in self.history
        ]
        state = jev.page_state(self.page.type, None, self.page.title)
        self.intent = reader.read(self.question, state, recent)

    def inquiry_status(self) -> str:
        if not self.user_context:
            return self.wording(
                "Please sign in to check your inquiries.",
                "Melden Sie sich bitte an, um Ihre Anfragen einzusehen.",
            )
        current = self.read("inquiry-status")
        if current.get("error"):
            return self.wording(
                "Please sign in again to check your inquiries.",
                "Bitte melden Sie sich erneut an, um Ihre Anfragen einzusehen.",
            )
        labels = {
            "inquiry-received": self.wording("Inquiry received", "Anfrage eingegangen"),
            "quotation-issued": self.wording(
                "Quotation in preparation", "Angebot in Vorbereitung"
            ),
            "completed": self.wording("Completed", "Abgeschlossen"),
            "cancelled": self.wording("Cancelled", "Storniert"),
        }
        statuses = []
        for row in current.get("inquiries", []):
            status = row.get("status", "")
            label = labels.get(status, row["status_label"])
            if status == "quotation-issued" and row.get("quotation_number"):
                label = (
                    self.wording("Quotation expired", "Angebot abgelaufen")
                    if row.get("quotation_expired") is True
                    else self.wording("Quotation issued", "Angebot ausgestellt")
                )
            statuses.append(f"#{row['number']} · {label}")
        return "\n\n".join(statuses) or self.wording(
            "No inquiries were found in your account.",
            "In Ihrem Konto liegen noch keine Anfragen vor.",
        )

    def backup_followup(self) -> Literal["backup", "why"] | None:
        """Interpret a short question only in the last server-committed exchange."""
        options = {topic.casefold() for topic in BACKUP.values()}
        options.update({"4-pol-sts", "integrierter ersatzstrom"})

        def normalize(text: str) -> str:
            return text.strip().casefold().rstrip("?! .")

        question = normalize(self.question)
        if question in options:
            return "backup"
        if question not in {"why", "warum", "wieso"} or len(self.history) < 2:
            return None
        previous, answer = self.history[-2:]
        if (
            previous["role"] == "user"
            and answer["role"] == "assistant"
            and any(
                part.get("type") == "tool-check_compatibility_and_docs"
                for part in answer["parts"]
            )
            and any(
                part.get("type") == "text" and normalize(part["text"]) in options
                for part in previous["parts"]
            )
        ):
            return "why"
        return None

    def switching_page(self, hits: list[Json], ids: list[int]) -> Json | None:
        """Only a current, authorized model on the reviewed page can support this note."""
        wanted = {self.permission.canonical(pid) for pid in ids}
        fallback = None
        for hit in hits:
            sha = _CHS2_PAGES.get(hit["chunk_id"])
            doc = self.permission.documents.get(hit.get("document_id", ""))
            if (
                not sha
                or not doc
                or (
                    doc["blob_sha256"] != sha
                    or hit.get("page") != 1
                    or hit.get("document_revision") != doc["document_revision"]
                    or hit.get("doc_url") not in (doc["url"], *doc.get("aliases", []))
                )
            ):
                continue
            for pid in hit.get("product_ids", []):
                if pid not in wanted or pid not in doc["product_ids"]:
                    continue
                model = self.permission.products[pid]["model"]
                if model.startswith("CHS2-") and model in hit["text"]:
                    if str(doc.get("lang", "")).lower()[:2] == self.lang:
                        return hit
                    fallback = fallback or hit
        return fallback

    def previous_ids(self, *, include_documents: bool = False) -> list[int]:
        """Use the last committed selection, never an older list across a topic change."""
        if not self.history or self.history[-1].get("role") != "assistant":
            return []
        for part in reversed(self.history[-1]["parts"]):
            if (
                include_documents
                and part.get("type") == "tool-check_compatibility_and_docs"
            ):
                ids = list((part.get("input") or {}).get("product_ids") or [])
            elif part.get("type") in (
                "tool-search_ci_products",
                "tool-compare_ci_products",
                "tool-match_bom_or_nameplate",
            ):
                output = part.get("output") or {}
                ids = [
                    p["product_id"]
                    for p in (output.get("items") or output.get("models") or [])
                ]
            else:
                continue
            self.permission.require_products(ids)
            return ids[:4]
        return []

    def product(self, row: Json, quantity: int = 1) -> Json:
        pid = int(row.get("product_id") or row["id"])
        self.permission.require_products([pid])
        native = self.permission.products[self.permission.canonical(pid) or pid]
        commerce = row.get("commerce") or {}
        visible = bool(
            self.user_context
            and self.sees_prices
            and commerce.get("price_visible") is True
            and not commerce.get("price_reason")
        )
        if visible:
            # Model inputs never include price amounts. Only the UI receives this projection.
            self.prices[pid] = {
                k: str(commerce[k]) for k in ("price", "price_line") if commerce.get(k)
            }
        sheet = row.get("datasheet_url") or next(
            (
                d.get("url")
                for d in row.get("documents", [])
                if d.get("type") == "datasheet"
            ),
            "",
        )
        sheet = public_url(sheet)
        if sheet:
            self.permission.require_urls([sheet])
        return {
            "product_id": pid,
            "title": str(row["title"]),
            "device_class": (row.get("facts") or {}).get("device_class", ""),
            "sku": row.get("sku") or native.get("sku") or "",
            "model": row.get("model") or native.get("model") or row["title"],
            "brand": row.get("brand") or native.get("brand") or "",
            "url": public_url(row["url"]),
            "image_url": public_url(row.get("image_url")),
            "datasheet_url": sheet,
            "key_specs": product_specs(row.get("facts") or {}, self.lang),
            "draft_action_payload": {"product_id": pid, "quantity": quantity},
            "in_stock": commerce.get("in_stock") is True,
            "rfq_only": commerce.get("rfq_only") is True,
            "price_visible": visible,
        }

    def search_ci_products(
        self,
        query: str = "",
        product_id: int | None = None,
        application: Literal["commercial", "home"] | None = None,
    ) -> Json:
        """Find products by bare brand, exact SKU or model. Prefer C&I unless the customer specifies home use."""
        key = query.strip().lower()
        pid = product_id or (self.page.product_id if not key else None)
        if self.correction and self.correction.calls:
            search = dict(self.correction.calls[0].arguments)
            search["limit"] = 3
            rows = self.read("search-products", **search).get("qualified", [])
            if search.get("device_class") and not self.correction.answer:
                # Woo keeps unknowns for a single equality filter. An explicit
                # category request may only present a positively identified match.
                rows = [
                    row
                    for row in rows
                    if (row.get("facts") or {}).get("device_class")
                    == search["device_class"]
                ]
            if self.selection_ids is not None:
                rows = [
                    row
                    for row in rows
                    if self.permission.canonical(row["product_id"])
                    in self.selection_ids
                ]
        elif self.brand_products is not None and key == self.question.casefold():
            # The authenticated WP proxy ran this ability in the caller's current
            # session and sent the result together with its permission snapshot.
            rows = self.brand_products.get("qualified", [])
            self.calls.append(
                {
                    "name": "linker/search-products",
                    "arguments": {"brand": key, "lang": self.lang, "limit": 3},
                    "ok": True,
                    "result": self.brand_products,
                }
            )
        elif pid:
            rows = [self.read("get-product", product_id=pid)]
        else:
            args: Json = {"limit": 3}
            if key:
                args["brand" if key in BRANDS else "text"] = key
            if application:
                args["application"] = application
            rows = self.read("search-products", **args).get("qualified", [])
        items = [
            self.product(row)
            for row in rows[:3]
            if row.get("title") and public_url(row.get("url"))
        ]
        return {
            "items": items,
            "follow_ups": [COMPARE[self.lang], ENGINEER[self.lang]]
            if len(items) > 1
            else [ENGINEER[self.lang]],
        }

    def compare_ci_products(self, product_ids: list[int]) -> Json:
        """Compare two to four current catalogue IDs from this conversation."""
        ids = list(dict.fromkeys(product_ids))
        self.permission.require_products(ids)
        if not 2 <= len(ids) <= 4 or len(
            {self.permission.canonical(i) for i in ids}
        ) != len(ids):
            return {"models": [], "rows": []}
        result = self.read("compare-products", product_ids=ids)
        table = comparison_table(result, ids, self.permission, self.lang)
        if not self.backup_followup():
            table["follow_ups"] = [ENGINEER[self.lang]]
        return table

    def check_compatibility_and_docs(
        self, query: str, product_ids: list[int] | None = None
    ) -> Json:
        """Find engineering evidence for a specific question or check an inverter/battery pair. Only state a release if the verdict confirms it."""
        ids = list(
            dict.fromkeys(
                product_ids or ([self.page.product_id] if self.page.product_id else [])
            )
        )[:4]
        if not ids and self.page.draft_ids:
            ids = self.page.draft_ids[:4]
        self.permission.require_products(ids)
        summary = ""
        if len(ids) >= 2:
            # For a set of alternatives, check the first two explicitly. The
            # ability identifies the pair or returns unknown, never a group verdict.
            pair_ids = ids[:2]
            pair = self.read("check-compatibility", product_ids=pair_ids)
            labels = {
                "released": self.wording(
                    "This pairing is documented.", "Diese Kombination ist freigegeben."
                ),
                "released_with_accessory": self.wording(
                    "This pairing needs an accessory.",
                    "Diese Kombination erfordert Zubehör.",
                ),
                "not_released": self.wording(
                    "This pairing is not approved.",
                    "Diese Kombination ist nicht freigegeben.",
                ),
                "unknown": self.wording(
                    "I could not verify this pairing.",
                    "Ich konnte diese Kombination nicht bestätigen.",
                ),
            }
            summary = " ".join(
                [
                    " + ".join(
                        self.permission.products[self.permission.canonical(pid) or pid][
                            "model"
                        ]
                        for pid in pair_ids
                    )
                    + " ·",
                    labels[pair["verdict"]],
                    *[c[self.lang] for c in pair.get("conditions", [])],
                ]
            )
        arguments: Json = {"query": query[:500], "lang": self.lang, "product_ids": ids}
        try:
            with self.clock.phase("knowledge"):
                payload = self.knowledge_search.search(
                    arguments,
                    snapshot=self.permission,
                    doc_types=self.file_request.kinds
                    if self.file_request
                    else ("compatibility",)
                    if self.condition_request
                    else None,
                    separate_files=self.file_request is not None,
                    clock=self.clock,
                )
        except knowledge.KnowledgeUnavailable:
            # A generation mismatch must never grant access to stale passages.
            # Keep independently verified Woo results only if still current.
            self.authority.validate(self.permission)
            self.calls.append(
                {
                    "name": knowledge.NAME,
                    "arguments": arguments,
                    "ok": False,
                    "result": {"error": "index_unavailable"},
                }
            )
            return {
                "summary": self.wording(
                    "I couldn’t verify this in the engineering documents. Please confirm the requirements with our team.",
                    "Ich konnte das in den technischen Unterlagen nicht bestätigen. Bitte klären Sie die Anforderungen mit unserem Team.",
                ),
                "citations": [],
            }
        self.calls.append(
            {
                "name": knowledge.NAME,
                "arguments": arguments,
                "ok": True,
                "result": payload,
            }
        )
        hits = payload.get("hits", [])
        if self.file_request:
            hits = self.file_request.pages(hits, self.permission, self.lang)
            missing = [
                title(k, self.lang)
                for k in self.file_request.kinds
                if not any(h["doc_type"] == k for h in hits)
            ]
            if missing:
                files = ", ".join(missing)
                summary = self.wording(
                    f"I couldn’t verify the requested file ({files}). Please ask our team for the correct edition.",
                    f"Ich konnte die gewünschte Datei ({files}) nicht bestätigen. Bitte fragen Sie unser Team nach der passenden Ausgabe.",
                )
            if self.file_request.kinds == ("certificate",) and not hits:
                # The request names a specific standard, but the catalogue
                # has no verified document supporting a numerical claim.
                summary = self.wording(
                    "I couldn’t verify the requested transport test report for this model. Please ask our engineering team for the exact report.",
                    "Für dieses Modell konnte ich den angefragten UN-Prüfbericht nicht bestätigen. Bitte fragen Sie unser Technikteam nach dem passenden Bericht.",
                )
        if self.condition_request:
            answer = self.condition_request.answer(hits, self.permission, self.lang)
            if not answer:
                return {
                    "summary": self.wording(
                        "I couldn’t confirm all the conditions for this pairing in the current documents. Please ask our engineering team.",
                        "Ich konnte nicht alle Bedingungen für diese Kombination in den aktuellen Unterlagen bestätigen. Bitte fragen Sie unser Technikteam.",
                    ),
                    "citations": [],
                    "follow_ups": [ENGINEER[self.lang]],
                }
            summary, matrix, manual = answer
            hits = [matrix, manual]
        backup = (
            None
            if self.file_request or self.condition_request
            else self.backup_followup()
        )
        if backup:
            page_one = self.switching_page(hits, ids)
            if page_one:
                hits = [page_one, *[h for h in hits if h is not page_one]]
                status = self.wording(
                    "Page 1 of the CHS2 series datasheet lists a built-in STS function. Please have the engineering team confirm whether your configuration uses four-pole switching.",
                    "Seite 1 des CHS2-Datenblatts nennt eine integrierte Umschaltfunktion (STS). Bitte lassen Sie vom Technikteam prüfen, ob Ihre Konfiguration vierpolig umschaltet.",
                )
            else:
                status = self.wording(
                    "I could not confirm built-in backup from the documents I found. Please ask our engineers to check the exact model and switch.",
                    "Mit den gefundenen Unterlagen kann ich integrierten Ersatzstrom nicht belegen. Bitte lassen Sie Modell und Umschalter vom Technikteam prüfen.",
                )
            summary = (status + " " + summary).strip()
        citations = []
        seen: set[str] = set()
        for hit in hits:
            url = public_url(hit.get("doc_url"))
            page = hit.get("page")
            if not url or not isinstance(page, int) or page < 1:
                continue
            self.permission.require_urls([url])
            page_url = f"{url.split('#')[0]}#page={page}"
            if page_url in seen:
                continue
            seen.add(page_url)
            citations.append(
                {
                    "chunk_id": hit["chunk_id"],
                    "title": hit["title"],
                    "doc_type": hit["doc_type"],
                    "page": page,
                    "page_url": page_url,
                    "section": hit.get("section") or "",
                    "excerpt": untag(hit["text"]),
                }
            )
            if len(citations) == 3:
                break
        result: Json = {"summary": summary, "citations": citations}
        if backup or (self.file_request and not citations):
            result["follow_ups"] = [ENGINEER[self.lang]]
        return result

    def build_configurator_prefill(self) -> Json:
        """Read the customer's current saved project or pass only their stated sizes to the configurator."""
        messages = self.customer_messages()
        fields = stated_size_hint([m.content for m in messages])
        size = self.read("size-hint", **fields)
        if self.page.solution_id:
            saved = self.read("read-solution", solution_id=self.page.solution_id)
            if saved.get("error") == "login_required":
                summary = self.wording(
                    "Please sign in to see your saved solution.",
                    "Melden Sie sich an, um Ihre gespeicherte Lösung anzusehen.",
                )
            else:
                summary = untag(solution.view(saved, self.lang).get("text", ""))
        elif self.page.planning_project_id:
            summary = report_summary(
                self.planning_context, self.page, self.lang, self.question
            )
        else:
            summary = prefill_summary(fields, self.lang)
        return {"url": public_url(size.get("configurator_url")), "summary": summary}

    def customer_messages(self) -> list[TurnMessage]:
        return [
            TurnMessage(
                role="user", content=" ".join(p.get("text", "") for p in m["parts"])
            )
            for m in self.history
            if m.get("role") == "user"
        ] + [TurnMessage(role="user", content=self.question)]

    def match_bom_or_nameplate(self) -> Json:
        """Match actual customer attachment readings or a pasted list. Never estimate a missing quantity or model."""
        vocabulary = self.vocabulary.get(self.permission)
        messages = self.customer_messages()
        source = parts.find(messages, self.fresh, self.prior, vocabulary)
        if source is None:
            source = photo_source(self.fresh, vocabulary, len(messages) - 1)
        matched = parts.build(source, messages, vocabulary)
        ids = {r.product_id for r in matched.rows if r.product_id is not None}
        self.permission.require_products(list(ids))
        excluded = ids.difference(self.permission.catalogue_for(self.lang))
        items = []
        if preview := matched.preview:
            for entry in preview.items:
                pid = entry.product_id
                if pid in excluded:
                    continue
                row = self.read("get-product", product_id=pid)
                if row.get("product_id") != pid:
                    raise PublicationUnavailable("unexpected_parts_product")
                if row.get("title") == row.get("url") == "":
                    # Woo returns an empty record for a page it cannot publish.
                    excluded.add(pid)
                    continue
                if not row.get("title") or not public_url(row.get("url")):
                    raise PublicationUnavailable("invalid_parts_product")
                items.append(
                    {**self.product(row, entry.quantity), "quantity": entry.quantity}
                )
        matched = matched.without_products(excluded, vocabulary)
        unmatched = [
            r.text for r in matched.rows if r.status not in ("matched", "skipped")
        ]
        needs_count = [r.text for r in matched.rows if r.needs_quantity]
        if matched.unreadable:
            unmatched.extend(
                r.name for r in self.fresh if r.kind == "list" and r.failed
            )

        incomplete = matched.truncated or matched.unreadable
        if unmatched or incomplete:
            for product in items:
                product.pop("draft_action_payload", None)
        count = len(items)
        summary = (
            self.wording(
                "Please check the matching models and quantities before adding them to your solution draft.",
                "Bitte prüfen Sie die Modelle und Mengen, bevor Sie sie zum Lösungsentwurf hinzufügen.",
            )
            if count
            else self.wording(
                "I could not match the list reliably. Please check the model numbers.",
                "Ich konnte die Liste nicht eindeutig zuordnen. Bitte prüfen Sie die Modellnummern.",
            )
        )
        if matched.phases is not None or incomplete or unmatched:
            summary = parts.summary(matched, self.lang, offer=not unmatched)
        if excluded:
            review = self.wording(
                "I can’t verify every item in this language. Check the marked rows and send the full list again, or ask an engineer.",
                "Ich kann nicht alle Positionen in dieser Sprache bestätigen. Bitte prüfen Sie die markierten Zeilen und senden Sie die vollständige Liste erneut oder fragen Sie unser Technikteam.",
            )
            summary = (
                f"{summary} {review}"
                if incomplete or needs_count or matched.phases is not None
                else review
            )
        return {
            **({"follow_ups": [ENGINEER[self.lang]]} if excluded else {}),
            "summary": summary,
            "items": items,
            "unmatched": unmatched,
            "truncated": incomplete,
            **({"quantity_required": needs_count} if needs_count else {}),
        }

    def open_b2b_handoff_or_draft_inquiry(
        self, kind: Literal["handoff", "inquiry"] = "handoff"
    ) -> Json:
        """Offer a human review or a draft inquiry. The customer must submit the form."""
        if kind == "inquiry" and self.draft:
            return {
                "kind": "inquiry",
                "summary": self.wording(
                    "Review the products and quantities before you submit your inquiry.",
                    "Prüfen Sie die Produkte und Mengen, bevor Sie Ihre Anfrage senden.",
                ),
            }
        return {
            "kind": "handoff",
            "summary": self.wording(
                "Would you like our engineering team in Barleben to review your project?",
                "Soll unser Technikteam in Barleben Ihr Projekt prüfen?",
            ),
        }
