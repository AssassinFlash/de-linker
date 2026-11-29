import importlib.util
import subprocess
import tempfile
import unittest
from pathlib import Path

SPEC = importlib.util.spec_from_file_location("legacy_surfaces", Path(__file__).with_name("legacy-surfaces.py"))
legacy_surfaces = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(legacy_surfaces)


class RetiredToolNameTest(unittest.TestCase):
    def test_catalog_and_active_markup_are_checked_without_removing_routes_or_native_canvas(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            subprocess.run(["git", "init", "-q", root], check=True)
            files = {
                "plugins/linker-tools/data/legacy-redirects.json": '{"/design-canvas/": "/solution-configurator/"}',
                "plugins/linker-commerce/templates/roof.html": "<canvas></canvas>Open Design Canvas",
                "plugins/linker-i18n/languages/de_DE.po": '#~ msgid "Design Canvas"\nmsgstr "Zeichenfläche"',
                "plugins/linker-tools/tests/old.php": "Entwurfsfläche",
            }
            for path, content in files.items():
                file = root / path
                file.parent.mkdir(parents=True, exist_ok=True)
                file.write_text(content)
            found = legacy_surfaces.retired_tool_names(root)
            self.assertEqual(2, len(found))
            self.assertTrue(any("templates/roof.html" in issue for issue in found))
            self.assertTrue(any("de_DE.po" in issue for issue in found))
