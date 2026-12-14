"""Extract model-specific claims from issuer declarations, appendices and attestations."""

from __future__ import annotations

import re
from collections.abc import Mapping

from linker_genie.certificate_evidence import (
    certificate_registration,
    has_explicit_exclusion,
)
from linker_genie.source_models import model_pattern

_PAIRED_DECLARATION = re.compile(
    r"We declare under our own responsibility that the product:", re.IGNORECASE
)
_PAIRED_DIRECTIVES = re.compile(
    r"(?P<intro>observe the following directives and regulations:)\s*\n"
    r"(?P<lines>[\s\S]+?)\nThe following criteria shall be used to assess compliance",
    re.IGNORECASE,
)
_PAIRED_DIRECTIVE_LINE = re.compile(
    r"\s*●?\s*(?:Directive\s+(?:\(EU\)\s*)?"
    r"|Commission\s+Regulation\s+\(EU\)\s*)?"
    r"\d{4}/\d{1,4}(?:/EU)?(?:\s+of\s+Radio\s+Equipment|\s*\([A-Za-z ]+\))?\s*",
    re.IGNORECASE,
)
_PAIRED_MODEL_TOKEN = re.compile(r"[A-Za-z0-9][A-Za-z0-9./-]*[A-Za-z0-9]")
_PAIRED_AXIS_LABEL = re.compile(
    r"\b(?:Battery system|Automatic Transfer Switch|Hybrid Solar Inverter|"
    r"Single phase inverter:|Three-phase inverter:|Battery:)(?!\w)",
    re.IGNORECASE,
)
_PAIRED_MODULE_NOTE = re.compile(
    r"\(X\s*=\s*\d+(?:\s*,\s*\d+)+\s*\(Number of Modules\)\)",
    re.IGNORECASE,
)
_GOODWE_DECLARATION = re.compile(
    r"declare under our sole responsibility that the products referred to below\s*,",
    re.IGNORECASE,
)
_GOODWE_CLAIM = re.compile(
    r"are in conformity with the following Union harmonisation legislation and directives:"
    r"|comply with the following directives and regulations,",
    re.IGNORECASE,
)
_GOODWE_DIRECTIVE = re.compile(
    r"\s*[\uf0b7●]?\s*(?:Low\s*Voltage Directive 2014/35/EU \(LVD\)"
    r"|Electrical Apparatus Low Voltage Directive 2014/35/EU \(LVD\)"
    r"|Electromagnetic compatibility Directive 2014/30/EU \(EMC\))\s*",
    re.IGNORECASE,
)
_CB_CLAIM = re.compile(
    r"A sample of the product was tested and found to be in conformity with",
    re.IGNORECASE,
)
_CB_ISSUER = re.compile(
    r"This CB Test Certificate is issued by the National Certification Body",
    re.IGNORECASE,
)
_CB_AXIS = re.compile(
    r"forms part of this Certificate\s*\n(?P<models>[^\n]+)\nSee additional page\(s\)"
    r"|(?m:^N/A\s*\n(?P<plain_models>[^\n]+)\nRe-issue of)",
    re.IGNORECASE,
)
_ATTESTATION_MODELS = re.compile(
    r"(?m)^Models(?:[ \t]+|\nIssued to[ \t]+)(?P<models>[^\n]+)$"
)
_ATTESTATION_CLAIM = re.compile(
    r"The product has been evaluated according to the ETSI TS 103 701 v1\.1\.1 and "
    r"found in conformity to the ETSI EN 303 645 v2\.1\.1 standard\.",
    re.IGNORECASE,
)
_ATTESTATION_ANNEX = re.compile(
    r"See annex for list of models and provisions details\.", re.IGNORECASE
)
_ATTESTATION_LIMIT = re.compile(
    r"Information given in this document, are related to\s+the tested specimen "
    r"of the described electrical sample\.",
    re.IGNORECASE,
)

