"""Choose an exact model's excerpt without leaking technical ratings or crossing authored limits."""

from __future__ import annotations

import re
from collections.abc import Mapping, Sequence
from typing import Any, TypedDict

from linker_genie import certificate_statements as statements
from linker_genie.certificate_evidence import (
    MODEL,
    REGISTRATION,
    has_explicit_exclusion,
    source_identity,
)
from linker_genie.certificate_tables import unit_certificate_text
from linker_genie.source_models import model_pattern

_AXIS = re.compile(
    r"\b(?:(?:type\s+designation|bezeichnung\s+designation)"
    r"(?:\s*:\s*|\s+)|(?:model(?:l|le|s)?(?:\s*/\s*type)?|product|produkt)\s*:)",
    re.IGNORECASE,
)
_END_AXIS = re.compile(
    r"\b(?:firmware\s+version|vmax|isc\s+pv|rated\s+output|"
    r"input\s+current|mpp\s+voltage|overvoltage\s+category|serial\s+number|remark)\b",
    re.IGNORECASE,
)

# The finite list, not an estimated range or another family's rating, supplies
# the substitution. A period is required for decimals; commas separate values.
_FINITE_AXIS = re.compile(
    r"(?<![\w./-])(?P<prefix>[A-Za-z][A-Za-z0-9./-]*?)xx"
    r"(?P<suffix>[A-Za-z0-9./-]+)\s*,?\s*\(\s*xx\s*=\s*"
    r"(?P<values>\d+(?:\.\d+)?(?:\s*,\s*\d+(?:\.\d+)?)*)\s*\)",
    re.IGNORECASE,
)
_SHARED_TEMPLATE = re.compile(
    r"(?<![\w./-])(?P<prefix>[A-Za-z][A-Za-z0-9./-]*?)"
    r"(?P<variable>xx|yy)(?P<suffix>[A-Za-z0-9./-]+)(?![\w./-])",
    re.IGNORECASE,
)
_SHARED_VALUES = re.compile(
    r"\(\s*(?P<variable>xx|yy)\s*=\s*"
    r"(?P<values>\d+(?:\.\d+)?(?:\s*,\s*\d+(?:\.\d+)?)*\s*,?)\s*\)",
    re.IGNORECASE,
)
_AXIS_MODEL = re.compile(
    r"(?<![\w./-])[A-Za-z][A-Za-z0-9./-]*\d[A-Za-z0-9./-]*(?![\w/-]|\.(?=\w))"
)
_AXIS_DESCRIPTION = re.compile(
    r"\b(?:hybrid\s+inverter|hybrid-wechselrichter)\b", re.IGNORECASE
)
_CONTEXT = re.compile(
    r"the\s+certificate\s+of\s+conformity\s+refers\s+to\s+the\s+above\s+mentioned\s+product\."
    r"|certificate\s+no\.?\s*:\s*[A-Z]\s*\d+(?:\s+\d+)?"
    r"|declare\s+under\s+our\s+sole\s+responsibility\s+that\s+the\s+products\s+referred\s+to\s+below"
    r"|erklärt\s+hiermit\s+in\s+alleiniger\s+verantwortung,\s+dass\s+die\s+nachstehend\s+genannten\s+produkte",
    re.IGNORECASE,
)
_CONFORMITY = re.compile(
    r"are\s+in\s+conformity\s+with\s+the\s+union\s+harmonisation\s+legislation\."
    r"|die\s+einschlägige\s+harmonisierungsrechtsvorschriften\s+erfüllen\.",
    re.IGNORECASE,
)
_SPECIMEN_CONFORMITY = re.compile(
    r"This is to certify that the specimen is in conformity with the assessment "
    r"requirement mentioned above\.",
    re.IGNORECASE,
)

_LIMITATION = re.compile(
    r"this\s+certificate\s+does\s+not\s+imply\s+assessment\s+of\s+the\s+(?:series-)?production\s+of\s+the\s+product\s+and\s+does\s+not\s+permit\s+the\s+use\s+of\s+a\s+TÜV\s+Rheinland\s+mark\s+of\s+conformity\.",
    re.IGNORECASE,
)
_CERTIFICATE_NUMBER = re.compile(
    r"\bcertificate\s+(?:number|no\.?)\s*:\s*[A-Z0-9][A-Z0-9./-]{1,40}\b",
    re.IGNORECASE,
)

