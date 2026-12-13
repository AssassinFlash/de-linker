"""Report existing debt for triage. This output is never an input to the gate."""

from collections import Counter

from dependencies import forbidden, graph_of, references, route
from entries import FRONTENDS, views
from size import LIMIT
from snapshots import git, role, sources


def inventory(revision):
    files = sources(revision)
    refs = references(files)
    graph = graph_of(refs.runtime)
    paths = git("ls-tree", "-rz", "--name-only", revision).decode().split("\0")
    counts = Counter(kind for path in paths if (kind := role(path)))
    lengths = {
        path: len(text.splitlines())
        for path, text in files.items()
        if role(path) == "source"
    }
    live = set().union(*(views(root, graph) for root in FRONTENDS))
    return {
        "commit": revision,
        "roles": counts,
        "oversize": {path: size for path, size in lengths.items() if size > LIMIT},
        "review_size": {
            path: size for path, size in lengths.items() if 500 < size <= LIMIT
        },
        "edges": len(refs.runtime),
        "reverse_imports": sorted((a, b) for a, b in refs.runtime if forbidden(a, b)),
        "cyclic_edges": sorted((a, b) for a, b in refs.runtime if route(graph, b, a)),
        "landing_writers": refs.writers,
        "tested_without_known_entry": sorted(
            path
            for path in refs.tested - live
            if path.endswith((".jsx", ".tsx"))
            and role(path) == "source"
            and path.startswith(
                tuple(root.rsplit("/", 1)[0] + "/" for root in FRONTENDS)
            )
            and path not in FRONTENDS
        ),
    }
