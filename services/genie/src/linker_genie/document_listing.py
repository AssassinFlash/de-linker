"""Checked spans in original equipment lists.

A listed type can locate its own source page. It cannot release adjacent model
columns, a rating, compatibility approval or a certification conclusion. Each
review covers one authored type list, its section, page and original PDF. The
current product has to match an exact token inside the selected span.
"""

from __future__ import annotations

import hashlib
import json
import re
from collections.abc import Mapping, Sequence
from typing import Any, NamedTuple


class Listing(NamedTuple):
    digest: str
    purpose: str
    start: int
    end: int
    label: str


# fmt: off
REGISTER = {
    "b22397c80c65-p3-f1ca5a5a": Listing("38af8ff99ef4c3e773525de42b8534e4fbc0c0a1a5451fa94f90f241f7914518", "certificate", 48, 57, "Type designation"),
    "b22397c80c65-p4-5e33fc8d": Listing("49d80ba69b5c8ee0f04b6dabe46f1b788dfd285a4b0f7c925a8f85703d7ef2da", "certificate", 61, 70, "Type designation"),
    "6f58212c171d-p4-a2a26221": Listing("1ece9469bf1f12d06040e88148c647dec0e682427b28b462d87a92323e9292c9", "certificate", 102, 133, "PV inverter family"),
    "c60941582675-p1-e4fb7fec": Listing("20e15aee9c36ef990031e29f358c5eafd02f26b92ff06b7be85aecb3118ad24c", "certificate", 755, 788, "Power generating unit type"),
    "0af4212d59c3-p1-781319ef": Listing("90b39f302eebbd027c34f655aa8dfa27db215efcc2404874afa39141105675b1", "certificate", 3, 137, "CB test certificate model"),
    "dd4e40ef588d-p2-8cfa3f27": Listing("8efac2d48304c20e9282383b628301dfa53da9cd4b5551c9aa3cbd4a0a237b83", "certificate", 180, 307, "Test report reference model"),
    "ebe5ddd559c2-p2-cb2aa838": Listing("43593e77a84fa9afa6ffe7016c56e0b7669e1e603f016a35a50901fc6ae8e15e", "certificate", 165, 290, "Type designation"),
    "7a43b31b355a-p2-6e1130fd": Listing("5af9e150d8664970f9603ac81f373c659e3f181e3ca79e0f86267e84e8986a22", "certificate", 165, 290, "Type designation"),
    "c389a75df5c0-p2-b297d0d9": Listing("a52bea2ab7ddf94edc9c15562a0e81ffb9dc0c5cacfb9a56c1cfb23325b578a0", "certificate", 23, 34, "Generating unit type"),
    "655affd44e9c-p4-a14f73e4": Listing("a369231dfb9c03b51772ab64f1b40d8f5525fb246a1c54e06a4a61b1b2fcddfb", "certificate", 47, 58, "Test model at approximately 85° network impedance"),
    "d19a14be1609-p1-ceca1c51": Listing("81920f297883113a53fdcf0f234d38e1157350bde07f23f07fa690d4d7d828da", "certificate", 255, 298, "Type designation (engineering samples)"),
    "40b206d02b1c-p1-bd6f19b8": Listing("030c31e3e490b8efb15156c19b7eb6442d36630d261efb6f269eaf4f84a1f9d4", "certificate", 272, 329, "Type designation (specimen only)"),
    "980c8e662600-p2-7a475243": Listing("bde02074143f4776cb080966768b8df6176389e724977f551911236e1230ce97", "certificate", 237, 284, "Battery type designation"),
    "2ef880e743ad-p1-8bd63c03": Listing("73f8b3d3e1f140994c8e39a542930fc7ac04dbdefb7e1d5ffd13547bbec34975", "certificate", 164, 207, "EU declaration model"),
    "70b360058411-p1-eaed5e53": Listing("4443763015d2c349d2ba9dd79f3a7a55c647e4326e201e369fb46de1f614c8b7", "manual", 2, 81, "Maintenance manual model"),
    "8a8ccff3ef4a-p32-e5cb6c39": Listing("9b8a2826e6ce3a263e42c8ddcc22d9e616336c626f344d2b9ed2c73c53bd67f0", "manual", 95, 106, "Modell im Abschnitt zur parallelen Vernetzung"),
    "8a8ccff3ef4a-p33-c4c2e0bb": Listing("0acf191e18dd216b41c80b16c763aa52d5b7e0adcf32a106d9ec1b82efb051bf", "manual", 330, 373, "Modell im Abschnitt zur parallelen Vernetzung"),
    "0645c1ec940d-p30-70ad436b": Listing("c7c45735543c5d23ef3b0c91f1766b32ba6c2693444ecb6784ac1ba1d97c2228", "manual", 87, 98, "Model in parallel networking section"),
    "0645c1ec940d-p31-d821a28f": Listing("daf952541b913faca27181cb2819dd5b2f2ac57c54d87f09f6d329cd28ace0d0", "manual", 297, 340, "Model in parallel networking section"),
    "6d8712bf4381-p22-5b14600d": Listing("823c9d9393c7ac69faed05dd458f03d571f7272200cb135231db7e2e3c9043fe", "manual", 29, 40, "Model in system overview"),
    "29670fafb05d-p1-5ab839d7": Listing("6d215caf84c2173d27dd01353622bd7536ec2982e6da629c859e3f6bed5ab278", "manual", 76, 86, "Rechargeable Li-ion Battery System"),
}
# fmt: on