_LOW_VOLTAGE_CLAIM = re.compile(
    r"This is to certify that the tested sample is in conformity with Annex I of Council Directive "
    r"(?:\(EU\) \d{4}/\d{2}|\d{4}/\d{2}/EU), referred to as the Low Voltage Directive\.",
    re.IGNORECASE,
)
_GENERIC_LVD_HEADING = re.compile(
    r"of\s+conformity\s+low\s+voltage\s+directive\s+\d{4}/\d{2}/EU",
    re.IGNORECASE,
)
_SEE_CERTIFICATE = re.compile(
    r"\bmodel\s+designation\s*:\s*see\s+certificate\b", re.IGNORECASE
)
_REPORT_NUMBER = re.compile(
    r"\breport\s+no\.\s*:\s*(CN[A-Z0-9]{4,12}\s+\d{3})\b", re.IGNORECASE
)

_SPLIT_DECLARATION = re.compile(
    r"(?P<declaration>Declare under our own responsibility that the product:"
    r"|Wir erklären in eigener Verantwortung, dass das Produkt:)"
    r"[\s\S]{0,160}(?:Model|Modell):\s*\Z",
    re.IGNORECASE,
)

_NARROWING = re.compile(
    r"\b(?:only|solely|exclusively|nur|ausschließlich)\b", re.IGNORECASE
)

_DECLARATION_LANGUAGE = re.compile(
    r"^\s*(?:(EN)\s+English|(DE)\s+Deutsch(?:\s+German)?)\b", re.IGNORECASE
)


def _declaration_language(text: str) -> str:
    match = _DECLARATION_LANGUAGE.match(text)
    if match is None or _CONTEXT.search(text) is None:
        return ""
    return "en" if match.group(1) else "de"


class Claims(TypedDict, total=False):
    declaration_text: str
    attestation_text: str
    limitation_text: str
    unit_standard_text: str
    unit_statement_text: str
    appendix: Mapping[str, str] | None
    red: Mapping[str, str] | None


def certificate_boundaries_allow(
    boundaries: Sequence[Mapping[str, Any]],
    *,
    sha: str,
    page: int,
    original: str,
    source_text: str,
    model: str,
    declaration_text: str = "",
    attestation_text: str = "",
    limitation_text: str = "",
    unit_standard_text: str = "",
    unit_statement_text: str = "",
    appendix: Mapping[str, str] | None = None,
    red: Mapping[str, str] | None = None,
) -> bool:
    """Keep inherited authored limits; separate explicit EN and DE declarations."""
    return valid_passage(
        boundaries,
        sha=sha,
        page=page,
        original=original,
        source_text=source_text,
        model=model,
        expected_text=None,
        claims=Claims(
            declaration_text=declaration_text,
            attestation_text=attestation_text,
            limitation_text=limitation_text,
            unit_standard_text=unit_standard_text,
            unit_statement_text=unit_statement_text,
            appendix=appendix,
            red=red,
        ),
    )


def valid_passage(
    boundaries: Sequence[Mapping[str, Any]],
    *,
    sha: str,
    page: int,
    original: str,
    source_text: str,
    model: str,
    claims: Claims,
    expected_text: str | None,
) -> bool:
    """Replay the selected excerpt once even when it also supplies a declaration."""
    if (
        expected_text is not None
        and certificate_text(source_text, model, **claims) != expected_text
    ):
        return False
    red = claims.get("red")
    for boundary in boundaries:
        quote = boundary.get("quote")
        prior = boundary.get("source_text")
        prior_id = boundary.get("source_chunk_id")
        prior_page = boundary.get("source_page")
        kind = boundary.get("kind")
        if (
            not isinstance(kind, str)
            or kind not in {"heading", "declaration"}
            or not isinstance(quote, str)
            or not quote
            or not isinstance(prior, str)
            or not isinstance(prior_id, str)
            or type(prior_page) is not int
            or prior_page <= 0
            or not source_identity(sha, prior_page, prior_id, prior)
        ):
            return False
        if kind == "declaration":
            if quote != prior:
                return False
        else:
            headings = boundary.get("source_headings")
            if not isinstance(headings, list) or (
                quote not in headings and quote != boundary.get("source_section")
            ):
                return False
        if has_explicit_exclusion(quote):
            return False
        if (
            red
            and kind == "declaration"
            and quote == red.get("header")
            and certificate_text(source_text, model, red=red) is not None
        ):
            continue
        if kind == "heading" and _GENERIC_LVD_HEADING.fullmatch(quote.strip()):
            continue
        cover = _SEE_CERTIFICATE.search(quote) if kind == "declaration" else None
        if (
            cover
            and not _NARROWING.search(quote)
            and not re.search(
                r"\b(?:model(?:s|le)?|type\s+designation|appl(?:y|ies|icable)\s+(?:to|for))\b",
                quote[cover.end() :],
                re.IGNORECASE,
            )
        ):
            cover_report = _REPORT_NUMBER.search(quote)
            source_report = _REPORT_NUMBER.search(source_text)
            if (
                cover_report
                and source_report
                and re.sub(r"\s+", " ", cover_report.group(1)).casefold()
                == re.sub(r"\s+", " ", source_report.group(1)).casefold()
            ):
                continue
        if kind == "declaration" and prior_id == original:
            # Check the full body as well as its short native ID before reuse.
            if expected_text is not None and prior == source_text:
                continue
            if certificate_text(prior, model, **claims) is None:
                return False
            continue
        if model_pattern(model).search(quote):
            continue
        # A complete declaration on a later, explicitly labelled language page
        # proves that page independently. It cannot normalize a typo in the
        # earlier language or lend that earlier page the missing model.
        if kind != "declaration" or prior_page >= page:
            return False
        previous = _declaration_language(prior)
        current = _declaration_language(source_text)
        if not previous or not current or previous == current:
            return False
    return True


