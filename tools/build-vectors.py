# /// script
# requires-python = ">=3.11"
# dependencies = ["duckdb>=1.4,<2"]
# ///
"""Build a portable DuckDB of Bardado plays and cast with real local Nomic embeddings."""
import argparse
from collections import Counter
import csv
import gzip
import hashlib
import io
import json
import math
import os
import textwrap
import xml.etree.ElementTree as ET
from pathlib import Path
import tempfile
from urllib.parse import urlencode
from urllib.request import Request, urlopen
from zipfile import ZipFile

import duckdb

ROOT = Path(__file__).resolve().parents[1]
MODEL = 'nomic-embed-text:v1.5'
OSS = 'https://www.opensourceshakespeare.org/views/plays/'


def documents(archive, wiki):
    def read(table):
        with archive.open(table + '.txt') as file:
            yield from csv.DictReader(io.TextIOWrapper(file, encoding='utf-8', newline=''), quotechar='~')

    plays = {r['WorkID']: r for r in read('Works') if r['GenreType'] in ('c', 'h', 't')}
    if plays.keys() != wiki.keys():
        raise ValueError('Refresh the Wikipedia summaries for this corpus before embedding.')
    for work, row in plays.items():
        page = wiki[work]
        yield (f'play:{work}', 'play', work, None, row['Title'], row['Title'] + '\n' + page['summary'],
               OSS + 'playmenu.php?' + urlencode({'WorkID': work}), page['url'], page['revision'])

    # Character IDs can recur across plays. Keep an example and count from this play only.
    counts = Counter()
    examples = {}
    for r in read('Paragraphs'):
        key = (r['WorkID'], r['CharID'])
        if key[0] in plays and r['CharID'] and r['CharID'].lower() != 'xxx':
            counts[key] += 1
            if key not in examples:
                examples[key] = ' '.join(r['PlainText'].replace('[p]', ' ').split())[:600]
    for r in read('Characters'):
        cid = r['CharID']
        if cid.lower() == 'xxx':
            continue
        for work in sorted(set(r['Works'].split(',')) & plays.keys()):
            key = (work, cid)
            title = r['CharName'] + ' in ' + plays[work]['Title']
            parts = [title, r['Description'], f'{counts[key]} speeches in this play.', examples.get(key, '')]
            yield (f'character:{work}:{cid}', 'character', work, cid, title, '\n'.join(filter(None, parts)),
                   OSS + 'characters/charlines.php?' + urlencode({'CharID': cid, 'WorkID': work}), None, None)


def folger_rows():
    directory = ROOT / 'resources/dracor'
    corpus = json.loads((directory / 'index.json').read_text())
    tei = '{http://www.tei-c.org/ns/1.0}'
    xml_id = '{http://www.w3.org/XML/1998/namespace}id'
    dialogue, chunks = [], []
    for work, play in corpus['plays'].items():
        root = ET.fromstring(gzip.decompress((directory / f'{work}.xml.gz').read_bytes()))
        title = root.findtext(f'.//{tei}titleStmt/{tei}title')
        url = f"https://raw.githubusercontent.com/dracor-org/shakedracor/{corpus['commit']}/tei/{play['slug']}.xml"
        for div in root.findall(f'.//{tei}body//{tei}div'):
            # Only use the speeches belonging directly to this division (scene, chorus, etc.).
            speeches = div.findall(f'{tei}sp')
            location = ' '.join((div.findtext(f'{tei}head') or '').split())
            chunk = []
            first_id = ''
            for sp in speeches:
                speaker = (sp.findtext(f'{tei}speaker') or '').strip()
                text = '\n'.join(' '.join(''.join(c.itertext()).split()) for c in sp if c.tag != f'{tei}speaker').strip()
                sid = next(node.get(xml_id) for node in sp.iter() if node.get(xml_id))
                who = sp.get('who', '').split()
                dialogue.append((work, sid, who, speaker or None, text, url + '#' + sid))
                for part in textwrap.wrap(text, width=1400):
                    line = f'{speaker}: {part}' if speaker else part
                    if chunk and sum(map(len, chunk)) + len(line) > 1500:
                        chunks.append((work, title, location, first_id, '\n'.join(chunk), url))
                        chunk = []
                    if not chunk:
                        first_id = sid
                    chunk.append(line)
            if chunk:
                chunks.append((work, title, location, first_id, '\n'.join(chunk), url))
    docs = [(f'passage:{work}:{n}', 'passage', work, None, title,
             f'{title} · {location}\n{text}', url + '#' + sid, None, None)
            for n, (work, title, location, sid, text, url) in enumerate(chunks)]
    return dialogue, docs


