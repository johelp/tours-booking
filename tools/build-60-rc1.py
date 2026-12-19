"""Reproduce the isolated 5.13.60 candidates. Requires Git, Python 3 and Composer 2."""
import hashlib
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SOURCE = 'ddb4f7699ed1fec286ad4d2a1a5f5cccf979afcf29b8ef60308da97263d62ad9'
VERSION = '5.13.60.1-rc1'
SATELLITES = {
    'e8148e2': ('mercadopago-split-tourflow', 'redsys-for-tourflow', 'tourflow-automations',
                 'tourflow-bot-connector', 'tourflow-cleaner', 'tourflow-custom-emails',
                 'tourflow-push-notifications'),
    '4d6e333': ('redsys-for-tourflow', 'tourflow-bot-connector', 'tourflow-connect'),
}


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def export(folder, target, exclude=()):
    with zipfile.ZipFile(target, 'x') as out:
        for path in sorted(folder.rglob('*')):
            rel = path.relative_to(folder)
            if path.is_symlink():
                raise ValueError(path)
            if not path.is_file() or any(p == rel or p in rel.parents for p in exclude):
                continue
            if set(rel.parts).intersection({'.git', '.env', 'node_modules', '.DS_Store', '__MACOSX'}):
                continue
            entry = zipfile.ZipInfo(folder.name + '/' + rel.as_posix())
            entry.external_attr = 0o100644 << 16
            out.writestr(entry, path.read_bytes(), compress_type=zipfile.ZIP_DEFLATED)
    with zipfile.ZipFile(target) as check:
        if check.testzip():
            raise ValueError(target)


def build_core(source, work, dest):
    if digest(source) != SOURCE:
        raise ValueError('Expected the verified 5.13.60 Pro Max asset')
    with zipfile.ZipFile(source) as archive:
        archive.extractall(work)
    folder = work / 'amir-booking'
    installer = folder / 'includes/core/class-installer.php'
    schema, count = re.subn(
        r"(            status +ENUM\()(\s+'wishlist',.*?'payment_expired'\s+)(\) NOT NULL DEFAULT 'pending',)",
        lambda m: m[1] + re.sub(r'\s+', '', m[2]) + m[3],
        installer.read_text(), count=1, flags=re.S)
    if count != 1:
        raise ValueError('Unexpected status definition')
    installer.write_text(schema)
    script = (ROOT / 'build-editions-5.13.21.sh').read_text()

    def excluded(key):
        block = script.split(key + '=(')[1].split('\n)')[0]
        return [Path(p) for p in re.findall('"([^"]+)"', block)]

    header = folder / 'amir-booking.php'
    original = header.read_text().replace('5.13.60', VERSION)
    for edition, title in [('pro_max', 'TourFlow Pro Max'), ('pro', 'TourFlow'), ('lite', 'TourFlow Lite')]:
        skip = [] if edition == 'pro_max' else excluded('PROMAX_ONLY')
        if edition == 'lite':
            skip += excluded('LITE_EXTRA')
        text = original.replace('Plugin Name:  TourFlow Pro Max', 'Plugin Name:  ' + title)
        header.write_text(text.replace("define( 'AMIR_EDITION', 'pro_max' )",
                                      f"define( 'AMIR_EDITION', '{edition}' )"))
        export(folder, dest / f'tourflow-v{VERSION}-{edition}.zip', skip)


def build_satellites(work, dest):
    for revision, names in SATELLITES.items():
        staging = work / revision
        staging.mkdir()
        archive = staging / 'plugins.zip'
        subprocess.run(['git', 'archive', '--format=zip', '-o', str(archive), revision, '--', *names],
                       check=True, cwd=ROOT)
        with zipfile.ZipFile(archive) as plugins:
            plugins.extractall(staging)
        for name in names:
            folder = staging / name
            if name == 'tourflow-push-notifications':
                subprocess.run([os.environ.get('COMPOSER_BIN', 'composer'), 'install', '--no-dev',
                                '--no-interaction', '--no-plugins', '--no-scripts', '--prefer-dist'],
                               cwd=folder, check=True)
            version = re.search(r'Version:\s*([0-9.]+)', (folder / (name + '.php')).read_text())[1]
            export(folder, dest / f'{name}-{version}.zip')


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit('Usage: python3 tools/build-60-rc1.py ORIGINAL.zip NEW_OUTPUT_DIRECTORY')
    dest = Path(sys.argv[2]).resolve()
    dest.mkdir(parents=True, exist_ok=False)
    with tempfile.TemporaryDirectory() as temp:
        build_core(Path(sys.argv[1]), Path(temp), dest)
        build_satellites(Path(temp), dest)
    (dest / 'SHA256SUMS.txt').write_text(''.join(
        f'{digest(p)}  {p.name}\n' for p in sorted(dest.glob('*.zip'))))
