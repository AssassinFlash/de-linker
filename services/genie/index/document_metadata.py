"""Normalize the native Woo document vocabulary for inventory and proof readers."""

from __future__ import annotations

# Woo's EN/DE document vocabulary, matching Materials::document_kind. These are
# labels, not inferred document contents. Role takes precedence over type.
_DOCUMENT_KINDS = {
    "datasheet": "datasheet",
    "datenblatt": "datasheet",
    "manual": "manual",
    "user_manual": "manual",
    "handbuch": "manual",
    "anleitung": "manual",
    "installation manual": "manual",
    "certificate": "certificate",
    "zertifikat": "certificate",
    "compatibility": "compatibility",
    "compatibility_list": "compatibility",
    "kompatibilität": "compatibility",
    "kompatibilitätsliste": "compatibility",
    "warranty": "warranty",
    "garantie": "warranty",
    "brochure": "brochure",
    "broschüre": "brochure",
    "document": "document",
    "dokument": "document",
    "other": "document",
}
# `download_language` values on the live products (2026-10-09): EN, DE, MUL, MULTI,
# EN/DE, DE/EN, ES and empty. ISO 639 mul/und retain explicit multilingual/unstated
# metadata; chunking detects those passages individually. Unknown tags must fail.
_LANG_BY_LABEL = {
    "EN": "en",
    "DE": "de",
    "ES": "es",
    "MUL": "mul",
    "MULTI": "mul",
    "EN/DE": "mul",
    "DE/EN": "mul",
    "": "und",
    "UND": "und",
}


def document_kind_of(label: str, role: str) -> str:
    """Woo's explicit purpose, preserving warranty/certificate scope semantics."""
    for value in (role, label):
        normalized = value.strip().casefold()
        if normalized in _DOCUMENT_KINDS:
            return _DOCUMENT_KINDS[normalized]
    if not label.strip() and not role.strip():
        return "document"
    raise ValueError(f"unknown Woo document purpose: role={role!r}, type={label!r}")


def doc_type_of(label: str, role: str) -> str:
    """The index spec's five types; raw Woo purpose remains in its manifest."""
    kind = document_kind_of(label, role)
    return (
        kind
        if kind in {"datasheet", "manual", "certificate", "compatibility"}
        else "other"
    )


def lang_of(label: str) -> str:
    """Normalize known Woo tags; an unknown tag is not evidence of multilingualism."""
    label = label.strip().upper()
    if label not in _LANG_BY_LABEL:
        raise ValueError(f"unknown Woo document language: {label!r}")
    return _LANG_BY_LABEL[label]
