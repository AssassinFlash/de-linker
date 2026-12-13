"""The public links shown on this turn and their original tool evidence."""

from __future__ import annotations

import re
from collections.abc import Iterator
from typing import Any

from linker_genie import knowledge
from linker_genie.chat_tools import Desk, public_url
from linker_genie.publication import Snapshot

Json = dict[str, Any]
PAGE_LABEL = re.compile(r"\b(?:page|seite|[ps]\.)\s*([1-9]\d*)\b(?![.,]\d)", re.I)


def bind_references(
    blocks: list[Json], calls: list[Json], links: re.Pattern[str]
) -> None:
    """Resolve the final text against this response, including cards shown after it."""
    targets = product_links(calls)
    pages: dict[str, set[str]] = {}
    for block in blocks:
        if block["type"] == "document":
            targets[block["url"]] = block["ref"]
            pages.setdefault(str(block["page"]), set()).add(block["ref"])
        for sheet in block.get("datasheets", []):
            targets.setdefault(sheet["url"], str(sheet["product_id"]))
    for block in blocks:
        if block["type"] != "text" or block["refs"]:
            continue
        for match in links.finditer(block["text"]):
            url = public_url(match[1] or match[0].rstrip(".,"))
            if url in targets and targets[url] not in block["refs"]:
                block["refs"].append(targets[url])
        # A standalone label such as "(S. 4)" can refer to the card beside it.
        # Two files with the same page number need an explicit link.
        if not block["refs"]:
            for page in dict.fromkeys(PAGE_LABEL.findall(block["text"])):
                if page in pages and len(pages[page]) == 1:
                    block["refs"].extend(pages[page])


def _matches(card: Json, hit: Json) -> bool:
    page = card.get("page")
    return (
        type(page) is int
        and page > 0
        and page == hit.get("page")
        and card.get("label") == hit.get("title")
        and card.get("ref") == hit.get("chunk_id")
        and card.get("url") == f"{hit.get('doc_url')}#page={page}"
    )


def document_card(row: Json, desk: Desk, request: Json) -> Json:
    """Keep only the visible fields, bound to the permit in force when sent."""
    card: Json = {
        "type": "document",
        "ref": row["chunk_id"],
        "label": row["title"],
        "page": row["page"],
        "url": row["page_url"],
        "source": None,
    }
    publication = desk.permission
    for index, call in enumerate(desk.calls):
        if call.get("name") != knowledge.NAME or call.get("ok") is not True:
            continue
        args = call["arguments"]
        if args["query"] != request["query"][:500]:
            continue
        if (
            request.get("product_ids")
            and list(dict.fromkeys(request["product_ids"]))[:4] != args["product_ids"]
        ):
            continue
        wanted = [publication.canonical(pid) for pid in args["product_ids"]]
        for hit in call["result"].get("hits", []):
            if not _matches(card, hit):
                continue
            doc = publication.documents.get(hit.get("document_id", ""))
            owner = hit.get("evidence_product_id")
            if (
                doc
                and owner in doc["product_ids"]
                and (
                    not wanted
                    or set(wanted).intersection(
                        doc["product_ids"], hit.get("product_ids", [])
                    )
                )
                and doc["document_revision"] == hit.get("document_revision")
                and hit["doc_url"] in (doc["url"], *doc.get("aliases", []))
            ):
                card["source"] = {
                    "call": index,
                    "document_id": doc["document_id"],
                    "document_revision": doc["document_revision"],
                    "blob_sha256": doc["blob_sha256"],
                    "product_id": owner,
                    "requested": args["product_ids"],
                    "canonical": wanted,
                }
                if desk.backup_followup() and desk.switching_page(
                    [hit], args["product_ids"]
                ):
                    # The scope anchor lists the models. The reviewed phrase on this
                    # same physical page is not necessarily in the retrieved chunk.
                    call.setdefault("reviewed_pages", {})[row["chunk_id"]] = {
                        "blob_sha256": doc["blob_sha256"],
                        "quote": "Integrierte STS-Funktion"
                        if doc.get("lang") == "de"
                        else "Built-in STS function",
                    }
                return card
    return card


