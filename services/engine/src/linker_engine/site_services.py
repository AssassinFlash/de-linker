"""Load one validated product generation without constructing an HTTP application."""

from __future__ import annotations

import hashlib
import json
import os
from dataclasses import dataclass
from functools import cached_property
from pathlib import Path

from . import version
from .compatibility import Compatibility
from .engine import Engine
from .products import Products
from .publication import Publication
from .pvgis import Pvgis
from .roof import service as roof_service
from .selections import Selections


@dataclass
class Settings:
    feed: Path
    compatibility: Path
    cache: Path

    @classmethod
    def from_environment(cls) -> Settings:
        missing = [
            name
            for name in ("LINKER_ENGINE_FEED", "LINKER_ENGINE_COMPATIBILITY")
            if not os.environ.get(name)
        ]
        if missing:
            raise RuntimeError(f"set {', '.join(missing)}")
        cache = os.environ.get("LINKER_ENGINE_CACHE") or str(
            Path.home() / ".cache" / "linker-engine"
        )
        return cls(
            feed=Path(os.environ["LINKER_ENGINE_FEED"]),
            compatibility=Path(os.environ["LINKER_ENGINE_COMPATIBILITY"]),
            cache=Path(cache),
        )


class Services:
    """The loaded data and clients, created once per process."""

    def __init__(self, settings: Settings, source: tuple[bytes, ...]) -> None:
        self.settings = settings
        feed_path = settings.feed.resolve()
        manifest_path = feed_path.parent / "manifest.json"
        feed = feed_path.read_bytes()
        compatibility = (
            feed_path.parent / "compatibility.json"
            if manifest_path.exists()
            else settings.compatibility
        ).read_bytes()
        if manifest_path.exists():
            generation = json.loads(manifest_path.read_text())
            if (
                generation["feed_sha256"] != hashlib.sha256(feed).hexdigest()
                or generation["compatibility_sha256"]
                != hashlib.sha256(compatibility).hexdigest()
            ):
                raise ValueError("engineering generation bytes do not match manifest")
        loaded_feed = json.loads(feed)
        if "compatibility" not in loaded_feed:
            raise ValueError("current Woo compatibility projection is required")
        projection = loaded_feed["compatibility"]
        if not isinstance(projection, dict) or projection.get(
            "version"
        ) != loaded_feed.get("compatibility_version"):
            raise ValueError("feed and compatibility are not one generation")
        compatibility = json.dumps(
            projection,
            sort_keys=True,
            separators=(",", ":"),
            ensure_ascii=False,
        ).encode()
        self.publication = Publication(loaded_feed)
        self.engine = Engine(
            products=Products.from_feed(json.loads(feed)),
            compatibility=Compatibility(json.loads(compatibility)),
            pvgis=Pvgis(settings.cache / "pvgis"),
        )
        self.selections = Selections(settings.cache / "private")
        self.version = version.digest(source, feed, compatibility)

    @cached_property
    def roof(self) -> roof_service.RoofService:
        return roof_service.RoofService(self.settings.cache / "lod2")


# Captured after module imports, before a running app accepts any requests.
# Publishing uses immutable releases; later feed writes cannot relabel loaded data.
SOURCE = version.source_bytes(Path(__file__).resolve().parent)