def listing(
    source: Mapping[str, Any], sha: str, model: str, current_type: str
) -> tuple[str, str] | None:
    cid = source.get("chunk")
    if not isinstance(cid, str):
        return None
    checked = REGISTER.get(cid)
    if checked is None or current_type != checked.purpose or not model:
        return None
    fields = [
        sha,
        cid,
        source.get("kind"),
        source.get("page"),
        source.get("text"),
        source.get("section"),
        source.get("headings"),
        source.get("table"),
    ]
    if (
        hashlib.sha256(json.dumps(fields, ensure_ascii=False).encode()).hexdigest()
        != checked.digest
    ):
        return None
    span = source["text"][checked.start : checked.end]
    # A partial code, including a shorter SKU inside a generation, is never a match.
    if re.search(r"(?<![\w./-])" + re.escape(model) + r"(?![\w./-])", span) is None:
        return None
    text = f"{checked.label} · {model}"
    digest = hashlib.sha256((cid + "\0" + text).encode()).hexdigest()[:16]
    return f"{sha[:12]}-p{source['page']}-listing-{digest}", text


def current_subject(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    sha: str,
) -> tuple[Mapping[str, Any], str] | None:
    """Require one exact current GoodWe association in both directions."""
    dids = scope.get("document_ids")
    if (
        len(product_ids) != 1
        or scope.get("product_ids") != list(product_ids)
        or not isinstance(dids, list)
        or len(dids) != 1
        or not isinstance(dids[0], str)
    ):
        return None
    did = dids[0]
    pid = product_ids[0]
    product = products.get(pid)
    doc = documents.get(did)
    if (
        not product
        or not doc
        or doc.get("blob_sha256") != sha
        or pid not in doc.get("product_ids", [])
        or did not in product.get("documents", [])
        or str(product.get("brand", "")).casefold() != "goodwe"
        or not product.get("product_revision")
        or not doc.get("document_revision")
        or scope.get("associations")
        != [
            {
                "document_id": did,
                "document_revision": doc["document_revision"],
                "product_id": pid,
                "product_revision": product["product_revision"],
                "blob_sha256": sha,
            }
        ]
    ):
        return None
    return product, str(doc.get("role") or doc.get("type", ""))


def valid_listing(
    scope: Mapping[str, Any],
    product_ids: Sequence[int],
    products: Mapping[int, Mapping[str, Any]],
    documents: Mapping[str, Mapping[str, Any]],
    *,
    sha: str,
    chunk_id: str,
    text: str,
) -> bool:
    src = scope.get("listing")
    subject = current_subject(scope, product_ids, products, documents, sha)
    if (
        subject is None
        or scope.get("basis") != "document_listing"
        or not isinstance(src, dict)
        or scope.get("source_chunk_ids") != [src.get("chunk")]
    ):
        return False
    product, role = subject
    return listing(src, sha, str(product.get("model", "")), role) == (chunk_id, text)
