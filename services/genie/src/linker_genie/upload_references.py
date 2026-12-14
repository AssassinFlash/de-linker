"""Resolve the customer's source request before any files are filtered by model.

A reference can restrict evidence. The publication check makes the independent
decision about whether a particular reading can be used.
"""

from __future__ import annotations

import re
from dataclasses import dataclass, field
from typing import Literal

from linker_genie import upload_parameters
from linker_genie.schema import AttachmentReading

_COMPARISON = re.compile(r"\b(?:compare|versus|vs|vergleiche[n]?)\b", re.IGNORECASE)
_CLAUSE = re.compile(r"(?<!\b\d)(?<!\b\d\d)\.|[!?;\n]|\b(?:but|aber)\b", re.IGNORECASE)
_DOCUMENT = re.compile(
    r"\b(?:(?P<plural>pdfs|documents|data\s?sheets|files|attachments|dokumente[n]?|dateien|anhänge[n]?|datenblätter[n]?)"
    r"|(?P<table>csv|xlsx|spreadsheet|tabelle)(?:[ -](?:file|attachment|datei))?"
    r"|(?P<single>data\s?sheet|document|file|pdf|attachment|datenblatt(?:s|es)?|dokument|datei|anhang|one))\b"
    r"(?P<numbers>\s+#?\d{1,3}\b(?:\s*(?:,|and|or|und|oder|with|mit)\s*#?\d{1,3}\b)*)?",
    re.IGNORECASE,
)
_FILES = re.compile(r"^(?:file|attachment|datei|anhang|anhäng)", re.IGNORECASE)
_ALTERNATIVE = re.compile(r"\b(?:or|oder)\b", re.IGNORECASE)
_READ_FROM = re.compile(
    r"\b(?:in|im|laut|from|aus)\s+(?:the|der|dem)?\s*$", re.IGNORECASE
)
_UPLOAD = re.compile(
    r"\b(?:this|my|uploaded|attached|diese[msrn]?|mein(?:e[msrn]?)?|hochgeladen\w*|angehängt\w*|beigefügt\w*)\b",
    re.IGNORECASE,
)
_UPLOADED_BY_USER = re.compile(
    r"\s+(?:I|we)\s+(?:just\s+)?(?:uploaded|attached)\b", re.IGNORECASE
)
_SITE = r"(?:website|site|webseite|online)"
_SITE_BEFORE = re.compile(rf"\b{_SITE}[-\s]+$", re.IGNORECASE)
_SITE_AFTER = re.compile(
    rf"\s+(?:on|from|auf|von)\s+(?:(?:the|your|der|ihrer)\s+)?{_SITE}\b", re.IGNORECASE
)
# The action belongs to the noun phrase in its own clause. Determiners and
# adjectives between command and document do not change the action.
_EXCLUDED_SOURCE = re.compile(
    r"\b(?:instead\s+of|rather\s+than|anstelle(?:\s+von)?|statt|ohne|without"
    r"|(?:not|never|don['’]t|nicht)\s+(?:use|read|rely\s+on|refer\s+to)"
    r"|(?:not|nicht)(?=\s*(?:$|(?:the|this|my|diese\w*|mein\w*|der|die|das|den|dem|des)\b))"
    r"|(?P<omit>ignore|exclude|disregard|ignorieren))\b",
    re.IGNORECASE,
)
_NEGATION = re.compile(r"\b(?:not|never|don['’]t|nicht)\s+$", re.IGNORECASE)
_USE_DE = r"(?:verwenden|benutzen|nutzen|berücksichtigen)"
_COMMAND_DE = re.compile(rf"\b{_USE_DE}\b", re.IGNORECASE)
_AFTER_DE = re.compile(
    rf"\s+(?:bitte\s+)?nicht\b(?:\s+(?P<verb>{_USE_DE})\b)?", re.IGNORECASE
)


# The proxy retains up to ten readings. An ordinal always counts from the
# conversation's start, even after older files have left the active window.
_EN_ORDER = "first second third fourth fifth sixth seventh eighth ninth tenth".split()
_DE_ORDER = "erst zweit dritt viert fünft sechst siebt acht neunt zehnt".split()
_ORDINAL = {word: i for i, word in enumerate(_EN_ORDER, 1)}
_ORDINAL.update(
    {
        word + ending: i
        for i, word in enumerate(_DE_ORDER, 1)
        for ending in ("e", "er", "es", "em", "en")
    }
)
_NUMERIC_ORDER = re.compile(r"\b(\d{1,3})(?:st|nd|rd|th|\.)", re.IGNORECASE)
_OLDER = re.compile(
    r"\b(?:older|earlier|previous|ältere\w*|vorherige\w*)\b", re.IGNORECASE
)
_LATEST = re.compile(r"\b(?:last|latest|newest|letzt\w*|neuest\w*)\b", re.IGNORECASE)