def _shared_finite_models(section: str) -> set[str] | None:
    """Expand an original model axis followed by its own finite value lists.

    Some certificates put several xx/yy model templates before the two lists.
    Every template and list must be accounted for; unrelated text, ranges,
    duplicate or missing definitions cannot establish a model's identity.
    """
    templates = list(_SHARED_TEMPLATE.finditer(section))
    definitions = list(_SHARED_VALUES.finditer(section))
    if (
        not templates
        or not definitions
        or max(t.end() for t in templates) > min(d.start() for d in definitions)
    ):
        return None
    residual = _SHARED_VALUES.sub(" ", _SHARED_TEMPLATE.sub(" ", section))
    if re.search(r"[^\s,]", residual):
        return None
    values: dict[str, list[str]] = {}
    for definition in definitions:
        variable = definition["variable"].casefold()
        numbers = [part.strip() for part in definition["values"].rstrip(",").split(",")]
        if (
            variable in values
            or len(numbers) < 2
            or len(numbers) > 32
            or len(set(numbers)) != len(numbers)
        ):
            return None
        values[variable] = numbers
    if {template["variable"].casefold() for template in templates} != values.keys():
        return None
    return {
        (template["prefix"] + number + template["suffix"]).casefold()
        for template in templates
        for number in values[template["variable"].casefold()]
    }


def _subject_allowed(source: str, model: str) -> bool:
    return (
        MODEL.fullmatch(model) is not None
        and any(c.isdigit() for c in model)
        and not has_explicit_exclusion(source)
    )


