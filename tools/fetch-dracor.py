"""Vendor the unchanged Folger/DraCor TEI edition at an immutable Git revision."""
import gzip
import json
from pathlib import Path
import tempfile
from urllib.request import Request, urlopen
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
COMMIT = '66efae847ba80c1d66cb346665117b1be3b790e5'
NS = {'t': 'http://www.tei-c.org/ns/1.0'}
XML_ID = '{http://www.w3.org/XML/1998/namespace}id'


def read(url):
    request = Request(url, headers={'User-Agent': 'BardReader/1.0 (https://github.com/survos-sites/bard)'})
    with urlopen(request, timeout=60) as response:
        data = response.read()
        return gzip.decompress(data) if data.startswith(b'\x1f\x8b') else data


def fetch():
    wiki = json.loads((ROOT / 'resources/wikipedia/plays.json').read_text())
    works = {row['wikidata']: work for work, row in wiki.items()}
    directory = ROOT / 'resources/dracor'
    directory.mkdir(exist_ok=True)
    index = {}
    tree = json.loads(read(f'https://api.github.com/repos/dracor-org/shakedracor/git/trees/{COMMIT}?recursive=1'))
    with tempfile.TemporaryDirectory(dir=directory) as tmp:
        stage = Path(tmp)
        for item in tree['tree']:
            path = Path(item['path'])
            if path.parent.as_posix() != 'tei' or path.suffix != '.xml':
                continue
            data = read(f'https://raw.githubusercontent.com/dracor-org/shakedracor/{COMMIT}/{path}')
            root = ET.fromstring(data)
            # DraCor records the play identity as a relation to its Wikidata entity.
            relations = [v.rsplit('/', 1)[-1].split(':')[-1] for rel in root.findall(".//t:relation[@name='wikidata']", NS)
                         for v in (rel.get('passive') or '').split()]
            matched = set(relations) & works.keys()
            if len(matched) != 1:
                raise ValueError(f'{path}: could not match play Wikidata ID: {relations[:5]}')
            work = works[matched.pop()]
            if work in index:
                raise ValueError(f'Duplicate work: {work}')
            (stage / f'{work}.xml.gz').write_bytes(gzip.compress(data, mtime=0))
            index[work] = {'slug': path.stem, 'id': root.attrib[XML_ID]}
        if set(index) != set(wiki):
            raise ValueError('Incomplete play coverage')
        (stage / 'index.json').write_text(json.dumps({'commit': COMMIT, 'plays': dict(sorted(index.items()))}, indent=2) + '\n')
        for file in stage.iterdir():
            file.replace(directory / file.name)
    print(f'Imported {len(index)} original TEI documents from {COMMIT}.')


if __name__ == '__main__':
    fetch()