_COUNT = {
    word: n
    for words in (
        "one two three four five six seven eight nine ten",
        "ein zwei drei vier fünf sechs sieben acht neun zehn",
    )
    for n, word in enumerate(words.split(), 1)
}
_COUNT.update(dict.fromkeys(("both", "beide", "beiden"), 2))
_DETERMINERS = frozenset(
    "the der die das den dem des my this these those recently newly just and or und oder".split()
)
_COORDINATORS = frozenset({",", "and", "or", "und", "oder"})
_QUANTIFIERS = frozenset(
    "any anything all every everything either both alle alles beide nichts".split()
)
_NEGATIVE_DE = re.compile(r"\b(?:nichts|kein(?:e[rsnm]?)?)\b", re.IGNORECASE)

# Only a concrete parameter can narrow a refusal. "Anything", "contents",
# "parts list" and unknown objects keep the whole file out of the answer.
_PARAMETER_LINK = re.compile(
    r"\s+(?:in|im|from|of|on|aus|von|auf|laut)\s*$", re.IGNORECASE
)
_ARTICLE = re.compile(
    r"^(?:sie\s+)?(?:(?:the|die|das|den|der|kein(?:e[rsnm]?)?)\s+)?", re.IGNORECASE
)


@dataclass(frozen=True)
class Action:
    kind: Literal["include", "exclude", "exclude_parameter"]
    parameters: frozenset[str] = frozenset()


Medium = Literal["file", "document", "table"]


def _modifies_file(word: str) -> bool:
    return bool(
        word in _DETERMINERS
        or word in _ORDINAL
        or word in _COUNT
        or word.isdecimal()
        or _NUMERIC_ORDER.fullmatch(word)
        or _OLDER.fullmatch(word)
        or _LATEST.fullmatch(word)
        or _UPLOAD.fullmatch(word)
    )


@dataclass(frozen=True)
class FileObject:
    """Separate the instruction from the modifiers immediately on its object."""

    medium: Medium
    predicate: str
    modifiers: tuple[str, ...]
    numbers: str
    plural: bool

    @classmethod
    def parse(cls, before: str, doc: re.Match[str]) -> FileObject:
        words = before.casefold().split()
        cut = len(words)
        while cut and _modifies_file(words[cut - 1]):
            cut -= 1
        medium: Medium = "document"
        if doc["table"]:
            medium = "table"
        elif _FILES.match(doc[0]):
            medium = "file"
        return cls(
            medium,
            " ".join(words[:cut]),
            tuple(words[cut:]),
            doc["numbers"] or "",
            bool(doc["plural"]),
        )

    @property
    def coordinated(self) -> bool:
        return not self.predicate.strip(" ,") and (
            self.predicate == ","
            or bool(self.modifiers)
            and self.modifiers[0] in _COORDINATORS
        )

    @property
    def alternative(self) -> bool:
        return bool(_ALTERNATIVE.search(" ".join(self.modifiers) + self.numbers))

    def positions(self, size: int, complete: bool) -> set[int] | None:
        """Absolute ordinals need a complete history. A suffix can survive pruning."""
        positions = {_ORDINAL[w] for w in self.modifiers if w in _ORDINAL}
        positions.update(
            int(m[1]) for w in self.modifiers if (m := _NUMERIC_ORDER.fullmatch(w))
        )
        positions.update(int(n) for n in re.findall(r"\d+", self.numbers))
        if any(_OLDER.fullmatch(w) for w in self.modifiers):
            if size != 2:
                return None
            positions.add(1)
        if positions and (not complete or min(positions) < 1 or max(positions) > size):
            return None
        last = any(_LATEST.fullmatch(w) for w in self.modifiers)
        counts = {_COUNT[w] for w in self.modifiers if w in _COUNT}
        counts.update(int(w) for w in self.modifiers if w.isdecimal() and len(w) <= 3)
        if counts:
            if len(counts) != 1:
                return None
            count = counts.pop()
            if not 1 <= count <= size:
                return None
            if positions == {1} and not last:
                return set(range(1, count + 1))
            if last and not positions:
                return set(range(size - count + 1, size + 1))
            if count != size or positions or last:
                return None
        if last:
            positions.add(size)
        return positions


@dataclass(frozen=True)
class Reference:
    """Even an explicit comparison is bounded by the IDs the customer chose."""

    action: Literal["context", "single", "specified", "excluded", "ambiguous"]
    ids: frozenset[str] = frozenset()
    measurements: dict[str, frozenset[str]] = field(default_factory=dict)

    def whole(self, readings: list[AttachmentReading]) -> list[AttachmentReading]:
        return [r for r in self.permitted(readings) if r.id not in self.measurements]

    def permitted(self, readings: list[AttachmentReading]) -> list[AttachmentReading]:
        return [item for item in readings if item.id in self.ids]


