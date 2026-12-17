# Bardado release on fsn1

The GitHub repository and Dokku app are both `bard`. The public name is Bardado. The Folger release uses the shared PostgreSQL 19 database `bard_folger` and `BARD_INDEX_PREFIX=bard_folger_`. The original `bard_db` and `bard_` aliases belong to the previous corpus. Read the effective connection from the app before planning a migration. The historical Dokku service name alone is insufficient. The PHP buildpack serves `public/` through the existing Procfile and nginx.conf. Dokku runs migrations and compiles assets in predeploy.

## Corpus cutover

The release includes compressed TEI and the character, genre, year and Wikipedia metadata. No S3 download or OSS archive is required. The tokenizer may fetch its encoding on the first run. Use an empty database and a unique Elasticsearch prefix under `bard_` for a new edition. Verify both targets before running `app:load`. The loader skips a populated database. Never use `--force` to switch editions.

Run the [import commands](import.md) once in an isolated release environment on the production network, with the new database and prefix. Confirm both index counts using `elastic:index:status`. Set the database and prefix together for the new deployment, keeping the previous release, database connection and aliases available for rollback. The logical search names stay `bard_works` and `bard_characters`. If rollback is needed, restore both settings and the matching previous image.

## Infrastructure checks

1. Check the existing app and its effective PostgreSQL connection through Dokku. The previous database contains the OSS release. Preserve it and prepare a separate Folger database using [the migration notes](import.md).
2. Attach the app's new containers to `survos-es-private` using Dokku's `attach-post-create` network property. Bind-mount `/opt/elasticsearch/certs/ca.crt` read-only at `/etc/ssl/survos-es/ca.crt`. Use the private proxy at `elasticsearch:9200` with TLS.
3. Provision a dedicated API key scoped to Bard's indexes and aliases, including the privileges required for index rebuilds. Set `ELASTICSEARCH_DSN` in Dokku's secret configuration with scheme `elasticsearch+https`, the URL-encoded `api_key` and the mounted path in `ca`. Do not use another app's key. Check that APP_ENV is prod, debug is disabled and the application secret is populated.
4. Check the two search aliases before cutover. For the initial release, plan a maintenance window while the counts and indexes are populated. Later releases can keep serving the prior aliases until the new indexes are built.
5. Verify `git remote get-url dokku` is `dokku@fsn1:bard`. On local PostgreSQL run `php bin/console doctrine:schema:validate` and the test suite. Push the reviewed main commit to origin before deploying that same commit to Dokku.

## Folger release

Run migrations and `app:load` on the empty target before switching traffic. Rebuild both search indexes against that database, keeping the previous generations for rollback. Expect 37 plays, 1,807 work-role pairs and 1,743 character documents. Verify an MCP `get_staging` request for `comedyerrors` returns 155 cues. Verify search, a character facet, /works/hamlet, both Lantern XML endpoints, /health, one compiled asset and an MCP initialize request on the existing hostname. Chat defaults to off in production until Ollama is configured.

## Domain cutover

Keep bard.survos.com active. Verify DNS for bardado.org points to fsn1 before adding it to the app and issuing a certificate. Only add www when its DNS is also ready. Verify HTTPS and the same application checks on each enabled hostname. Set Scriptado's BARD_URL to https://bardado.org after validating the public XML responses.
