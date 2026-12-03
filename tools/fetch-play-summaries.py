"""Refresh the small, revision-linked play corpus in batches using the MediaWiki API."""
import csv
import io
import json
from pathlib import Path
from urllib.parse import urlencode
from urllib.request import Request, urlopen
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
# OSS titles are often shortened. Historical titles must resolve to the play, not the monarch.
TITLES = {
    'comedyerrors': 'The Comedy of Errors', 'coriolanus': 'Coriolanus (play)',
    'henry4p1': 'Henry IV, Part 1', 'henry4p2': 'Henry IV, Part 2',
    'henry5': 'Henry V (play)', 'henry6p1': 'Henry VI, Part 1',
    'henry6p2': 'Henry VI, Part 2', 'henry6p3': 'Henry VI, Part 3',
    'henry8': 'Henry VIII (play)', 'juliuscaesar': 'Julius Caesar (play)',
    'kingjohn': 'King John (play)', 'merchantvenice': 'The Merchant of Venice',
    'merrywives': 'The Merry Wives of Windsor', 'midsummer': "A Midsummer Night's Dream",
    'pericles': 'Pericles, Prince of Tyre', 'richard2': 'Richard II (play)',
    'richard3': 'Richard III (play)', 'tamingshrew': 'The Taming of the Shrew',
    'tempest': 'The Tempest',
    'twogents': 'The Two Gentlemen of Verona',
}


def fetch():
    with ZipFile(ROOT / 'data/oss-textdb.zip') as archive:
        works = csv.DictReader(io.StringIO(archive.read('Works.txt').decode()), quotechar='~')
        plays = [(w['WorkID'], TITLES.get(w['WorkID'], w['Title'])) for w in works if w['GenreType'] in ('c', 'h', 't')]
    result = {}
    for start in range(0, len(plays), 10):
        batch = plays[start:start + 10]
        params = dict(action='query', prop='extracts|info|pageprops', inprop='url', redirects=1,
                      exintro=1, explaintext=1, exlimit=10, format='json', formatversion=2,
                      titles='|'.join(t for _, t in batch))
        req = Request('https://en.wikipedia.org/w/api.php?' + urlencode(params),
                      headers={'User-Agent': 'BardReader/1.0 (https://github.com/survos-sites/bard)'})
        with urlopen(req, timeout=45) as response:
            query = json.load(response)['query']
        aliases = {r['from']: r['to'] for key in ('normalized', 'redirects') for r in query.get(key, [])}
        pages = {p['title']: p for p in query['pages']}
        for work, title in batch:
            while title in aliases:
                title = aliases[title]
            page = pages[title]
            summary = page.get('extract', '').strip()
            if not summary or 'disambiguation' in page.get('pageprops', {}) or 'shakespeare' not in summary.lower():
                raise ValueError(f'Check article for {work}: {title}')
            result[work] = dict(title=title, summary=summary, url=page['canonicalurl'], revision=page['lastrevid'],
                                wikidata=page.get('pageprops', {}).get('wikibase_item'))
    dest = ROOT / 'resources/wikipedia/plays.json'
    temp = dest.with_suffix('.tmp')
    temp.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
    temp.replace(dest)
    print(f'Fetched {len(result)} play introductions.')


if __name__ == '__main__':
    fetch()
