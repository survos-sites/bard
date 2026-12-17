# Bardado release on fsn1

The public name is Bardado. Keep the GitHub repository, Dokku app, database and Elasticsearch prefix as `bard`, `bard`, `bard-db` and `bard_`. The PHP buildpack serves `public/` through the existing Procfile and nginx.conf. Dokku runs migrations and compiles assets in predeploy.

## Before the first search release

1. Check the existing app and its effective PostgreSQL connection through Dokku. The current database has 43 works and 35,465 paragraphs. Preserve it. Do not run a forced load.
2. Attach the app's new containers to `survos-es-private` using Dokku's `attach-post-create` network property. Bind-mount `/opt/elasticsearch/certs/ca.crt` read-only at `/etc/ssl/survos-es/ca.crt`. Use the private proxy at `elasticsearch:9200` with TLS.
3. Provision a dedicated API key scoped to Bard's indexes and aliases, including the privileges required for index rebuilds. Set `ELASTICSEARCH_DSN` in Dokku's secret configuration with scheme `elasticsearch+https`, the URL-encoded `api_key` and the mounted path in `ca`. Do not use another app's key. Check that APP_ENV is prod, debug is disabled and the application secret is populated.
4. Check the two search aliases before cutover. For the initial release, plan a maintenance window while the counts and indexes are populated. Later releases can keep serving the prior aliases until the new indexes are built.
5. Verify `git remote get-url dokku` is `dokku@fsn1:bard`. On local PostgreSQL run `php bin/console doctrine:schema:validate` and the test suite. Push the reviewed main commit to origin before deploying that same commit to Dokku.

## First release with role counts

Once predeploy has applied the migration, run these commands against the existing data. Repeat after changes to the source metadata or indexing rules. A fresh database needs `app:load` first, which also calculates counts.

```sh
ssh dokku@fsn1 run bard php bin/console bard:counts
ssh dokku@fsn1 run bard php bin/console elastic:index:rebuild bard_characters --keep-old
ssh dokku@fsn1 run bard php bin/console elastic:index:rebuild bard_works --keep-old
```

Check for 1,345 roles, 1,265 character documents and 43 works. Verify search, a character facet, /works/hamlet, both Lantern XML endpoints, /health, one compiled asset and an MCP initialize request on the existing hostname. Chat defaults to off in production until Ollama is configured.

## Domain cutover

Keep bard.survos.com active. Verify DNS for bardado.org points to fsn1 before adding it to the app and issuing a certificate. Only add www when its DNS is also ready. Verify HTTPS and the same application checks on each enabled hostname. Set Scriptado's BARD_URL to https://bardado.org after validating the public XML responses.
