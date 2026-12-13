"""Production roots are explicit. A lost static path alone warrants investigation."""

from dependencies import graph_of
from snapshots import role

FRONTENDS = (
    "apps/planner/src/main.tsx",
    "apps/solution-lp/src/main.tsx",
    "plugins/linker-tools/src/genie/index.tsx",
)
PLUGINS = (
    "plugins/linker-commerce/linker-commerce.php",
    "plugins/linker-tools/linker-tools.php",
    "plugins/linker-i18n/linker-i18n.php",
)


def views(root, graph):
    seen = {root}
    todo = [root]
    while todo:
        for target in graph.get(todo.pop(), ()):
            if target not in seen and role(target) == "source":
                todo.append(target)
                seen.add(target)
    return {p for p in seen - {root} if p.endswith((".tsx", ".jsx"))}


def entry_findings(previous, candidate, before, after, moved):
    for path in FRONTENDS + PLUGINS:
        if path in previous and path not in candidate:
            yield True, f"entry-removed {path}"
    old_graph, graph = graph_of(before.runtime), graph_of(after.runtime)
    old, live = set(), set()
    for root in FRONTENDS:
        prior = views(root, old_graph)
        current = views(root, graph)
        if root in candidate and prior and not current:
            yield True, f"entry-unlinked {root} lost all local UI modules"
        old.update(prior)
        live.update(current)
    for path in sorted(candidate.keys() - live):
        if moved.get(path, path) in old:
            reason = "review-test-only" if path in after.tested else "review-entry"
            yield False, f"{reason} {path} lost its last known static route"
