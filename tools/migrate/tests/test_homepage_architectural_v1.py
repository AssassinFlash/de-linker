"""Guard the bilingual architectural homepage templates before publication."""

from __future__ import annotations

import re
from html.parser import HTMLParser
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parents[3]
TEMPLATES = ROOT / "plugins/linker-commerce/content/livecanvas"
PAGES = {"en": TEMPLATES / "home/home-en.html", "de": TEMPLATES / "de/home.html"}
HERO = {
    "en": ("Linking Value.", "Serving You."),
    "de": ("Wert verbinden.", "Für Sie da."),
}
PLANNER = {
    "en": "/solution-configurator/?compare=preliminary",
    "de": "/de/loesungskonfigurator/?compare=preliminary",
}
CAPSULES = {
    "en": [
        "Check GoodWe ESA battery compatibility",
        "Compare GoodWe and SAJ commercial systems",
        "10 kW storage systems",
    ],
    "de": [
        "GoodWe-ESA-Batteriekompatibilität prüfen",
        "GoodWe- und SAJ-Gewerbesysteme vergleichen",
        "10-kW-Speichersysteme",
    ],
}
ATTR = re.compile(r'([\w-]+)="([^"]*)"')
VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link"}
VOID |= {"meta", "param", "source", "track", "wbr"}


class Capsules(HTMLParser):
    """Collect the trimmed text content of every .hero-capsule element."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.items: list[str] = []
        self.active = False
        self.buf: list[str] = []
        self.stack: list[bool] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        classes = (dict(attrs).get("class") or "").split()
        root = not self.active and "hero-capsule" in classes
        if root:
            self.active = True
            self.buf = []
        if tag not in VOID:
            self.stack.append(root)

    def handle_endtag(self, tag: str) -> None:
        if tag not in VOID and self.stack and self.stack.pop():
            self.items.append("".join(self.buf).strip())
            self.active = False

    def handle_data(self, data: str) -> None:
        if self.active:
            self.buf.append(data)


def parse(language: str) -> tuple[str, list[str]]:
    html = PAGES[language].read_text()
    parser = Capsules()
    parser.feed(html)
    parser.close()
    return html, parser.items


@pytest.mark.parametrize("language", ["en", "de"])
def test_wrapper_hero_and_planner_entry(language: str) -> None:
    assert PAGES[language].is_file()
    html, _ = parse(language)
    assert html.startswith('<div class="app-refinement lc-block" id="home-a">')
    assert html.rstrip().endswith("</div>")
    heading = re.search(r"<h1\b[^>]*>(.*?)</h1>", html, re.S)
    first, second = HERO[language]
    assert heading and first in heading.group(1) and second in heading.group(1)
    heroes = re.findall(r'<img\b[^>]*\bclass="lk-hero-media"[^>]*>', html)
    assert len(heroes) == 1
    hero = dict(ATTR.findall(heroes[0]))
    assert hero["fetchpriority"] == "high" and hero["loading"] == "eager"
    assert hero.get("srcset") and hero.get("width") and hero.get("height")
    entry = re.search(
        r'data-linker-planner-entry="home-hero".*?<a\b[^>]*\bhref="([^"]+)"',
        html,
        re.S,
    )
    assert entry and entry.group(1) == PLANNER[language]


@pytest.mark.parametrize("language", ["en", "de"])
def test_genie_hero_contract_is_preserved(language: str) -> None:
    html, capsules = parse(language)
    section = re.search(
        r'<section id="genie-workbench" class="hero-cinematic[^"]*".*?</section>',
        html,
        re.S,
    )
    assert section
    block = section.group(0)
    for marker in (
        "hero-dialog",
        "hero-prompt",
        "hero-send",
        'data-linker-assistant-open="nameplate"',
        'data-linker-assistant-open="attach"',
        'data-linker-assistant-open="voice"',
    ):
        assert marker in block
    assert capsules == CAPSULES[language] and len(capsules) == 3


@pytest.mark.parametrize("language", ["en", "de"])
def test_lazy_videos_and_native_mounts(language: str) -> None:
    html, _ = parse(language)
    videos = [dict(ATTR.findall(tag)) for tag in re.findall(r"<video\b[^>]*>", html)]
    sources = [dict(ATTR.findall(tag)) for tag in re.findall(r"<source\b[^>]*>", html)]
    assert videos and len(sources) == len(videos)
    assert all(video.get("preload") == "none" for video in videos)
    assert all(video.get("src") is None for video in videos)
    assert all(
        source.get("data-src") and source.get("src") is None for source in sources
    )
    assert "<source src=" not in html and "<video src=" not in html
    assert '[linker_tool_walkthrough scene="home" default_step="0" bg="#ffffff"]' in (
        html
    )
    assert '[linker_journal_spotlight scene="home" bg="#f5f4ef"]' in html
