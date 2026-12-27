"""Run the standalone addon's tests against its frozen installation archive."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import zipfile

repo = Path(__file__).resolve().parents[1]
archive = Path(sys.argv[1])
spec = json.loads((repo / 'release-manifest.json').read_text())
files = spec['variants']['upgrade']['entries']

def sha(data):
    return hashlib.sha256(data).hexdigest()

def run(command, env):
    subprocess.run(command, check=True, env=env, cwd=repo)

with tempfile.TemporaryDirectory() as tmp:
    with zipfile.ZipFile(archive) as z:
        if sorted(z.namelist()) != sorted(files):
            raise ValueError('unexpected archive members')
        for path, entry in files.items():
            if not path.startswith('addon/six_profit/') or '..' in path.split('/'):
                raise ValueError(path)
            data = z.read(path)
            if sha(data) != entry['sha256'] or data != (repo / entry['source_path']).read_bytes():
                raise ValueError('source mismatch: ' + path)
            z.extract(path, tmp)
    root = Path(tmp) / 'addon/six_profit'
    env = dict(os.environ, SIX_PACKAGE_ROOT=str(root))
    for php in sorted(root.rglob('*.php')):
        run(['php', '-l', str(php)], env)
    for js in sorted(root.rglob('*.js')):
        run(['node', '--check', str(js)], env)
    for case in sorted((repo / 'tests').glob('*_test.php')):
        run(['php','-d','disable_functions=curl_exec,exec,shell_exec,proc_open,popen',str(case)], env)
    run(["node","--test","tests/selection.test.cjs"],env)
    print(json.dumps({'component':spec['component'], 'version':spec['version'],
        'sha256':sha(archive.read_bytes()), 'members':len(files), 'result':'PASS'}))