def ollama(base, path, payload=None):
    req = Request(base.rstrip('/') + '/api/' + path,
                  data=json.dumps(payload).encode() if payload is not None else None,
                  headers={'Content-Type': 'application/json'})
    with urlopen(req, timeout=120) as response:
        return json.load(response)


def build(output, base):
    source = ROOT / 'data/oss-textdb.zip'
    wiki = ROOT / 'resources/wikipedia/plays.json'
    with ZipFile(source) as archive:
        rows = list(documents(archive, json.loads(wiki.read_text())))
    dialogue, passages = folger_rows()
    rows.extend(passages)
    model = next(m for m in ollama(base, 'tags')['models'] if m['name'] == MODEL)
    output.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=output.parent) as tmp:
        path = Path(tmp) / 'bard.duckdb'
        with duckdb.connect(str(path)) as db:
            db.execute("""CREATE TABLE documents(id VARCHAR PRIMARY KEY, kind VARCHAR, work_id VARCHAR,
                character_id VARCHAR, title VARCHAR, text VARCHAR, source_url VARCHAR,
                wikipedia_url VARCHAR, wikipedia_revision BIGINT, embedding FLOAT[768] NOT NULL)""")
            db.begin()
            db.execute('''CREATE TABLE dialogue(work_id VARCHAR, speech_id VARCHAR, who VARCHAR[], speaker VARCHAR,
                text VARCHAR, source_url VARCHAR, "startMs" INTEGER DEFAULT NULL, "endMs" INTEGER DEFAULT NULL,
                PRIMARY KEY(work_id, speech_id))''')
            db.executemany('INSERT INTO dialogue(work_id,speech_id,who,speaker,text,source_url) VALUES (?,?,?,?,?,?)', dialogue)
            for i in range(0, len(rows), 24):
                batch = rows[i:i + 24]
                vectors = ollama(base, 'embed', {'model': MODEL, 'input': ['search_document: ' + r[5] for r in batch],
                                                 'truncate': False})['embeddings']
                for r, vector in zip(batch, vectors, strict=True):
                    if len(vector) != 768 or not all(map(math.isfinite, vector)) or not any(vector):
                        raise ValueError(f'Invalid embedding for {r[0]}')
                    db.execute('INSERT INTO documents VALUES (?,?,?,?,?,?,?,?,?,?)', [*r, vector])
            metadata = dict(title='Bardado plays and characters', rows=len(rows), source='Open Source Shakespeare',
                            archive_sha256=hashlib.sha256(source.read_bytes()).hexdigest(),
                            summaries_sha256=hashlib.sha256(wiki.read_bytes()).hexdigest(),
                            dracor_commit=json.loads((ROOT / 'resources/dracor/index.json').read_text())['commit'],
                            attribution='Folger/DraCor passages and dialogue (CC BY-NC 3.0). OSS database by Eric M. Johnson (CC BY-NC 4.0). Wikipedia introductions by the contributors of each article (CC BY-SA 4.0).')
            db.execute("""CREATE TABLE _dataset AS SELECT 'bard' AS code, ?::JSON AS metadata,
                version() AS engine_version, now() AS built_at""", [json.dumps(metadata)])
            db.execute("""CREATE TABLE _embeddings AS SELECT 'nomic-v1.5' AS name, 'documents' AS table_name,
                'id' AS key_column, 'embedding' AS vector_column, 768 AS dimensions, ? AS model,
                ? AS model_digest, ? AS quantization, 'search_document: {text}' AS document_format,
                'search_query: {q}' AS query_format, 'tools/build-vectors.py' AS recipe, ? AS row_count,
                now() AS built_at""", [MODEL, model['digest'], model['details']['quantization_level'], len(rows)])
            db.commit()
            print(db.execute('SELECT kind, count(*) FROM documents GROUP BY kind').fetchall(), flush=True)
        os.replace(path, output)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('output', type=Path)
    parser.add_argument('--ollama', default='http://127.0.0.1:11434')
    args = parser.parse_args()
    build(args.output, args.ollama)