_TUV_CERTIFICATE = re.compile(r"Certificate No\.:\s*(R\s*\d{8}\s+\d{4})", re.IGNORECASE)
_TUV_AXIS = re.compile(
    r"Type Designation\s+Berichtsnummer Report No\.:\s*CN[A-Z0-9]+\s+\d+\s*:\s*"
    r"(?P<models>[\s\S]+?)\s*Input Voltage Range",
    re.IGNORECASE,
)
_TUV_CLAIM = re.compile(
    r"This certificate is based on our Testing and Certification Regulation and states the conformity of the product with the standards and testing requirements as indicated above\."
    r"\s*Any additional requirements in countries where the product is going to be marketed have to be considered additionally\."
    r"\s*The manufacturing of the certified product is subject to surveillance\.",
    re.IGNORECASE,
)

LCIE_CLAIM = re.compile(
    r"Le LCIE déclare que le produit susmentionné respecte les exigences essentielles indiquées ci-après"
    r"\s*/\s*LCIE declares that, the listed product complies with the essential requirements listed below:",
    re.IGNORECASE,
)
LCIE_LIMITATION = re.compile(
    r"The validity of the present certificate is limited to the mentioned product subject of this evaluation"
    r" and will be questioned at the slightest modification of the product concerned\."
    r" Any development of Directive 2014/53/UE of 16 April 2014 is also likely to question its validity",
    re.IGNORECASE,
)

_STANDARD_CODE = (
    r"(?:EN(?:\s+IEC)?|IEC|VDE(?:-AR-N)?|DIN(?:\s+VDE(?:\s+V)?)?)"
    r"\s+\d{2,6}(?:-\d{1,3})?(?::\d{4})?(?:/\d{2}\.\d{2})?(?:\+A\d{1,2})?"
)
_STANDARD_LINE = re.compile(
    r"\s*" + _STANDARD_CODE + r"(?:\s+" + _STANDARD_CODE + r")*\s*",
    re.IGNORECASE,
)


def lcie_declaration(source_text: str) -> bool:
    return LCIE_CLAIM.search(source_text) is not None


def lcie_limitation(source_text: str) -> bool:
    return LCIE_LIMITATION.search(source_text) is not None


def first_standard(source_text: str) -> str:
    return next(
        (
            line.strip()
            for line in source_text.splitlines()
            if 0 < len(line.strip()) <= 160 and _STANDARD_LINE.fullmatch(line)
        ),
        "",
    )


def _lists_model(names: list[str], model: str) -> bool:
    target = model.casefold()
    matched = False
    for name in names:
        if _PAIRED_MODEL_TOKEN.fullmatch(name) is None:
            return False
        if target == name.casefold():
            matched = True
    return matched


def _numbered_models(text: str) -> list[str]:
    listed = re.sub(r"\b\d+\)\s*", " ", text)
    return [token for token in re.split(r"[\s,]+", listed.strip()) if token]


