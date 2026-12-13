"""CI paths, package ownership and the exact inputs covered by each proof."""

import re


LANES = (
    "presentation",
    "php",
    "js",
    "python",
    "content",
    "build",
    "commerce",
    "native",
    "planner",
    "engine",
    "genie",
)
FULL_LANES = (
    "php",
    "js",
    "python",
    "content",
    "build",
    "native",
    "planner",
    "engine",
    "genie",
)
WORKFLOW = ".github/workflows/check.yml"

# Modules name complete package checks, not individual assertions. PHP clients
# retain native authority checks; compiled JS is reproduced only for JS inputs.
PHP_PROJECTS = {
    "commerce": "plugins/linker-commerce",
    "tools": "plugins/linker-tools",
    "i18n": "plugins/linker-i18n",
    "mu": "mu-plugins",
    "local": "tools/local",
}
PYTHON_PROJECTS = {
    "local": "tools/local",
    "migrate": "tools/migrate",
    "pull": "tools/pull",
    "cutover": "tools/cutover",
}
NATIVE_GROUPS = ("core", "mail", "inquiry", "inventory", "runtime", "admin")
MODULE_COMMANDS = {
    **{
        f"php:{name}": ("just", "ci-php-package", path)
        for name, path in PHP_PROJECTS.items()
    },
    **{
        f"js:{name}": ("just", "ci-js-package", name)
        for name in ("commerce", "tools", "e2e")
    },
    **{
        f"python:{name}": ("just", "ci-python-package", path)
        for name, path in PYTHON_PROJECTS.items()
    },
    "python:harnesses": ("just", "ci-python-harnesses"),
    **{
        f"build:{name}": ("just", "ci-build-package", name)
        for name in ("commerce", "tools")
    },
    **{
        f"native:{name}": ("just", "ci-native", name, "smoke") for name in NATIVE_GROUPS
    },
    **{
        name: ("just", "ci-" + name)
        for name in ("content", "presentation", "planner", "engine", "genie")
    },
}
FULL_MODULES = tuple(module for module in MODULE_COMMANDS if module != "presentation")
# Presentation still lacks a reconstructed diff-condition proof. Planner
# additionally verifies its native merge parents and conditional PHP check.
DIFF_GUARDED_MODULES = {"presentation"}
CONTROL_INPUTS = (
    WORKFLOW,
    "justfile",
    "tools/build.just",
    "tools/checks/ci_scope.py",
    "tools/checks/ci_inputs.py",
    "tools/checks/ci_selection.py",
    "tools/checks/ci_preflight.py",
    "tools/checks/ci_phase.sh",
    "tools/checks/ci_engine_tests.py",
    "tools/checks/test_ci_scope.py",
    "tools/checks/test_ci_preflight.py",
    # A source scanner and its data change which files a content proof reads,
    # so no earlier proof survives a change to them.
    "tools/checks/i18n_sources.py",
    "tools/checks/commerce-terms.py",
    "tools/checks/warehouse-stock-claims.py",
    "tools/checks/commerce-terms.txt",
    "tools/checks/commerce-terms-baseline.json",
    ".gitattributes",
    ".gitmodules",
    ".editorconfig",
)

# Scanner tests `just ci-content` runs. Their changes select the content lane
# rather than the unprovable-everything fallback above.
CONTENT_TESTS = (
    "tools/checks/test_i18n_sources.py",
    "tools/checks/test_commerce_terms.py",
    "tools/checks/test_warehouse_stock_claims.py",
)

