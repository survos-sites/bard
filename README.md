# Bardado

[Production release checklist](docs/deploy.md) · Public domain `bardado.org` · Repository `survos-sites/bard`

A Symfony 8.2 application for browsing and experimenting with the structured Shakespeare corpus from [Open Source Shakespeare](https://www.opensourceshakespeare.org/).

## Local setup

The app follows the Survos shared-development conventions and defaults to the shared PostgreSQL server on port 5432, database `bard`.

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console app:load
php bin/console elastic:index:rebuild bard_characters --keep-old
php bin/console elastic:index:rebuild bard_works --keep-old
symfony server:start -d
```

Open the local URL printed by the Symfony CLI. SearchBundle uses Elasticsearch 9 at ELASTICSEARCH_DSN. The standard search layouts at / and /characters use the two indexes above. PostgreSQL holds the corpus and per-character, per-work counts. The optional SQLite browser build keeps the plain work list.

## Sources and Scriptado

See /about for edition and counting conventions. The PHP importer runs bard:counts automatically. For an existing database, migrate, run php bin/console bard:counts once and rebuild both indexes. The committed resources/characters.json carries OSS membership, matched TEI identifiers and public-domain Commons thumbnail references. Refresh with php bin/console bard:characters, then rerun the counts and rebuild both indexes. The command uses batched Wikidata and Commons requests. It requires no external services when reading the source file.

The local read-only MCP endpoint at /mcp exposes list_plays, get_play, rank_cast and search_characters. Use rank_cast with workId=hamlet and sort=lines, words or speeches. A work's character count includes listed roles with no speeches.

GET /works/hamlet.lantern.xml and /works/hamlet.cast.lantern.xml return a validated script and catalog. In Scriptado, run php bin/console bard:import hamlet to create a new production without replacing an existing draft. The studio link previews live Bardado data. The production owns further character and action edits.

For Jardinado, php bin/console bard:build --wikidata --embed exports the current database to data/reader.duckdb. Both flags are optional. The first verifies English sitelinks against the play IDs. The second embeds only play introductions with Ollama nomic-embed-text:v1.5. Link the file into Jardinado's var/duckdb directory as bard.duckdb. The older passage experiment below uses a separate file.

## Bardado Chat and the two editions

Open a play, then **Ask Bardado Chat**. For example, ask Hamlet who speaks “To be or not to be.”
Bardado Chat uses the shared Deep Chat Twig component and Symfony AI with a server-side Ollama
model. Install the model with `ollama pull qwen3:1.7b` and start Ollama on the web server
or set `BARD_OLLAMA_URL` to a reachable instance. `BARD_CHAT_MODEL` selects the chat model,
and `BARD_CHAT_ENABLED=0` hides chat and disables its endpoint. The reader works independently.
The last ten exchanges per play are kept in the reader’s server-side session.

The main reader and Lantern export use **Open Source Shakespeare**. Play, scene and
speaker links take readers directly to the corresponding OSS page. **Folger edition** opens
the second text, directly from the original TEI. Its speech anchors link Bardado Chat answers
back to the passage. The 37 plays are matched by Wikidata ID, so spelling differences and
ambiguous titles such as *Henry V* do not mix editions. Bardado Chat looks up passages within the
selected play and uses its revision-linked Wikipedia introduction for background.

To refresh the sources, run `php bin/console app:download`, then `python3 tools/fetch-play-summaries.py`
and `python3 tools/fetch-dracor.py`. The former uses four batched MediaWiki requests for the
37 introductions. The latter fetches original XML from a pinned ShakeDraCor revision.
Reads and chat requests use the bundled files. [Folger downloads](https://www.folgerdigitaltexts.org/download/) ·
[ShakeDraCor](https://dracor.org/shake) · [Data credits and licenses](DATA_LICENSE.md)

## Earlier portable passage experiment

Build a DuckDB snapshot with the same Nomic model and query prefix as the TMDB project:

```sh
ollama pull nomic-embed-text:v1.5
uv run tools/build-vectors.py data/bard.duckdb
duckdb -readonly data/bard.duckdb -c 'SELECT kind, count(*) FROM documents GROUP BY kind'
```

`documents` has one 768-dimensional vector per play introduction, OSS character/play record,
or Folger passage. `dialogue` keeps the TEI speeches and source anchors. Its speaker, text and
nullable startMs/endMs follow the oral-history Folio dialogue convention. Untimed plays have
null timestamps. `_dataset` and `_embeddings` describe the sources, model digest, dimensions
and query format. For an external search, embed `search_query: YOUR QUESTION` and order by
`array_cosine_distance(embedding, CAST(? AS FLOAT[768]))`.

When the snapshot is present at `data/bard.duckdb` and PHP has `pdo_duckdb`, Bardado Chat adds
the two nearest passages from the selected play to its text matches. It checks the Ollama
model digest before searching. For the original normalized OSS tables the existing
[SQLite dataset](https://huggingface.co/datasets/museado/bard-sqlite) is also available.

## Optional proof of concept — PHP in the browser

The ordinary Symfony app runs on the server. The optional WebAssembly proof of concept runs the same reader and SQLite in the browser, using PHP compiled by
[lyrixx/php-wasm-builder](https://github.com/lyrixx/php-wasm-builder): https://survos-sites.github.io/bard/.
It needs Docker, [castor](https://castor.jolicode.com) and node:

```bash
castor wasm:build    # a copy of bard in prod, on SQLite, and PHP 8.6 with it in it, in site/
castor wasm:smoke    # boots the build in node, and asks it for pages
castor wasm:serve    # http://127.0.0.1:8000/bard/
```

The OSS SQLite database is downloaded separately. `castor wasm:publish-corpus` loads it into SQLite with `app:load`
and publishes it on Hugging Face, as [museado/bard-sqlite](https://huggingface.co/datasets/museado/bard-sqlite),
with `hf/README.md` as its card. The page downloads it on the first visit, with a progress bar, and
keeps it in IndexedDB until `site/build/data.json` names another version. The **Pages** workflow runs only when started manually. It builds and smoke-tests by default. Select **Deploy the tested build** on main to publish it.

## Data

The OSS source archive is downloaded separately. `app:load` downloads `oss-textdb.zip` from the [Open Source Shakespeare downloads page](https://www.opensourceshakespeare.org/downloads/) to `data/oss-textdb.zip` on first run (resumable, via `survos/fetch-bundle`) and reads the tables straight out of the archive through PHP's `zip://` stream wrapper — nothing is ever unpacked to disk.

Run `app:download` on its own to fetch the archive without loading, and add `--force` (or `app:load --refresh`) to pull a fresh copy.

See [DATA_LICENSE.md](DATA_LICENSE.md). The OSS structure and metadata are CC BY-NC 4.0; do not assume that the application's source-code license applies to the data. The legacy OSS PHP site is reference material only and is not incorporated into this application.

Further design notes and the earlier vector-search experiments are in [PLAN.md](PLAN.md).
