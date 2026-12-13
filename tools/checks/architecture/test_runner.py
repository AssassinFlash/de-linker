"""Exercise the actual recipes in a disposable checkout with a slow parser user."""

import os
import shutil
import subprocess
import tempfile
import time
import unittest
from pathlib import Path


class RunnerTest(unittest.TestCase):
    def test_concurrent_recipe_cannot_replace_a_parser_while_it_is_in_use(self):
        with tempfile.TemporaryDirectory() as name:
            root = Path(name)
            tools = root / "tools/checks/architecture"
            tools.mkdir(parents=True)
            source = Path(__file__).resolve().parent
            for path in (source / "package-lock.json", source / "run.py"):
                shutil.copy(path, tools)
            shutil.copy(source.parents[2] / "justfile", root)
            for module in ("tools/build.just", "tools/pull/pull.just", "tools/cutover/cutover.just"):
                (root / module).parent.mkdir(parents=True, exist_ok=True)
                shutil.copy(source.parents[2] / module, root / module)
            npm = root / "npm"
            npm.write_text(
                "#!/bin/sh\nset -eu\n"
                'if [ -e in-use ]; then echo "parser replaced while busy" >&2; exit 17; fi\n'
                'echo installed >> calls\n'
            )
            npm.chmod(0o700)
            (tools / "check.py").write_text(
                "import sys, time\nfrom pathlib import Path\n"
                "if sys.argv[1] == 'first':\n"
                "    Path('in-use').touch()\n"
                "    time.sleep(1)\n"
                "    Path('in-use').unlink()\n"
                "print(sys.argv[1])\n"
            )
            env = {**os.environ, "PATH": name + os.pathsep + os.environ["PATH"]}
            with subprocess.Popen(
                ["just", "architecture", "first"], cwd=root, env=env,
                stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
            ) as first:
                deadline = time.monotonic() + 5
                while not (root / "in-use").exists() and first.poll() is None:
                    self.assertLess(time.monotonic(), deadline)
                    time.sleep(0.01)
                second = subprocess.run(
                    ["just", "architecture", "second"], cwd=root, env=env,
                    capture_output=True, text=True, timeout=10,
                )
                out, err = first.communicate(timeout=10)
                self.assertEqual(first.returncode, 0, err)
                self.assertEqual(second.returncode, 0, second.stderr)
                self.assertEqual([out.strip(), second.stdout.strip()], ["first", "second"])
                self.assertEqual((root / "calls").read_text().splitlines(), ["installed"] * 2)