# Docs are inputs only where a current check actually opens them. Reports and
# guidance must not invalidate an otherwise identical successful package run.
ENGINE_DOC_INPUTS = (
    "docs/research/2026-10-23-pv-inputs/raw/",
    "docs/research/2026-10-24-pv-generation/raw/",
)
GENIE_MIGRATION_INPUTS = ("tools/migrate/1132-h2-port-current.json",)
GENIE_DOC_INPUTS = (
    "docs/research/2026-10-17-deepseek-flash-vision/raw/datasheet-probe.pdf",
    "docs/research/2026-10-20-campaign-330/harness/regrade.py",
    "docs/research/2026-10-20-campaign-330/harness/summary.py",
    "docs/research/2026-10-20-campaign-330/harness/fixtures/339/manifest.json",
    "docs/research/2026-10-20-campaign-330/harness/fixtures/certificate/esa-5-30kw-rated-output.txt",
    "docs/research/2026-10-20-campaign-330/round3-runs.jsonl",
    "docs/research/2026-10-20-campaign-330/verdicts.jsonl",
    "docs/research/2026-10-20-campaign-334/harness/cases.py",
    "docs/research/2026-10-20-campaign-334/harness/corpus.py",
    "docs/research/2026-10-20-campaign-334/harness/grade.py",
    "docs/research/2026-10-20-campaign-334/harness/poison.py",
    "docs/acceptance/2026-10-20/339/case-map.md",
    "docs/acceptance/2026-10-20/405/cases.md",
)
HARNESS_EXTERNAL_INPUTS = (
    "docs/research/2026-10-20-campaign-330/verdicts.jsonl",
    "docs/research/2026-10-20-campaign-330/round3-runs.jsonl",
    "docs/research/2026-10-20-campaign-332/verdicts.jsonl",
    "docs/research/2026-10-17-deepseek-flash-vision/raw/nameplate-probe.png",
    "services/genie/eval/attachments/photos/goodwe-gw10k-et.jpg",
)
MIGRATE_DOC_INPUTS = (
    "docs/faq/goodwe-gw60k-sts-g10.json",
    "docs/debt/DE-PARITY-2026-10-13.md",
)
# local's real release test imports this current, stdlib-only engine guard.
LOCAL_ENGINE_INPUTS = (
    "services/engine/src/linker_engine/__init__.py",
    "services/engine/src/linker_engine/planning/__init__.py",
    "services/engine/src/linker_engine/planning/project_input_floor.py",
    "services/engine/src/linker_engine/planning/project_input_contracts.py",
)
# The offline admin fixture directly requires these PHP definitions.
LOCAL_FIXTURE_INPUTS = (
    "plugins/linker-commerce/includes/Mail/TestMode.php",
    "plugins/linker-commerce/includes/Registration/ApprovalState.php",
    "plugins/linker-commerce/includes/Registration/Approval.php",
)
LOCAL_PREFLIGHT_INPUTS = (
    "tools/local/src/linker_local/__init__.py",
    "tools/local/src/linker_local/instance.py",
    "tools/local/src/linker_local/registry.py",
    "tools/local/src/linker_local/processes.py",
)

# Engine's browser contract tests execute Planner domain/data modules via Node;
# npm ci also runs the package's postinstall. Keep those inputs in both the
# selection and proof, alongside the schemas and shared fixture families.
ENGINE_PLANNER_INPUTS = (
    "apps/planner/src/domain/",
    "apps/planner/src/data/",
    "apps/planner/src/contracts/",
    # The engine country-rule tests pin this component's per-basis source dates.
    "apps/planner/src/components/CountryRuleForm.tsx",
    "apps/planner/tests/fixtures/",
    "apps/planner/package.json",
    "apps/planner/package-lock.json",
    "apps/planner/bin/echarts-types.mjs",
)
ENGINE_PUBLICATION_INPUTS = (
    "plugins/linker-commerce/includes/Products/Publication.php",
    "plugins/linker-commerce/includes/Products/Publication/",
)
GENIE_COMMERCE_INPUTS = (
    "plugins/linker-commerce/includes/Abilities/",
    "plugins/linker-commerce/includes/Products/SelectionFacts.php",
    "plugins/linker-commerce/includes/Products/SelectionFactSet.php",
    *ENGINE_PUBLICATION_INPUTS,
)
CABLE_ADOPTION = "plugins/linker-commerce/data/cable-references.json"
COMMERCE_PROTECTION_CLIENT = "plugins/linker-commerce/src/protection/client.ts"
COMMERCE_COMPATIBILITY = "plugins/linker-commerce/data/compatibility.json"
PLANNER_CHUNK = re.compile(
    r"plugins/linker-tools/build/planner/assets/([A-Za-z0-9_-]+)-[A-Za-z0-9_-]{8}\.js"
)


def under(path, roots):
    return any(
        path == root or path.startswith(root.rstrip("/") + "/") for root in roots
    )


def engine_planner_input(path):
    # Engine invokes specific runtime modules with Node, not Planner's separate
    # `node --test` entrypoints. Keep the naming rule shared by picker/proof.
    if path.startswith("apps/planner/src/") and re.search(
        r"\.test\.[cm]?[jt]sx?$", path
    ):
        return False
    return under(path, ENGINE_PLANNER_INPUTS)


def local_test_module(path):
    return (
        path.startswith("tools/local/tests/")
        and path.rsplit("/", 1)[-1].startswith("test_")
        and path.endswith(".py")
    )