def paired_certificate_text(
    source_text: str, model: str, declaration_text: str
) -> str | None:
    """A same-page declaration and its literal model list with actual directives."""
    declaration = _PAIRED_DECLARATION.search(declaration_text)
    directives = _PAIRED_DIRECTIVES.search(source_text)
    axes = list(re.finditer(r"(?im)^\s*Model\s*:\s*", source_text))
    if (
        declaration is None
        or directives is None
        or len(axes) != 1
        or axes[0].end() >= directives.start()
        or has_explicit_exclusion(declaration_text)
        or has_explicit_exclusion(source_text)
    ):
        return None
    original_axis = source_text[axes[0].end() : directives.start()]
    module_note = ""
    if model.upper().endswith("-X"):
        three_phase = re.search(
            r"\bThree-phase inverter:", original_axis, re.IGNORECASE
        )
        if three_phase is None:
            return None
        subsection = original_axis[three_phase.end() :]
        notes = list(_PAIRED_MODULE_NOTE.finditer(subsection))
        if (
            len(notes) != 1
            or model_pattern(model).search(subsection[: notes[0].start()]) is None
        ):
            return None
        module_note = notes[0].group(0)
    axis = _PAIRED_MODULE_NOTE.sub(" ", _PAIRED_AXIS_LABEL.sub(" ", original_axis))
    tokens = _PAIRED_MODEL_TOKEN.findall(axis)
    # The SAJ eSolar declaration (9bc6ae93800c) page 1 renders the capital I of
    # the AIO3 name as lowercase l: the extracted axis reads "eSolar AlO3，
    # eSolar AlO3 Pro" for the eSolar AIO3 product, so the exact printed tokens
    # are matched instead of the generic model token scan. Its English page is
    # also the one directive list that writes "Directive 2014/53/EU of Radio
    # Equipment", which _PAIRED_DIRECTIVE_LINE keeps as an allowed line form.
    esolar = model == "eSolar AIO3" and [
        item.strip() for item in re.split(r"[,，]", original_axis.strip())
    ] == ["eSolar AlO3", "eSolar AlO3 Pro"]
    if not esolar and (
        not tokens
        or re.search(r"[^\s,]", _PAIRED_MODEL_TOKEN.sub(" ", axis))
        or any(
            not any(c.isalpha() for c in t) or not any(c.isdigit() for c in t)
            for t in tokens
        )
        or model.casefold() not in {token.casefold() for token in tokens}
    ):
        return None
    lines = [line.strip() for line in directives["lines"].splitlines() if line.strip()]
    if not lines or any(
        _PAIRED_DIRECTIVE_LINE.fullmatch(line) is None for line in lines
    ):
        return None
    return "\n".join(
        (
            declaration.group(0),
            f"Model: {model}",
            *([module_note] if module_note else []),
            directives["intro"],
            *lines,
        )
    )


def goodwe_certificate_text(source_text: str, model: str) -> str | None:
    """Keep exact models and actual directive text from one English declaration."""
    declaration = _GOODWE_DECLARATION.search(source_text)
    if declaration is None:
        return None
    claim = _GOODWE_CLAIM.search(source_text)
    if claim is None or declaration.end() >= claim.start():
        return None
    axis = source_text[declaration.end() : claim.start()].strip()
    axis = re.sub(
        r"^Product:\s*Rechargeable Li-ion Battery System\s*[\uf0b7●]\s*"
        r"|^[\uf0b7●]\s*Meter:\s*",
        "",
        axis,
        count=1,
        flags=re.IGNORECASE,
    )
    # One original declaration uses a full stop immediately between complete
    # G10 and GW model labels. Do not split decimal model numbers or variants.
    tokens = [
        value.strip()
        for value in re.split(r"[,，]|(?<=-G10)\.(?=GW\d)", axis, flags=re.IGNORECASE)
    ]
    if not _lists_model(tokens, model):
        return None
    directives = [
        line.strip()
        for line in source_text[claim.end() :].splitlines()
        if _GOODWE_DIRECTIVE.fullmatch(line)
    ]
    if not directives:
        return None
    return "\n".join(
        (declaration.group(0), f"Model: {model}", claim.group(0), *directives)
    )


def cb_certificate_text(source_text: str, model: str) -> str | None:
    """Bind an exact CB model list to its tested-sample standard on one page."""
    if "Model / Type Ref." not in source_text:
        return None
    claim = _CB_CLAIM.search(source_text)
    issuer = _CB_ISSUER.search(source_text)
    axis = list(_CB_AXIS.finditer(source_text))
    if claim is None or issuer is None or len(axis) != 1:
        return None
    listed = axis[0]["models"] or axis[0]["plain_models"]
    models = _numbered_models(listed)
    standards = [
        line.strip()
        for line in source_text.splitlines()
        if _STANDARD_LINE.fullmatch(line) and line.strip().upper().startswith("IEC ")
    ]
    if not _lists_model(models, model) or len(standards) != 1:
        return None
    return "\n".join((issuer.group(0), f"Model: {model}", claim.group(0), standards[0]))