def certificate_text(
    source_text: str,
    model: str,
    *,
    declaration_text: str = "",
    attestation_text: str = "",
    limitation_text: str = "",
    unit_standard_text: str = "",
    unit_statement_text: str = "",
    appendix: Mapping[str, str] | None = None,
    red: Mapping[str, str] | None = None,
) -> str | None:
    """Return a subject-only excerpt if this certificate names the exact model."""
    if not _subject_allowed(source_text, model):
        return None
    if declaration_text:
        return statements.paired_certificate_text(source_text, model, declaration_text)
    if attestation_text:
        return statements.attestation_text(
            source_text, model, attestation_text, limitation_text
        )
    if unit_statement_text:
        return unit_certificate_text(
            source_text, model, unit_standard_text, unit_statement_text
        )
    if appendix:
        return statements.appendix_certificate_text(source_text, model, appendix)
    if red:
        return statements.red_certificate_text(source_text, model, red)
    goodwe = statements.goodwe_certificate_text(source_text, model)
    if goodwe is not None:
        return goodwe
    cb = statements.cb_certificate_text(source_text, model)
    if cb is not None:
        return cb
    marker = _CONTEXT.search(source_text)
    registration = REGISTRATION.search(source_text)
    if marker is None and registration is None:
        return None
    target = model.casefold()
    axes: list[tuple[str, set[str] | None]] = []
    for axis in _AXIS.finditer(source_text):
        # Localize the model axis so ratings later in the same extracted chunk
        # cannot be mistaken for additional model names or be emitted as facts.
        next_axis = _AXIS.search(source_text, axis.end())
        axis_end = min(
            axis.end() + 1200, next_axis.start() if next_axis else len(source_text)
        )
        section = source_text[axis.end() : axis_end]
        end = _END_AXIS.search(section)
        conformity = _CONFORMITY.search(section)
        ends = [item.start() for item in (end, conformity) if item is not None]
        if ends:
            section = section[: min(ends)]
        # The axis may contain other models, but no unexplained prose. Otherwise
        # a model mentioned in an adjacent example could acquire certificate scope.
        residual = _FINITE_AXIS.sub(" ", section)
        residual = _AXIS_DESCRIPTION.sub(" ", residual)
        residual = _AXIS_MODEL.sub(" ", residual)
        if re.sub(r"[\d\s\W_]+", "", residual):
            expanded = _shared_finite_models(section)
            # A model axis alone is not an independently useful passage. The
            # new shared-list form must also contain the original test claim.
            if expanded is not None and _SPECIMEN_CONFORMITY.search(source_text):
                axes.append((section, expanded))
        elif _AXIS_MODEL.search(section) or _FINITE_AXIS.search(section):
            axes.append((section, None))
    # Multiple distinct model axes need an explicit source relationship; do not
    # attach one certificate statement to a second, potentially unrelated list.
    if len(axes) != 1:
        return None
    section, expanded = axes[0]
    has_subject = (
        target in expanded
        if expanded is not None
        else bool(model_pattern(model).search(section))
    )
    for finite in _FINITE_AXIS.finditer(section):
        values = [value.strip() for value in finite["values"].split(",")]
        if len(values) < 2 or len(values) > 32 or len(set(values)) != len(values):
            continue
        candidates = {
            (finite["prefix"] + value + finite["suffix"]).casefold() for value in values
        }
        if target in candidates:
            has_subject = True
            break
    if not has_subject:
        return None
    # The named model is a deterministic expansion of the original finite axis
    # (or a literal source model). Do not expose the whole input chunk: an IEC
    # certificate can put model names next to Vmax/current/rated-power values.
    if marker is not None:
        label = marker.group(0)
    else:
        assert registration is not None
        label = f"Registration No.: {registration['number']}"
    output = [label, model]

    standard = statements.first_standard(source_text)
    if standard:
        output.append(standard)
    claim = _CONFORMITY.search(source_text)
    if claim is not None:
        output.append(claim.group(0))
    specimen = _SPECIMEN_CONFORMITY.search(source_text)
    if expanded is not None and specimen is not None:
        output.append(specimen.group(0))
    low_voltage = _LOW_VOLTAGE_CLAIM.search(source_text)
    if low_voltage is not None:
        output.append(low_voltage.group(0))
    limitation = _LIMITATION.search(source_text)
    if limitation is not None:
        output.append(limitation.group(0))
    return "\n".join(output)


def split_declaration(source_text: str) -> bool:
    return _SPLIT_DECLARATION.search(source_text) is not None


def certificate_fragment_text(
    source_text: str, model: str, *, subject_text: str = "", limitation_text: str = ""
) -> str | None:
    """Select only positive certificate statements and complete standard IDs."""
    if not _subject_allowed(source_text, model):
        return None
    declaration = _SPLIT_DECLARATION.search(source_text)
    if declaration:
        german = declaration["declaration"].casefold().startswith("wir")
        expected_following = (
            "Beachten Sie die folgenden Richtlinien und Vorschriften:"
            if german
            else "Comply with the following directives and regulations:"
        )
        directive = re.search(
            r"(?m)^[ \t]*RED Directive 2014/53/EU[ \t]*(?:●)?[ \t]*$",
            subject_text,
        )
        if (
            not re.match(
                r"\A\s*SMART COMMUNICATION BOX\s*\n\s*" + re.escape(model) + r"\s*\n",
                subject_text,
                re.IGNORECASE,
            )
            or expected_following not in subject_text
            or directive is None
        ):
            return None
        label = "Modell" if german else "Model"
        return "\n".join(
            (
                declaration["declaration"],
                f"{label}: {model}",
                expected_following,
                directive.group(0).strip(),
            )
        )
    lcie = statements.LCIE_CLAIM.search(source_text)
    if lcie:
        limitation = statements.LCIE_LIMITATION.search(limitation_text)
        if limitation is None:
            return None
        return "\n".join((model, lcie.group(0), limitation.group(0)))
    marker = next(
        (
            match.group(0)
            for pattern in (
                _CONTEXT,
                _CERTIFICATE_NUMBER,
                _LOW_VOLTAGE_CLAIM,
            )
            if (match := pattern.search(source_text)) is not None
        ),
        "",
    )
    if not marker:
        return None
    output = [marker, model]
    for pattern in (_CONFORMITY, _LIMITATION, _LOW_VOLTAGE_CLAIM):
        match = pattern.search(source_text)
        if match is not None and match.group(0) not in output:
            output.append(match.group(0))
    standard = statements.first_standard(source_text)
    if standard:
        output.append(standard)
    return "\n".join(output)