def commerce_migration_input(path):
    # PHP analyzers visit migration PHP and the Commerce fixture reads migration
    # data; the Python CLI and its tests have their own migration lane.
    return path.startswith("tools/migrate/") and not path.endswith(".py")


def plugin_js_test_owner(path):
    """Entrypoints consumed only by a plugin's complete JS check recipe.

    Build manifests and gettext scans explicitly omit colocated .test files.
    Keep unmarked JS/PHP loader fixtures and all configuration in their wider
    scopes: PHP unit tests invoke tests/js/genie-loader-*.mjs themselves.
    """
    match = re.fullmatch(
        r"plugins/linker-(commerce|tools)/src/.+\.test\.[jt]sx?",
        path,
    )
    if match:
        return match[1]
    if re.fullmatch(r"plugins/linker-tools/tests/e2e/.+\.spec\.ts", path):
        return "tools"
    if re.fullmatch(r"plugins/linker-commerce/tests/js/.+\.test\.mjs", path):
        return "commerce"
    return None


def fixture_consumers(path):
    modules: set[str] = set()
    if under(path, ENGINE_DOC_INPUTS):
        modules.update(("engine", "planner"))
    if under(path, GENIE_DOC_INPUTS) or under(path, GENIE_MIGRATION_INPUTS):
        modules.add("genie")
    if under(path, MIGRATE_DOC_INPUTS):
        modules.add("python:migrate")
    if under(path, HARNESS_EXTERNAL_INPUTS):
        modules.add("python:harnesses")
    # These existing Python packages also exercise their own harness sources.
    if re.match(
        r"docs/research/2026-10-20-campaign-\d+/harness/", path
    ) and not path.endswith((".md", ".rst", ".txt")):
        modules.add("python:harnesses")
    return modules


def non_runtime_path(path):
    return (document(path) or acceptance_record(path)) and not fixture_consumers(path)


def module_lane(module):
    return module.split(":", 1)[0]


def module_project(module):
    kind, _, name = module.partition(":")
    if kind == "php":
        return PHP_PROJECTS[name]
    if kind == "python":
        return PYTHON_PROJECTS.get(name, "harnesses")
    return name


def module_matrix(modules, lane):
    # A skipped job still gets a nonempty valid matrix expression.
    return [
        module_project(module) for module in modules if module_lane(module) == lane
    ] or ["none"]


def module_job_name(module):
    lane = module_lane(module)
    prefix = {
        "php": "php-lane",
        "js": "js-lane",
        "python": "python-lane",
        "native": "mu-smoke",
    }.get(lane, lane)
    return prefix + " (" + module_project(module) + ")" if ":" in module else prefix


