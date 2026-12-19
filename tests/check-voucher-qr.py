"""Read the rendered voucher locally, without printing its private URL."""
import subprocess
import sys
import tempfile
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from PIL import Image
import zxingcpp

pdf, png = sys.argv[1:]
expected = sys.stdin.read()
with tempfile.TemporaryDirectory() as tmp:
    page = Path(tmp) / 'page'
    subprocess.run(['pdftoppm', '-singlefile', '-scale-to', '2200', '-png', pdf, str(page)], check=True)
    for file in [png, page.with_suffix('.png')]:
        with Image.open(file) as image:
            code = zxingcpp.read_barcode(image)
        if not code or parse_qs(urlsplit(code.text).query).get('token') != [expected]:
            raise SystemExit('QR ilegible o token incorrecto')
