# Bardado

[Production release checklist](docs/deploy.md) · Public domain `bardado.org` · Repository `survos-sites/bard`

A Symfony 8.2 reader for 37 Folger Shakespeare plays from the pinned ShakeDraCor XML corpus. [Import notes](docs/import.md) cover identity, metadata, staging and limitations.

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

A fresh load reads bundled XML and character metadata. The tokenizer may download its encoding on first use. Refresh character profiles with `php bin/console bard:characters` when the TEI or Wikidata changes. For an existing OSS database, follow the [migration notes](docs/import.md) before rebuilding search.

The local read-only MCP endpoint at /mcp exposes list_plays, get_play, rank_cast, search_characters and get_staging. Use rank_cast with workId=hamlet and sort=lines, words or speeches. A work's character count includes listed roles with no speeches.

GET /works/hamlet.lantern.xml and /works/hamlet.cast.lantern.xml return a validated script and catalog. In Scriptado, run php bin/console bard:import hamlet to create a new production without replacing an existing draft. The studio link previews live Bardado data. The production owns further character and action edits.

For Jardinado, php bin/console bard:build --wikidata --embed exports the current database to data/reader.duckdb. Both flags are optional. The first verifies English sitelinks against the play IDs. The second embeds only play introductions with Ollama nomic-embed-text:v1.5. Link the file into Jardinado's var/duckdb directory as bard.duckdb. The older passage experiment below uses a separate file.

## Bardado Chat and source citations

Open a play, then **Ask Bardado Chat**. For example, ask Hamlet who speaks “To be or not to be.”
Bardado Chat uses the shared Deep Chat Twig component and Symfony AI with a server-side Ollama
model. Install the model with `ollama pull qwen3:1.7b` and start Ollama on the web server
or set `BARD_OLLAMA_URL` to a reachable instance. `BARD_CHAT_MODEL` selects the chat model,
and `BARD_CHAT_ENABLED=0` hides chat and disables its endpoint. The reader works independently.
The last ten exchanges per play are kept in the reader’s server-side session.

The reader and Lantern export use the same Folger source. The citation view retains original TEI speech anchors. Bardado Chat looks up passages within the selected play and uses its revision-linked Wikipedia introduction for background.

To refresh the sources, run `python3 tools/fetch-play-summaries.py`
and `python3 tools/fetch-dracor.py`. The former uses four batched MediaWiki requests for the
37 introductions. The latter fetches original XML from a pinned ShakeDraCor revision.
Reads and chat requests use the bundled files. [Folger downloads](https://www.folgerdigitaltexts.org/download/) ·
[ShakeDraCor](https://dracor.org/shake) · [Data credits and licenses](DATA_LICENSE.md)

## Shakespeare animation and reader projects

These are design references for Bardado and Scriptado. The [Shakespeare in Bits teardown](docs/shakespeareinbits.md) explores the student experience in more detail. Lantern remains the editable production source. Use independently authored or appropriately licensed text, notes, art and audio.

| Milestone | Project | Question worth exploring |
| --- | --- | --- |
| 1992 BBC premiere | [Shakespeare: The Animated Tales](https://calmview.bham.ac.uk/Record.aspx?id=XDSH19&src=CalmView.Catalog) | How do [puppet stop-motion, cel animation and paint on glass](https://www.tvguide.com/tvshows/shakespeare-the-animated-tales/1000225595) change the mood of different plays? |
| 2009 CD release | [Shakespeare in Bits](https://shakespeareinbits.com/about/) | Can a student replay a speech, follow the highlighted text and look up a character without losing their place? |
| 2014 app demo | [Shakespeare at Play](https://www.youtube.com/watch?v=BIZi5Cslbcc) | How does a [filmed scene](https://www.youtube.com/watch?v=icQ8L8Oq0Es) read beside the script? |
| 2015 public demonstration | [Play the Knave](https://www.playtheknave.org/) · [UC Davis project history](https://modlab.ucdavis.edu/blog/2015/04/20/play-the-knave-featured-at-shakespeare-association-of-america-conference/) | What can students learn by acting through motion-captured avatars? |
| 2016 video demo | [Classical Comics · Macbeth Interactive Motion Comic](https://www.youtube.com/watch?v=sy4SK9hDmrA) | Can the same artwork support both self-paced panels and continuous playback? |
| 2016 video | [BBC Teach · Shakespeare in Shorts — Macbeth](https://www.youtube.com/watch?v=RCsQ21ySfvA) | What does a short musical retelling preserve or omit? |
| 2017 repository created | [FolgerHS](https://github.com/SU-LOSP/folgerhs) | Can explicit TEI entrances and exits show who is present, including silent roles? See our [import notes](docs/import.md). |
| 2021 coverage | [Shakespeare Center of Los Angeles · Macbeth](https://www.shakespearecenter.org/market/p/macbeth-a-virtual-live-action-graphic-novel) · [KCRW interview](https://www.kcrw.com/shows/kcrw-reports/stories/shakespeare-macbeth-virtual-graphic-novel) | How can live performances share a frame with illustrated settings? |
| 2024 video | [Sendar Studios · LEGO Hamlet in 2½ minutes](https://www.youtube.com/watch?v=ShIs9vYHBcY) | How much of a story can be conveyed through poses, framing and cuts? |

The 2015–17 cluster overlaps the [400th anniversary of Shakespeare’s death in 2016](https://folgerpedia.folger.edu/Web_archiving). That is useful context, though demonstration dates alone cannot tell us when or why a project began.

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

`castor wasm:publish-corpus` loads the bundled plays into SQLite with `app:load`
and publishes it on Hugging Face, as [museado/bard-sqlite](https://huggingface.co/datasets/museado/bard-sqlite),
with `hf/README.md` as its card. The page downloads it on the first visit, with a progress bar, and
keeps it in IndexedDB until `site/build/data.json` names another version. The **Pages** workflow runs only when started manually. It builds and smoke-tests by default. Select **Deploy the tested build** on main to publish it.

## Data

See [DATA_LICENSE.md](DATA_LICENSE.md) for attribution and data licenses. The older passage experiment is separate from the current importer.
