"""Translate package-native imports to repository paths, using only candidate files."""

import json
import os
import posixpath
import subprocess
from pathlib import Path

from snapshots import SCRIPT


def parse(files, executable, script):
    if not files:
        return {}
    output = subprocess.check_output(
        [executable, str(Path(__file__).with_name(script))],
        input=json.dumps(files).encode(),
    )
    parsed = json.loads(output)
    if parsed.keys() != files.keys():
        raise ValueError(f"{script} did not process all inputs")
    return parsed


def js_target(path, specifier, files):
    if not specifier.startswith("."):
        return specifier if specifier.startswith("@wordpress/") else None
    base = posixpath.normpath(
        posixpath.join(posixpath.dirname(path), specifier.split("?")[0])
    )
    if base in files:
        return base
    name, suffix = posixpath.splitext(base)
    if suffix in (".js", ".jsx", ".mjs", ".cjs"):
        for ext in (".ts", ".tsx", ".mts", ".cts"):
            if name + ext in files:
                return name + ext
    for prefix in (base, base + "/index"):
        for ext in SCRIPT:
            if prefix + ext in files:
                return prefix + ext
    return None


def javascript_edges(files):
    sources = {path: text for path, text in files.items() if path.endswith(SCRIPT)}
    imports = parse(sources, "node", "imports.mjs")
    return {
        (path, target)
        for path, names in imports.items()
        for name in names
        if (target := js_target(path, name, sources))
    }


def php_references(files):
    prefixes = {
        "plugins/linker-commerce/includes/": "Linker\\Commerce\\",
        "plugins/linker-tools/includes/": "Linker\\Tools\\",
        "plugins/linker-i18n/includes/": "Linker\\I18n\\",
    }
    sources = {
        path: text
        for path, text in files.items()
        if path.endswith(".php")
        and path.startswith(("plugins/", "mu-plugins/", "themes/"))
    }
    classes = {
        namespace + path[len(prefix) : -4].replace("/", "\\"): path
        for path in sources
        for prefix, namespace in prefixes.items()
        if path.startswith(prefix)
    }
    imports = parse(sources, os.environ.get("PHP", "php"), "imports.php")
    writers = [path for path, info in imports.items() for _ in range(info["inserts"])]
    edges = {
        (path, classes[name])
        for path, info in imports.items()
        for name in info["targets"]
        if name in classes and path != classes[name]
    }
    return edges, writers
