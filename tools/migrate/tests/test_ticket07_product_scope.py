"""Check the actual migration's catalog scope and legacy rollback contract."""

import json
import os
import shutil
import subprocess
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parents[1]


def test_product_copy_never_retargets_editorial_links(tmp_path: Path) -> None:
    php = os.getenv("PHP") or shutil.which("php")
    if not php:
        pytest.skip("PHP is required")
    probe = tmp_path / "scope.php"
    probe.write_text(
        r"""<?php
namespace Linker\Commerce\Products { class Faqs {const META_KEY='faq';} }
namespace Linker\Commerce\Products\Publication { class EvidenceBindings {const FAQ_META_KEY='proof';} }
namespace Linker\I18n\Translation {
    class State {const STATUS='status', NOTE='note', UNITS='units', SOURCE_HASH='hash';}
}
namespace {
    use function Linker\Commerce\Migrate\Ticket07Pdp\{dataset,scoped_content_ids};
    $wpdb = new class {
        public $posts='posts';
        function get_col($query) {return [];}
    };
    function get_option($key) {return 0;}
    function pll_get_post_language($id, $field) {return 'en';}
    require $argv[1];
    $data=dataset();
    $legacy=['content_posts'=>[10324=>['post_content'=>'de'],10323=>['post_content'=>'en']]];
    echo json_encode([
        'products'=>count($data['products']),
        'faq'=>count($data['faq_patches']),
        'fresh'=>scoped_content_ids($data),
        'restore'=>scoped_content_ids($legacy + $data),
        'old_paths'=>isset($data['child_to_lead_paths']),
    ]);
}
"""
    )
    migration = ROOT / "ticket07-pdp-plain-copy-and-canonical-links.php"
    result = subprocess.run(
        [php, str(probe), str(migration)], capture_output=True, text=True, check=False
    )
    assert result.returncode == 0, result.stderr + result.stdout
    values = json.loads(result.stdout)
    assert values["products"] == 91
    assert values["faq"] > 0
    assert values["fresh"] == []
    assert values["restore"] == [10323, 10324]
    assert not values["old_paths"]