def _exclusion(bridge: str) -> Action:
    link = _PARAMETER_LINK.search(bridge)
    if link:
        terms = re.split(r"\s+(?:and|or|und|oder)\s+", bridge[: link.start()].strip())
        names = [upload_parameters.quantity(_ARTICLE.sub("", term)) for term in terms]
        if all(names):
            return Action(
                "exclude_parameter", frozenset(name for name in names if name)
            )
    return Action("exclude")


def _action(obj: FileObject, clause: str, end: int, previous: Action) -> Action:
    phrase = obj.predicate
    action = _EXCLUDED_SOURCE.search(phrase)
    if action:
        if action["omit"] and _NEGATION.search(phrase[: action.start()]):
            return Action("include")
        return _exclusion(phrase[action.end() :])
    command = _COMMAND_DE.search(phrase)
    denied = _AFTER_DE.match(clause, end)
    if command and (_NEGATIVE_DE.search(phrase) or denied):
        return _exclusion(phrase[command.end() :])
    if denied and denied["verb"]:
        return _exclusion(phrase)
    # A coordinated noun may have its own complement ("and the
    # contents of ..."). An independent instruction resets the action.
    if previous.kind == "exclude":
        join, _, tail = phrase.partition(" ")
        head = tail.partition(" ")[0]
        if join in _COORDINATORS and (head in _DETERMINERS or head in _QUANTIFIERS):
            return _exclusion(tail)
    return previous if obj.coordinated else Action("include")


def _joint_denial(clause: str, docs: list[re.Match[str]]) -> bool:
    if len(docs) < 2:
        return False
    denied = _AFTER_DE.match(clause, docs[-1].end())
    return bool(
        denied
        and (denied["verb"] or _COMMAND_DE.search(clause, 0, docs[0].start()))
        and all(
            FileObject.parse(clause[a.end() : b.start()], b).coordinated
            for a, b in zip(docs, docs[1:], strict=False)
        )
    )


def resolve(message: str, readings: list[AttachmentReading]) -> Reference:
    if not readings:
        return Reference("context")
    pools: dict[Medium, list[str]] = {
        "file": [r.id for r in readings],
        "document": [
            r.id for r in readings if r.kind == "document" or r.pages is not None
        ],
        "table": [r.id for r in readings if r.kind == "list" and r.pages is None],
    }
    complete = all(rid == f"att{i}" for i, rid in enumerate(pools["file"], 1))
    selected: set[str] = set()
    collective: set[str] = set()
    ignored: set[str] = set()
    singular: list[list[str]] = []
    restricted: dict[str, set[str]] = {}
    external = False
    for clause in _CLAUSE.split(message):
        start = 0
        action = Action("include")
        docs = list(_DOCUMENT.finditer(clause))
        jointly_denied = _joint_denial(clause, docs)
        for doc in docs:
            before = clause[start : doc.start()]
            if doc[0].casefold() == "one" and not (selected or ignored):
                continue
            start = doc.end()
            obj = FileObject.parse(before, doc)
            action = (
                Action("exclude")
                if jointly_denied
                else _action(obj, clause, start, action)
            )
            if _SITE_BEFORE.search(before) or _SITE_AFTER.match(clause, start):
                external |= action.kind != "exclude"
                continue
            pool = pools[obj.medium]
            if not pool:
                continue
            positions = obj.positions(len(pool), complete)
            if positions is None:
                return Reference("ambiguous")
            ids = (
                frozenset(pool[n - 1] for n in positions)
                if positions
                else frozenset(pool)
            )
            if action.parameters:
                for rid in ids:
                    restricted.setdefault(rid, set()).update(action.parameters)
            if action.kind == "exclude":
                ignored.update(ids)
            elif obj.alternative and (selected or singular or len(positions) > 1):
                return Reference("ambiguous")
            elif positions or obj.medium == "table":
                selected.update(ids)
            elif obj.plural:
                collective.update(ids)
            elif (
                action.kind == "exclude_parameter"
                or _UPLOAD.search(before)
                or doc[0].casefold() in {"attachment", "anhang"}
                or _UPLOADED_BY_USER.match(clause, start)
                or _READ_FROM.search(before)
            ):
                singular.append(pool)
    asked = upload_parameters.requested(message) if restricted else frozenset()
    allowances = {rid: asked - excluded for rid, excluded in restricted.items()}
    if not selected:
        selected = collective - ignored
    if selected:
        if selected & ignored or singular:
            return Reference("ambiguous")
        return Reference("specified", frozenset(selected), allowances)
    if singular:
        ids = frozenset(singular[0]) - ignored
        if not ids:
            return Reference("excluded")
        if len(singular) > 1 and _COMPARISON.search(message):
            if len(ids) != len(singular):
                return Reference("ambiguous")
            return Reference("specified", ids, allowances)
        return Reference("single", ids, allowances)
    if external or ignored:
        return Reference("excluded")
    return Reference("context", frozenset(pools["file"]))
