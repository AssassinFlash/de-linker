"""Navigate to the signed buyer's current order without sharing a PDF or key."""

from __future__ import annotations

import re
from typing import Any

from linker_genie.schema import Locale

# The visible reference may differ from the native Woo order ID.
_REFERENCE = re.compile(r"[A-Za-z0-9][A-Za-z0-9._-]{0,79}")
# A plain reference following a noun needs a digit, so a general request such
# as "my inquiry status" still lists the buyer's inquiries.
_REQUESTED = re.compile(
    r"(?:#\s*|\b(?:inquiry|enquiry|anfrage)\s+(?:(?:no|nr)\.?\s*)?(?=[\w.-]*\d))"
    r"([\w.-]+)",
    re.I,
)


def status_reply(
    lang: Locale, current: dict[str, Any] | None, question: str = ""
) -> str:
    """Use only the private ability's IDs. Woo checks ownership again on opening."""
    de = lang == "de"
    account = "/de/mein-konto/" if de else "/my-account/"
    if current is None or current.get("error"):
        if current is None:
            return (
                f"[Melden Sie sich bitte an]({account}), um Ihre Anfragen einzusehen."
                if de
                else f"[Please sign in]({account}) to check your inquiries."
            )
        return (
            f"[Bitte melden Sie sich erneut an]({account}), um Ihre Anfragen einzusehen."
            if de
            else f"[Please sign in again]({account}) to check your inquiries."
        )
    labels = {
        "inquiry-received": "Anfrage eingegangen" if de else "Inquiry received",
        "quotation-issued": "Angebot in Vorbereitung"
        if de
        else "Quotation in preparation",
        "completed": "Abgeschlossen" if de else "Completed",
        "cancelled": "Storniert" if de else "Cancelled",
    }
    endpoint = "anfrage" if de else "inquiry"
    action = "Anfrage ansehen" if de else "View inquiry"
    requested = {m.rstrip(".").casefold() for m in _REQUESTED.findall(question)}
    lines = []
    for row in current.get("inquiries", []):
        number = str(row.get("number", ""))
        if not _REFERENCE.fullmatch(number):
            continue
        if requested and number.casefold() not in requested:
            continue
        status = row.get("status")
        label = labels.get(status, row.get("status_label", ""))
        if status == "quotation-issued" and row.get("quotation_number"):
            if row.get("quotation_expired") is True:
                label = "Angebot abgelaufen" if de else "Quotation expired"
            else:
                label = "Angebot ausgestellt" if de else "Quotation issued"
        if not isinstance(label, str) or not re.fullmatch(r"[\w .-]+", label):
            label = "Anfrage" if de else "Inquiry"
        line = f"#{number} · {label}"
        order = row.get("id")
        if type(order) is int and order > 0:
            line += f"  \n[{action} #{number}]({account}{endpoint}/{order}/)"
        lines.append(line)
    if requested and not lines:
        return (
            f"Keine passende Anfrage in Ihrem Konto. [Anfragen prüfen]({account})"
            if de
            else f"No matching inquiry in your account. [Check your inquiries]({account})"
        )
    return "\n\n".join(lines) or (
        "In Ihrem Konto liegen noch keine Anfragen vor."
        if de
        else "No inquiries were found in your account."
    )
