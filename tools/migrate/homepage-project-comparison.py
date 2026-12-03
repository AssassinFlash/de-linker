"""Preview, publish or restore the bilingual homepage configurator showcase."""

from __future__ import annotations

import argparse
import json
import re
from pathlib import Path
from urllib.parse import urlsplit

import reviewed_page_pair as wp
from reviewed_page_pair import changes, verify_published, write

TEMPLATES = (
    Path(__file__).resolve().parents[2]
    / "plugins/linker-commerce/content/livecanvas/home-configurator"
)
MOUNT = '[linker_planner mode="home"]\n'
CAPABILITIES = '<section class="home-trust" id="capabilities">'
SERVICES = '<section id="services">'
TESTIMONIALS = '<section id="testimonials">'
SHOWCASE = 'id="configurator-showcase"'
HERO_LINK = re.compile(
    r'(data-linker-planner-entry="home-hero"[^>]*>\s*<a\b[^>]*?\bhref="'
    r"(?:/solution-configurator/|/de/loesungskonfigurator/))"
    r'(?:#sc-preliminary-options|\?compare=preliminary)"'
)


def place(content: str, markup: str) -> str:
    """Keep every other byte of both neighboring LiveCanvas sections."""
    if (
        content.count(SERVICES) != 1
        or content.count(TESTIMONIALS) != 1
        or content.index(SERVICES) > content.index(TESTIMONIALS)
    ):
        raise ValueError("Expected the services section before testimonials")
    if markup.count(SHOWCASE) != 1 or not markup.startswith("<section"):
        raise ValueError("Expected the published configurator showcase template")
    if content.count(MOUNT) == 1 and MOUNT + CAPABILITIES in content:
        content = content.replace(MOUNT, "", 1)
    if "[linker_planner" in content:
        raise ValueError("Unrecognized planner mount on the homepage")
    content, links = HERO_LINK.subn(r'\g<1>?compare=preliminary"', content)
    if links != 1:
        raise ValueError("Expected the existing homepage hero comparison link")
    placement = markup + "\n" + TESTIMONIALS
    if SHOWCASE in content:
        if content.count(SHOWCASE) == 1 and placement in content:
            return content
        raise ValueError("The installed showcase differs from the published template")
    return content.replace(TESTIMONIALS, placement, 1)


def planned(pages: dict[str, str], ids: tuple[int, int]) -> dict[str, str]:
    return {
        str(post): place(
            pages[str(post)], (TEMPLATES / f"showcase-{lang}.html").read_text().strip()
        )
        for post, lang in zip(ids, ("en", "de"), strict=True)
    }


def contact_entries(content: str, configurator: str, contact: str) -> str:
    """Update both inquiry links inside the published showcase, retaining the rest of the page."""
    opening = '<section id="configurator-showcase"'
    if content.count(opening) != 1:
        raise ValueError("Expected one published homepage showcase")
    before, section = content.split(opening)
    body, closing, after = section.partition("</section>")
    old = f'href="{configurator}?view=inquiry"'
    new = f'href="{contact}"'
    if not closing or body.count(old) + body.count(new) != 2:
        raise ValueError("Expected both inquiry links in the homepage showcase")
    return before + opening + body.replace(old, new) + closing + after


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--wp", required=True, help="WP-CLI command prefix")
    parser.add_argument("--en", required=True, type=int)
    parser.add_argument("--de", required=True, type=int)
    action = parser.add_mutually_exclusive_group()
    action.add_argument("--remove", action="store_true", help="Replace the old form")
    action.add_argument(
        "--update-inquiry-links",
        action="store_true",
        help="Point the two links in each published showcase to the contact form",
    )
    action.add_argument("--restore", type=Path, metavar="BACKUP")
    parser.add_argument("--backup", type=Path, help="Local pre-release page pair")
    args = parser.parse_args()

    ids = (args.en, args.de)
    current = wp.read(args.wp, *ids)
    site = current["home"]
    if args.restore:
        backup = json.loads(args.restore.read_text())
        original = backup["before"]
        if (
            original["home"] != site
            or original["pages"].keys() != current["pages"].keys()
        ):
            raise ValueError("The recovery point belongs to another homepage pair")
        if current == original:
            print(f"{site} {ids}: homepage pair already restored")
            return
        verify_published(backup, current)
        saved = write(args.wp, ids, current, original["pages"], original["metadata"])
        if saved != original:
            raise RuntimeError("The original homepage pair did not read back")
        print(f"{site} {ids}: original homepages and translation metadata restored")
        return

    if args.update_inquiry_links:
        after = {
            str(args.en): contact_entries(
                current["pages"][str(args.en)], "/solution-configurator/", "/contact/"
            ),
            str(args.de): contact_entries(
                current["pages"][str(args.de)],
                "/de/loesungskonfigurator/",
                "/de/kontakt/",
            ),
        }
    else:
        after = planned(current["pages"], ids)
    suffix = "-contact-links" if args.update_inquiry_links else ""
    path = args.backup or (
        Path.home()
        / "de-linker-data"
        / "acceptance"
        / "home-showcase"
        / f"{urlsplit(site).netloc.replace(':', '-')}-{args.en}-{args.de}{suffix}.json"
    )
    if after == current["pages"]:
        if (args.remove or args.update_inquiry_links) and path.exists():
            verify_published(json.loads(path.read_text()), current)
        print(f"{site} {ids}: localized showcases already in place")
        return
    if not args.remove and not args.update_inquiry_links:
        print(
            f"{site} {ids}: replace the embedded planner and insert the EN/DE showcases"
        )
        return
    # Pending source edits retain their translator state. A synced pair records
    # the complete native postimage before WordPress can commit either page.
    metadata = current["metadata"]
    if current["current"]:
        preview = wp.invoke(
            args.wp,
            {
                "mode": "preview_page_adoption",
                "changes": changes(ids, current["pages"], after),
            },
        )
        metadata = preview["expected_metadata"]
    snapshot = {"before": current, "published_pages": after}
    if metadata != current["metadata"]:
        snapshot["published_metadata"] = metadata
    path.parent.mkdir(parents=True, exist_ok=True)
    if path.exists():
        backup = json.loads(path.read_text())
        if backup != snapshot:
            raise ValueError("The recovery point contains a different homepage pair")
    else:
        with path.open("x") as backup_file:
            json.dump(snapshot, backup_file, ensure_ascii=False)
    write(args.wp, ids, current, after, metadata, adopt=current["current"])
    print(f"{site} {ids}: published and verified both showcases; recovery point {path}")


if __name__ == "__main__":
    main()