def attestation_text(
    source_text: str, model: str, statement: str, limitation: str
) -> str | None:
    axis = _ATTESTATION_MODELS.search(source_text)
    claim = _ATTESTATION_CLAIM.search(statement)
    annex = _ATTESTATION_ANNEX.search(statement)
    limit = _ATTESTATION_LIMIT.search(limitation)
    if (
        axis is None
        or claim is None
        or annex is None
        or limit is None
        or "Attestation No.:" not in source_text
        or has_explicit_exclusion(source_text)
        or has_explicit_exclusion(statement)
        or has_explicit_exclusion(limitation)
    ):
        return None
    models = [item.strip() for item in axis["models"].split(",")]
    if not _lists_model(models, model):
        return None
    return "\n".join(
        (f"Model: {model}", claim.group(0), annex.group(0), limit.group(0))
    )


def appendix_certificate_text(
    source: str, model: str, evidence: Mapping[str, str]
) -> str | None:
    first = _TUV_CERTIFICATE.search(evidence.get("identity", ""))
    second = _TUV_CERTIFICATE.search(source)
    axis = _TUV_AXIS.search(source)
    claim = _TUV_CLAIM.search(evidence.get("claim", ""))
    standards = [
        line.strip()
        for line in evidence.get("standards", "").splitlines()
        if line.strip() == "IEC 61010-1:2010+A1"
    ]
    if (
        first is None
        or second is None
        or re.sub(r"\s+", "", first.group(1)).casefold()
        != re.sub(r"\s+", "", second.group(1)).casefold()
        or axis is None
        or claim is None
        or len(standards) != 1
        or any(has_explicit_exclusion(value) for value in evidence.values())
    ):
        return None
    if not _lists_model(_numbered_models(axis["models"]), model):
        return None
    return "\n".join((first.group(0), f"Model: {model}", standards[0], claim.group(0)))


def red_certificate_text(
    source: str, model: str, evidence: Mapping[str, str]
) -> str | None:
    header, statement, limitation = (
        evidence.get(k, "") for k in ("header", "statement", "limitation")
    )
    number = certificate_registration(header)
    claim, limit = LCIE_CLAIM.search(statement), LCIE_LIMITATION.search(limitation)
    lines = source.splitlines()
    if (
        not number.startswith("red_")
        or "Modèle / Model" not in header
        or len(lines) < 3
        or "Composition du (of) document" not in source
        or re.search(r"Composition du \(of\) document\s*\n2 pages\b", source) is None
        or claim is None
        or limit is None
        or any(
            has_explicit_exclusion(item)
            for item in (source, header, statement, limitation)
        )
    ):
        return None
    names = [item.strip() for item in lines[0].split(",")]
    # The GoodWe HCA RED certificate (8158c2cc2ff1) page 1 model list carries a
    # spacing typo, "GW7K-HCA-20, GW11KHCA- 20, GW22K-HCA-20": the middle entry
    # keeps the extra space after its hyphen, so only that exact list maps the
    # printed "GW11KHCA- 20" onto the Woo model GW11K-HCA-20.
    matched_names = {
        "gw11k-hca-20"
        if item.casefold() == "gw11khca- 20"
        and names == ["GW7K-HCA-20", "GW11KHCA- 20", "GW22K-HCA-20"]
        else item.casefold()
        for item in names
    }
    if not names or model.casefold() not in matched_names:
        return None
    return "\n".join(
        (
            number.upper(),
            f"Model: {model}",
            claim.group(0),
            "✓ Art. 3.3 d) Protection du reseau / Protection of Network | EN 18031-1:2024 | Conform(e)",
            limit.group(0),
        )
    )
