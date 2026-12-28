"""Build a temporary test archive from the tracked manifest, without publishing."""
import json
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

spec = json.loads(Path('release-manifest.json').read_text())
root = Path('public/plugins/addon').resolve()
with tempfile.TemporaryDirectory() as tmp:
    package = Path(tmp) / 'test.zip'
    with zipfile.ZipFile(package, 'w') as archive:
        for name, entry in spec['variants']['upgrade']['entries'].items():
            source = Path(entry['source_path']).resolve()
            if not source.is_relative_to(root) or name != source.relative_to(root.parent).as_posix():
                raise ValueError("Unexpected add-on path")
            archive.write(source, name)
    subprocess.run([sys.executable, '-B', 'tests/package.py', str(package)], check=True)
