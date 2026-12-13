"""Resolve simple requests for a file. Technical questions stay on the question route."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any

from linker_genie.manual_opening import chapter
from linker_genie.publication import Snapshot

type Json = dict[str, Any]

LIBRARY_PROMPTS = {
    "find the datasheet and installation manual for an inverter or battery model",
    "datenblatt und installationshandbuch für ein wechselrichter- oder speichermodell finden",
}
_FILE = re.compile(
    r"\b(?P<negative>(?:not|without|no|kein(?:e[ns]?)?|ohne|nicht)\s+(?:(?:the|das|die|a)\s+)?)?"
    r"(?:(?P<sheet>data[ -]?sheets?|datenblatt|datenblätter)|(?:installation |user |operating |product )?manuals?|(?:installation|user) guides?|"
    r"(?:installations|benutzer)?handbuch|(?:installations|bedienungs|betriebs|montage)anleitung)\b",
    re.I,
)
_UN = re.compile(r"\bUN[ _-]*38[.,]3(?!\w|[.,]\d)", re.I)
_REPORT = re.compile(
    r"\b(?:test[ -]?report|report|prüfbericht|testbericht|bericht)\b", re.I
)
_REQUEST_WORDS = frozenset(
    "link send provide find need looking for can could you i my me to the a an please only this exact model specifically its pdf "
    "download where is there get do have of transport document "
    "gibt es ein eine einen der das den für vom zum zu bitte nur speziell genau diese dieses genaue modell "
    "senden können sie mir ich brauche suche möchte wo finde verlinken als".split()
)


def _report_request(text: str) -> bool:
    return bool(_UN.search(text) and _REPORT.search(text))


# A closed list of connecting words keeps requests about limits, settings,
# comparisons and additional models out of the shortcut.
_CONNECTORS = frozenset(
    "a an the my this model sku i would like need want may can could you me show give get send for "
    "please only just download link to online pdf and with installation instructions provide find where is do "
    "wo finde kann ich möchte benötige brauche suche bitte senden schicken zeigen sie mir das den dem eine ein einen "
    "die der des für von dieses modell verlinken als pdf nur und mit installationsanweisungen zum zu".split()
)


def requested_sku(text: str, from_library: bool) -> str | None:
    if len(text) > 480 or not (
        from_library or _FILE.search(text) or _report_request(text)
    ):
        return None
    matches = re.findall(
        r"(?<![\w./+-])DLK-[A-Z0-9][A-Z0-9._/+-]*[A-Z0-9](?![\w/+-]|\.\w)", text, re.I
    )
    return matches[0].upper() if len(matches) == 1 else None


def title(kind: str, lang: str) -> str:
    if kind == "certificate":
        return "UN 38.3-Prüfbericht" if lang == "de" else "UN 38.3 test report"
    if kind == "manual":
        return "Handbuch" if lang == "de" else "manual"
    return "Datenblatt" if lang == "de" else "datasheet"


def named(model: str, text: str) -> re.Match[str] | None:
    return re.search(
        r"(?<![\w./+-])" + re.escape(model) + r"(?![\w/+-]|\.\w)", text, re.I
    )


@dataclass(frozen=True)
class FileRequest:
    pid: int
    model: str
    kinds: tuple[str, ...]
    installation: bool = False

    def query(self, lang: str) -> str:
        terms = " ".join(title(kind, lang) for kind in self.kinds)
        return f"{self.model} {terms}"

    def pages(self, hits: list[Json], permission: Snapshot, lang: str) -> list[Json]:
        """Only a page of this edition permitted for the named product can win."""
        best: dict[str, tuple[tuple[bool, bool, bool, bool], Json]] = {}
        for hit in hits:
            kind = hit.get("doc_type")
            doc = permission.documents.get(hit.get("document_id", ""))
            if (
                not doc
                or kind not in self.kinds
                or doc.get("type") != kind
                or hit.get("document_revision") != doc["document_revision"]
                or hit.get("doc_url") not in (doc["url"], *doc.get("aliases", []))
                or self.pid not in doc["product_ids"]
                or self.pid not in hit.get("product_ids", [])
                or hit.get("evidence_product_id") != self.pid
                or type(hit.get("page")) is not int
                or hit["page"] < 1
            ):
                continue
            if kind == "certificate" and not any(
                _report_request(str(doc.get(key) or ""))
                for key in ("title", "title_de")
            ):
                continue
            entry = (
                chapter(hit.get("section") or "", lang) if kind == "manual" else None
            )
            score = (
                entry == ("installation" if self.installation else "scope"),
                entry is not None,
                bool(named(self.model, hit["text"])),
                str(doc.get("lang", "")).lower()[:2] == lang,
            )
            if kind not in best or score > best[kind][0]:
                best[kind] = (score, hit)
        return [best[k][1] for k in self.kinds if k in best]


def request_for(
    text: str,
    permission: Snapshot,
    *,
    from_library: bool = False,
    previous_pid: int | None = None,
    resolved_sku: tuple[str, int] | None = None,
) -> FileRequest | None:
    if len(text) > 480:
        return None
    positive: set[str] = set()
    negative: set[str] = set()
    for match in _FILE.finditer(text):
        (negative if match["negative"] else positive).add(
            "datasheet" if match["sheet"] else "manual"
        )
    if _report_request(text):
        if positive or negative:
            return None
        positive.add("certificate")
    if not positive and not from_library:
        return None
    if not positive and not negative:
        positive.update(("manual", "datasheet"))
    if not positive or positive & negative:
        return None
    owners = []
    for pid, product in permission.products.items():
        model = str(product.get("model") or "")
        if not model:
            continue
        sku = (
            resolved_sku[0]
            if resolved_sku and resolved_sku[1] == pid
            else product.get("sku")
        )
        for identifier in (model, sku):
            if identifier and (found := named(identifier, text)):
                owners.append((pid, model, found))
                break
    if len(owners) == 1:
        pid, model, found = owners[0]
        rest = text[: found.start()] + " " + text[found.end() :]
        brand = permission.products[pid].get("brand")
        if brand:
            rest = re.sub(r"\b" + re.escape(brand) + r"\b", " ", rest, flags=re.I)
    elif not owners and previous_pid and not from_library:
        canonical = permission.canonical(previous_pid)
        if not canonical or not permission.products[canonical].get("model"):
            return None
        pid, model, rest = canonical, permission.products[canonical]["model"], text
    else:
        return None
    if positive == {"certificate"}:
        words = _REPORT.sub(" ", _UN.sub(" ", rest)).casefold()
        if set(re.findall(r"\w+", words)) - _REQUEST_WORDS:
            return None
        return FileRequest(pid, model, ("certificate",))
    rest = _FILE.sub(" ", rest).casefold()
    if set(re.findall(r"\w+", rest)) - _CONNECTORS:
        return None
    install = bool(
        re.search(
            r"\b(?:installation|installationsanweisungen|installationshandbuch|installationsanleitung|montageanleitung)\b",
            text,
            re.I,
        )
    )
    return FileRequest(pid, model, tuple(sorted(positive)), installation=install)