def reviewed_pages(blocks: list[Json], calls: list[Json]) -> Iterator[Json]:
    for card in blocks:
        if card.get("type") != "document":
            continue
        if not verified(card, calls):
            continue
        source = card["source"]
        page = calls[source["call"]].get("reviewed_pages", {}).get(card["ref"])
        if page and page["blob_sha256"] == source["blob_sha256"]:
            yield {
                "chunk_id": card["ref"],
                "url": card["url"],
                "page": card["page"],
                "document_id": source["document_id"],
                "document_revision": source["document_revision"],
                "blob_sha256": page["blob_sha256"],
                "quote": page["quote"],
            }


def verified(card: Json, calls: list[Json]) -> bool:
    """Compare a displayed card with that search, never another page or turn."""
    source = card.get("source")
    if not source:
        return False
    index = source.get("call")
    if type(index) is not int or not 0 <= index < len(calls):
        return False
    call = calls[index]
    if "product_id" in card:
        return _sheet_matches(card, call)
    if (
        call.get("name") != knowledge.NAME
        or not card["ref"].startswith(f"{source['blob_sha256'][:12]}-p{card['page']}-")
        or call.get("ok") is not True
        or call.get("arguments", {}).get("product_ids") != source["requested"]
    ):
        return False
    for hit in call["result"].get("hits", []):
        scope = hit.get("product_ids", [])
        if (
            _matches(card, hit)
            and hit.get("document_id") == source["document_id"]
            and hit.get("document_revision") == source["document_revision"]
            and hit.get("evidence_product_id") == source["product_id"]
            and source["product_id"] in scope
            and (
                not source["canonical"] or set(source["canonical"]).intersection(scope)
            )
        ):
            return True
    return False


def _products(call: Json) -> Iterator[Json]:
    result = call.get("result")
    if call.get("ok") is not True or not isinstance(result, dict):
        return
    if call.get("name") == "linker/search-products":
        yield from result.get("qualified") or []
    elif call.get("name") == "linker/get-product":
        yield result
    elif call.get("name") == "linker/compare-products":
        yield from result.get("products") or []


def product_links(calls: list[Json]) -> dict[str, str]:
    return {
        row["url"]: str(row["product_id"])
        for call in calls
        for row in _products(call)
        if isinstance(row.get("url"), str) and row.get("product_id")
    }


def _sheet_matches(card: Json, call: Json) -> bool:
    for row in _products(call):
        if row.get("product_id") != card["product_id"]:
            continue
        if row.get("datasheet_url") == card["url"]:
            return True
        for doc in row.get("documents", []):
            if (
                doc.get("type") == "datasheet"
                and doc.get("url") == card["url"]
                and doc.get("document_id") == card["source"]["document_id"]
                and doc.get("document_revision") == card["source"]["document_revision"]
            ):
                return True
    return False


def datasheet(item: Json, calls: list[Json], publication: Snapshot) -> Json:
    """A product button links the complete file, without claiming a page."""
    pid, url = item["product_id"], item["datasheet_url"]
    card: Json = {"product_id": pid, "url": url, "source": None}
    owner = publication.canonical(pid)
    for doc in publication.documents.values():
        if (
            doc.get("type") == "datasheet"
            and owner in doc["product_ids"]
            and url in (doc["url"], *doc.get("aliases", []))
        ):
            for index, call in enumerate(calls):
                card["source"] = {
                    "call": index,
                    "document_id": doc["document_id"],
                    "document_revision": doc["document_revision"],
                    "blob_sha256": doc["blob_sha256"],
                }
                if _sheet_matches(card, call):
                    return card
            card["source"] = None
    return card
