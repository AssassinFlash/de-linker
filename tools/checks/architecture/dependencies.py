"""Static dependencies, keyed by repository path rather than import spelling."""

import ast
from collections import defaultdict, deque
from dataclasses import dataclass
from functools import cache

from adapters import javascript_edges, php_references
from snapshots import role

GENIE_ROOT = "services/genie/"
ENGINE_ROOT = "services/engine/"
GENIE = GENIE_ROOT + "src/linker_genie/"
ENGINE = ENGINE_ROOT + "src/linker_engine/"


class PythonImports(ast.NodeVisitor):
    def __init__(self, package):
        self.package = package
        self.names = set()

    def visit_If(self, node):
        if (
            isinstance(node.test, ast.Name)
            and node.test.id == "TYPE_CHECKING"
            or isinstance(node.test, ast.Attribute)
            and node.test.attr == "TYPE_CHECKING"
        ):
            for line in node.orelse:
                self.visit(line)
        else:
            self.generic_visit(node)

    def visit_Import(self, node):
        self.names.update(alias.name for alias in node.names)

    def visit_ImportFrom(self, node):
        components = self.package.copy() if node.level else []
        if node.level > 1:
            components = components[: -(node.level - 1)]
        if node.module:
            components.append(node.module)
        prefix = ".".join(components)
        self.names.add(prefix)
        self.names.update(f"{prefix}.{alias.name}" for alias in node.names)


@cache
def python_imports(path, text, relative):
    package = relative.split("/")[:-1]
    visitor = PythonImports(package)
    visitor.visit(ast.parse(text, filename=path))
    return visitor.names


def python_module(relative):
    return relative.removesuffix(".py").removesuffix("/__init__").replace("/", ".")


def python_edges(files):
    packages = {}
    local = defaultdict(dict)
    sources = {}
    scripts = {}
    for path in sorted(files):
        if not path.endswith(".py"):
            continue
        root = next((r for r in (GENIE_ROOT, ENGINE_ROOT) if path.startswith(r)), None)
        if "/src/" in path:
            relative = path.split("/src/", 1)[1]
            packages[python_module(relative)] = path
        elif root or path.startswith("tools/checks/"):
            # Script search paths belong to the service that runs them.
            root = root or "tools/checks/"
            relative = path.removeprefix(root)
            local[root][python_module(relative)] = path
            directory, _, filename = path.rpartition("/")
            scripts[directory, python_module(filename)] = path
            short = ("ops/", "eval/") if root == GENIE_ROOT else ("ops/", "scripts/")
            if relative.startswith(short):
                local[root][python_module(relative.split("/", 1)[1])] = path
        else:
            continue
        if role(path) == "source":
            sources[path] = root, relative
    edges = set()
    for path, (root, relative) in sources.items():
        # Direct entrypoints such as eval/judges/score.py import peer scripts
        # by basename. An installed src package never sees this fallback.
        directory = path.rpartition("/")[0]
        for name in python_imports(path, files[path], relative):
            dest = scripts.get((directory, name)) or local[root].get(
                name, packages.get(name)
            )
            if dest and dest != path:
                edges.add((path, dest))
    return edges


@dataclass
class References:
    runtime: set[tuple[str, str]]
    writers: list[str]
    tested: set[str]


def references(files):
    php, writers = php_references(files)
    js = javascript_edges(files)
    runtime = python_edges(files) | {(a, b) for a, b in js | php if role(a) == "source"}
    return References(
        runtime,
        [p for p in writers if role(p) == "source"],
        {b for a, b in js if role(a) == "test"},
    )


def forbidden(source, target):
    if role(target) == "test":
        return True
    if source.startswith("apps/planner/src/"):
        if target.startswith(("@wordpress/", "plugins/")):
            return True
        if source.startswith(("apps/planner/src/domain/", "apps/planner/src/data/")):
            return target.startswith("apps/planner/src/components/")
    if source.startswith("plugins/") and target.startswith("apps/planner/src/"):
        return True
    if source.startswith("plugins/linker-commerce/includes/Mail/"):
        return target.startswith(
            (
                "plugins/linker-commerce/includes/Landing/",
                "plugins/linker-commerce/includes/Presentation/",
            )
        )
    if source.startswith(GENIE_ROOT) and target.startswith(ENGINE_ROOT):
        return True
    if source.startswith(ENGINE_ROOT) and target.startswith(GENIE_ROOT):
        return True
    if source.startswith(GENIE):
        if target in (GENIE + "routing/turn.py", GENIE + "routing/page_context.py"):
            return source != GENIE + "understand.py"
        return target in (
            GENIE + "route.py",
            GENIE + "app.py",
        )
    if source.startswith(ENGINE):
        return target in (
            ENGINE + "app.py",
            ENGINE + "application.py",
        )
    return False


def graph_of(edges):
    graph = defaultdict(set)
    for source, target in edges:
        graph[source].add(target)
    return graph


def route(graph, start, end):
    queue = deque([(start, [start])])
    seen = {start}
    while queue:
        here, trail = queue.popleft()
        if here == end:
            return trail
        for target in sorted(graph.get(here, set()) - seen):
            seen.add(target)
            queue.append((target, trail + [target]))
    return []


def regressions(previous, candidate, moved):
    if len(candidate.writers) > max(1, len(previous.writers)):
        yield "duplicate-writer linker_lp_inquiries " + ", ".join(candidate.writers)
    before, after = previous.runtime, candidate.runtime
    names = {old: new for new, old in moved.items()}
    old = {(names.get(a, a), names.get(b, b)) for a, b in before}
    graph = graph_of(after)
    for a, b in sorted(after):
        added = (a, b) not in old
        if forbidden(a, b) and (
            added or not forbidden(moved.get(a, a), moved.get(b, b))
        ):
            yield f"reverse-import {a} -> {b}"
        if added and (back := route(graph, b, a)):
            yield "cycle " + " -> ".join([a, *back])
