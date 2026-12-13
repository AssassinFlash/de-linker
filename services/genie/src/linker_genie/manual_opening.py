"""Use a chapter heading for navigation inside a multilingual manual.

The PDF-level language can describe only its first half. A heading ranks an
already permitted passage. It never establishes which products the file covers.
"""

import re

_SCOPE = {
    "en": {
        "application scope",
        "scope of application",
        "scope of this manual",
        "about this manual",
    },
    "de": {
        "anwendungsbereich",
        "geltungsbereich",
        "zu diesem handbuch",
        "über dieses handbuch",
    },
}
_INSTALL = {
    "en": {
        "installation instructions",
        "installation environment requirements",
        "installation location requirements",
        "mounting instructions",
        "mechanical installation",
    },
    "de": {
        "aufstellung anleitung",
        "installationsanleitung",
        "anforderungen an die installationsumgebung",
        "anforderungen an den aufstellungsort",
        "mechanische installation",
        "montageanleitung",
    },
}


def chapter(section: str, lang: str) -> str | None:
    key = re.sub(r"^\s*[0-9.]+\s*", "", " ".join(section.casefold().split())).strip(
        " :"
    )
    if key in _INSTALL.get(lang, set()):
        return "installation"
    if key in _SCOPE.get(lang, set()):
        return "scope"
    return None
