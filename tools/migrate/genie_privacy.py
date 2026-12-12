"""Update only Genie's data processing rows in the existing EN/DE privacy pair."""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import runpy
from pathlib import Path
from typing import Any

PAGES = {"en": 1673, "de": 6827}
MARK = 'data-linker-genie-privacy="2"'
COPY = {
    "en": (
        "China",
        "International processing",
        "Your question, the relevant conversation and product information help compose replies and summaries. DeepSeek reads equipment photos you attach. When a PDF page contains too little readable text, our system converts that page to an image for DeepSeek to read.",
        "We use the paid Gemini API to turn short search queries and passages from published technical documents into numerical vectors. These help us find relevant manuals and pages.",
        "Jev helps identify the question and check the quality of replies and inquiries. It receives relevant text for these checks.",
        "Our system extracts text from PDFs and reads CSV or Excel parts lists. We do not send original attachments to Google for document search. Please leave personal details out of questions and attachments. Use the contact form to share your business email. Processing by the services listed above may take place outside the European Economic Area. You can also email our team directly.",
    ),
    "de": (
        "China",
        "Internationale Verarbeitung",
        "Ihre Frage, der relevante Gesprächsverlauf und Produktinformationen dienen dazu, Antworten und Zusammenfassungen zu erstellen. DeepSeek liest auch die von Ihnen angehängten Gerätefotos aus. Enthält eine PDF-Seite zu wenig lesbaren Text, wandelt unser System diese Seite in ein Bild um und übermittelt es zur Erkennung an DeepSeek.",
        "Über die kostenpflichtige Gemini API wandeln wir kurze Suchanfragen und Auszüge aus veröffentlichten technischen Unterlagen in Zahlenvektoren um. Damit finden wir passende Handbücher und Seiten.",
        "Jev hilft, die Anfrage einzuordnen und die Qualität von Antworten und Anfragen zu prüfen. Dafür erhält der Dienst die relevanten Textauszüge.",
        "Unser System extrahiert Text aus PDF-Dateien und liest Stücklisten im CSV- oder Excel-Format aus. Für die Dokumentensuche senden wir keine Originalanhänge an Google. Bitte vermeiden Sie persönliche Angaben in Fragen und Anhängen. Für Ihre geschäftliche E-Mail-Adresse nutzen Sie bitte das Kontaktformular. Die genannten Dienste können Daten außerhalb des Europäischen Wirtschaftsraums verarbeiten. Sie können unserem Team auch direkt per E-Mail schreiben.",
    ),
}
ROWS = re.compile(
    r'<tr>\s*<th scope="row">DeepSeek</th>\s*<td>[^<]*</td>\s*<td>[^<]*</td>\s*</tr>\s*'
    r'<tr>\s*<th scope="row">NVIDIA</th>\s*<td>[^<]*</td>\s*<td>[^<]*</td>\s*</tr>'
)
NOTE = re.compile(
    r'(<aside class="lg-callout">\s*)<p>(?:Your name, email address|Ihr Name, Ihre E-Mail-Adresse)[^<]*NVIDIA[^<]*</p>'
)


def patch(document: str, lang: str) -> str:
    country, location, reply, search, quality, disclosure = COPY[lang]
    rows = "\n".join(
        f'<tr><th scope="row">{name}</th><td>{place}</td><td>{description}</td></tr>'
        for name, place, description in (
            ("DeepSeek", country, reply),
            ("Google Gemini API", location, search),
            ("OpenRouter / Jev", location, quality),
        )
    )
    note = f"<p {MARK}>{disclosure}</p>"
    head = '<section id="section-4">'
    if document.count(head) != 1:
        raise ValueError("Unexpected recipient section")
    before, section = document.split(head)
    recipients, end, after = section.partition("</section>")
    if not end:
        raise ValueError("Missing section boundary")
    if (
        recipients.count(MARK) == 1
        and note in recipients
        and rows in recipients
        and "NVIDIA" not in recipients
    ):
        return document
    recipients, matches = ROWS.subn(lambda _: rows, recipients)
    recipients, notes = NOTE.subn(lambda m: m[1] + note, recipients)
    if (matches, notes) != (1, 1) or recipients.count(MARK) != 1:
        raise ValueError("Provider notice changed, review both pages before saving")
    return before + head + recipients + end + after


def main() -> None:
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("--wp", required=True)
    cli.add_argument("--backup", type=Path, required=True)
    cli.add_argument("operation", choices=("check", "apply", "rollback"))
    args = cli.parse_args()
    invoke = runpy.run_path(str(Path(__file__).with_name("repair-legal-script.py")))[
        "invoke"
    ]

    def read() -> dict[str, Any]:
        result: dict[str, Any] = invoke(
            args.wp, {"operation": "read", "ids": list(PAGES.values())}
        )
        if not (
            result["home"].rstrip("/") == "https://de-linker.com"
            or re.fullmatch(r"http://127\.0\.0\.1:\d+/?", result["home"])
        ):
            raise ValueError("Unexpected installation")
        return result

    current = read()
    changes = []
    original = (
        json.loads(args.backup.read_text()) if args.operation == "rollback" else current
    )
    if original["home"] != current["home"]:
        raise ValueError("Backup belongs to a different installation")
    for lang, index in PAGES.items():
        row = current["rows"][str(index)]
        if row["type"] != "page":
            raise ValueError("Expected a privacy page")
        before = row["content"]
        source = original["rows"][str(index)]["content"]
        candidate = patch(source, lang)
        if args.operation == "rollback":
            if before != candidate:
                raise ValueError("Newer content present. Refusing to overwrite.")
            candidate = source
        if candidate != before:
            changes.append({"id": index, "before": before, "after": candidate})
    if changes and args.operation != "check":
        if args.operation == "apply":
            with args.backup.open("x") as file:
                json.dump(current, file)
        saved = invoke(
            args.wp, {"operation": "save", "changes": changes, "post_type": "page"}
        )
        if saved["saved"] != len(changes):
            raise ValueError("Incomplete save")
        current = read()
        if any(
            current["rows"][str(item["id"])]["content"] != item["after"]
            for item in changes
        ):
            raise ValueError("Readback differs")
    print(
        json.dumps(
            {
                "operation": args.operation,
                "change_count": len(changes),
                "digests": {
                    k: hashlib.sha256(r["content"].encode()).hexdigest()
                    for k, r in current["rows"].items()
                },
            }
        )
    )


if __name__ == "__main__":
    main()
