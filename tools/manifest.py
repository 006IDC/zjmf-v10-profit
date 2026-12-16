"""Prepare the inputs for the V10 frozen release builder from the staged tree."""
import hashlib, json, subprocess
from pathlib import Path
def git(*args):
    return subprocess.check_output(['git',*args])
entries={}
for p in git('ls-files','public/plugins/addon/six_profit').decode().splitlines():
    entries[p[len('public/plugins/'):]]={'source':'overlay','source_path':p,'mode':'0644',
        'sha256':hashlib.sha256(git('show',':'+p)).hexdigest()}
assert entries and 'addon/six_profit/SixProfit.php' in entries
spec={'component':'SixProfit','version':'1.1.1','schema_version':1,
    'base_commit':git('rev-list','--max-parents=0','HEAD').decode().strip(),
    'variants':{'upgrade':{'root':'public/plugins','entries':entries,'zip':{
        'timestamp':[2026,12,16,2,40,0],'compression':'store','level':0}}}}
Path('release-manifest.json').write_text(json.dumps(spec,ensure_ascii=False,indent=2)+'\n')
