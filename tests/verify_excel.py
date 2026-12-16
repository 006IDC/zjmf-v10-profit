from decimal import Decimal
from xml.etree import ElementTree as ET
from zipfile import ZipFile
from pathlib import Path
import sys
with ZipFile(sys.argv[1]) as z:
    assert z.testzip() is None
    for name in z.namelist():
        root = ET.fromstring(z.read(name))
        assert not root.findall('.//{*}f')
    sheet = ET.fromstring(z.read('xl/worksheets/sheet1.xml'))
rows = [{c.get('r')[0]:''.join(c.itertext()) for c in r} for r in sheet.findall('.//{*}row')]
assert len(rows)==6 and rows[0]['N']=='毛利' and rows[0]['O']=='毛利率'
by_order = {r['A']:r for r in rows[1:]}
assert by_order['9301']['I']=='20.00' and by_order['9301']['N']=='30.00'
assert 'N' not in by_order['9303'] and 'L' not in by_order['9303']
assert by_order['9307']['J']=='80.00' and by_order['9307']['H']=='0.00'
totals = {key:sum(Decimal(r.get(key,0)) for r in rows[1:]) for key in 'HJKLMN'}
assert list(totals.values())==[328,90,238,188,5,-33]
print('Excel PASS', len(by_order), totals)