def module_inputs(module):
    """Complete packages plus explicit inputs read across package boundaries.

    PHP contracts intentionally retain their coupled companion includes/fixture
    roots; native loads the installed plugins and Genie's real page-cache probe.
    Neither uses all services/tools/docs as a substitute for those dependencies.
    """
    lane = module_lane(module)
    shared = CONTROL_INPUTS
    commerce = "plugins/linker-commerce/"
    tools = "plugins/linker-tools/"
    i18n = "plugins/linker-i18n/"
    php_shared = "tools/php/"
    engine_feed = "services/engine/tests/fixtures/feed.json"
    size_hint = "services/genie/tests/fixtures/size-hint-urls.json"
    if lane == "php":
        name = module.split(":", 1)[1]
        dependencies = {
            "commerce": (
                tools + "includes/Genie/",
                tools + "includes/Protection/EnginePublication.php",
                i18n + "includes/",
                i18n + "tests/fixtures/live/",
                "tools/migrate/",
                "tools/faq/wordpress.php",
                engine_feed,
                size_hint,
            ),
            "tools": (commerce, i18n + "includes/"),
            "i18n": (commerce + "includes/Digest/Block.php",),
            "mu": (),
            "local": (),
        }
        return (*shared, PHP_PROJECTS[name], php_shared, *dependencies[name])
    if lane == "native":
        return (
            *shared,
            commerce,
            tools,
            i18n,
            "mu-plugins/",
            "tools/local/",
            "tools/checks/",
            "tests/e2e/fixtures/",
            *(("services/genie/",) if module == "native:inquiry" else ()),
        )
    if lane in {"presentation", "content"}:
        # Catalog/source scanners inspect all plugin surfaces. CI runner tests
        # also import linker-local; no acceptance report is scanner input.
        return (
            *shared,
            commerce,
            tools,
            i18n,
            "tools/checks/",
            "tools/local/",
            "apps/planner/src/",
            "themes/",
        )
    if lane in {"js", "build"}:
        name = module.split(":", 1)[1]
        if name == "e2e":
            return (*shared, "tests/e2e/")
        if name == "commerce":
            return (
                *shared,
                commerce,
                "apps/solution-lp/",
                tools + "bin/build-manifest.mjs",
                tools + "package.json",
                tools + "package-lock.json",
            )
        inputs = (*shared, tools, "apps/planner/", "fixtures/planning/")
        # The real client drives the Tools conversation recovery tests.
        return (*inputs, COMMERCE_PROTECTION_CLIENT) if lane == "js" else inputs
    if lane == "planner":
        return (
            *shared,
            "apps/planner/",
            "fixtures/planning/",
            tools + "bin/",
            tools + "build/",
            # Conditional ci-planner-php executes the actual mount/asset PHP
            # when a Planner build changes; its transitive namespace, cache
            # helper and PHPUnit bootstrap belong to the reusable proof too.
            tools + "includes/Planner/",
            tools + "includes/Cache/",
            tools + "tests/php/bootstrap.php",
            tools + "tests/php/Doubles/",
            tools + "tests/php/Unit/PlannerApplicationTest.php",
            tools + "phpunit.xml.dist",
            tools + "composer.json",
            tools + "composer.lock",
            php_shared,
        )
    if lane == "engine":
        return (
            *shared,
            "services/engine/",
            *ENGINE_PLANNER_INPUTS,
            "fixtures/planning/",
            COMMERCE_COMPATIBILITY,
            *ENGINE_PUBLICATION_INPUTS,
            *ENGINE_DOC_INPUTS,
        )
    if lane == "genie":
        return (
            *shared,
            "services/genie/",
            "services/engine/tests/fixtures/",
            *GENIE_COMMERCE_INPUTS,
            "services/engine/src/linker_engine/planning/assistant_context.py",
            tools + "includes/Genie/",
            tools + "includes/Protection/",
            tools + "src/genie/",
            tools + "tests/php/Integration/PageCacheChainTest.php",
            *GENIE_DOC_INPUTS,
            *GENIE_MIGRATION_INPUTS,
        )
    name = module.split(":", 1)[1]
    if name == "harnesses":
        return (
            *shared,
            "tools/faq/",
            *HARNESS_EXTERNAL_INPUTS,
            *(
                f"docs/research/2026-10-20-campaign-{number}/harness/"
                for number in (330, 332, 333, 334, 335)
            ),
        )
    if name == "migrate":
        return (
            *shared,
            "tools/migrate/",
            "tools/checks/",
            commerce,
            tools + "includes/",
            i18n,
            *MIGRATE_DOC_INPUTS,
        )
    # Pull/cutover depend on linker-local and test installing a checkout's real
    # plugins. Keep that explicit companion scope, not unrelated migration/docs.
    return (
        *shared,
        PYTHON_PROJECTS[name],
        "tools/local/",
        "tools/checks/",
        commerce,
        tools,
        i18n,
        "mu-plugins/",
        *LOCAL_ENGINE_INPUTS,
        *(("services/genie/ops/",) if name == "cutover" else ()),
    )


def module_input_path(module, path, paths):
    test_owner = plugin_js_test_owner(path)
    if test_owner is not None and module != "js:" + test_owner:
        return False
    if module == "engine" and path.startswith("apps/planner/"):
        if not engine_planner_input(path):
            return False
    # These Python test entrypoints are run only by linker-local's own pytest;
    # companion consumers use its runtime, PHP, config, and test fixtures.
    if local_test_module(path) and (
        module
        in {"php:local", "presentation", "content", "python:pull", "python:cutover"}
        or module.startswith("native:")
    ):
        return False
    # Commerce PHPCS/PHPStan analyze migration PHP; its product fixture reads
    # 7-facts.json. The migration Python CLI and pytest are separate consumers.
    if (
        module == "php:commerce"
        and path.startswith("tools/migrate/")
        and not commerce_migration_input(path)
    ):
        return False
    return under(path, paths) and not non_runtime_path(path)


def document(path):
    return path in {"AGENTS.md", "CLAUDE.md", "CONTEXT.md", "README.md"} or (
        path.startswith("docs/") and path.endswith((".md", ".rst", ".txt"))
    )


def acceptance_record(path):
    return path.startswith("docs/acceptance/") and path.endswith(
        (".json", ".png", ".pdf", ".jpg", ".jpeg")
    )
