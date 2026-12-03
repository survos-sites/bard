# Bard

A Symfony 8.1 application for browsing and experimenting with the structured Shakespeare corpus from [Open Source Shakespeare](https://www.opensourceshakespeare.org/).

## Local setup

The app follows the Survos shared-development conventions and defaults to the shared PostgreSQL server on port 5432, database `bard`.

```bash
composer install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console app:load
symfony server:start -d
```

Open the local URL printed by the Symfony CLI. Each work can be read in the browser or downloaded in Fountain screenplay format.

## Optional proof of concept — PHP in the browser

The ordinary Symfony app runs on the server. The optional WebAssembly proof of concept runs the same reader and SQLite in the browser, using PHP compiled by
[lyrixx/php-wasm-builder](https://github.com/lyrixx/php-wasm-builder): https://survos-sites.github.io/bard/.
It needs Docker, [castor](https://castor.jolicode.com) and node:

```bash
castor wasm:build    # a copy of bard in prod, on SQLite, and PHP 8.6 with it in it, in site/
castor wasm:smoke    # boots the build in node, and asks it for pages
castor wasm:serve    # http://127.0.0.1:8000/bard/
```

The corpus is not in the build. `castor wasm:publish-corpus` loads it into SQLite with `app:load`
and publishes it on Hugging Face, as [museado/bard-sqlite](https://huggingface.co/datasets/museado/bard-sqlite),
with `hf/README.md` as its card. The page downloads it on the first visit, with a progress bar, and
keeps it in IndexedDB until `site/build/data.json` names another version. The **Pages** workflow runs only when started manually. It builds and smoke-tests by default. Select **Deploy the tested build** on main to publish it.

## Data

The corpus is not committed to this repository. `app:load` downloads `oss-textdb.zip` from the [Open Source Shakespeare downloads page](https://www.opensourceshakespeare.org/downloads/) to `data/oss-textdb.zip` on first run (resumable, via `survos/fetch-bundle`) and reads the tables straight out of the archive through PHP's `zip://` stream wrapper — nothing is ever unpacked to disk.

Run `app:download` on its own to fetch the archive without loading, and add `--force` (or `app:load --refresh`) to pull a fresh copy.

See [DATA_LICENSE.md](DATA_LICENSE.md). The OSS structure and metadata are CC BY-NC 4.0; do not assume that the application's source-code license applies to the data. The legacy OSS PHP site is reference material only and is not incorporated into this application.

## Next candidates

See [PLAN.md](PLAN.md). Ask the Scholar is designed but parked — the corpus is a good showcase
for semantic search and a poor test of it, since the model already knows Shakespeare. Also queued: lexical and faceted search through `survos/search-bundle`
and `survos/eliastica-bundle`, and publishing the normalized tables as a Hugging Face dataset.
