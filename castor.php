<?php

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Castor\Exception\ProblemException;
use PhpWasm\Opcache;
use PhpWasm\Stack;
use PhpWasm\Target;
use Symfony\Component\Console\Input\InputOption;

use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', false);

// Where GitHub Pages serves the site: the name of the repository
const SITE_PATH = '/bard/';

// What the stack embeds: a copy of the application, in prod, without its dev dependencies
const WASM_APP = __DIR__ . '/build/wasm/app';

// The corpus, loaded at build time. Not embedded: site/build/data.json describes it, and the page
// downloads it to WASM_DATA, that IndexedDB keeps.
const SNAPSHOT = 'data/bard.sqlite';

// Where the page downloads the corpus from: `castor wasm:publish-corpus` puts it there, with
// hf/README.md as its card
const CORPUS_REPO = 'museado/bard-sqlite';
const CORPUS_URL = 'https://huggingface.co/datasets/' . CORPUS_REPO . '/resolve/main/bard.sqlite';

// Where the application writes in the browser: keep in sync with persist in site/index.html
const WASM_DATA = '/bard';

/**
 * Bard runs two ways: as any Symfony application (composer install, symfony serve), and in the
 * browser, on PHP compiled to WebAssembly by lyrixx/php-wasm-builder. These tasks build the
 * second, in site/.
 *
 * @param list<string> $set
 */
#[AsTask(namespace: 'wasm', description: 'Build bard in site/: a copy of the application in prod, and PHP with it in it')]
function build(
    #[AsOption(description: 'Override a value of the bake file, as "docker buildx bake --set" does (the CI gives the cache this way), can be repeated', mode: InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)]
    array $set = [],
): void {
    io()->title('Building bard for the browser');

    prepare();

    PhpWasm\build([stack()], $set);

    // After the build of the stack, that writes site/build/
    describe_corpus();
}

#[AsTask(namespace: 'wasm', description: 'Check that what is built boots, and that bard answers')]
function smoke(): void
{
    build_if_missing();

    io()->title('Checking bard');

    PhpWasm\check_stack(stack());
    PhpWasm\test_page('tests/wasm.test.mjs');
}

#[AsTask(namespace: 'wasm', description: 'Serve site/ on 127.0.0.1, under the path where GitHub Pages serves it')]
function serve(
    #[AsOption(description: 'The port to listen to')]
    int $port = 8000,
): void {
    if (is_listened_to($port)) {
        $free = $port + 1;
        while (is_listened_to($free)) {
            ++$free;
        }

        throw new ProblemException(\sprintf('Something already listens to the port %d: give another one, with --port %d for example.', $port, $free));
    }

    build_if_missing();

    // The relative URLs, and the scope of the service worker, must work there
    $root = __DIR__ . '/build/pages';
    fs()->remove($root);
    fs()->symlink(__DIR__ . '/site', $root . rtrim(SITE_PATH, '/'));

    io()->title(\sprintf('Serving on http://127.0.0.1:%d%s', $port, SITE_PATH));

    run(['php', '-S', "127.0.0.1:{$port}", '-t', $root], context: context()->withAllowFailure());
}

#[AsTask(namespace: 'wasm', name: 'publish-corpus', description: 'Load the corpus into SQLite, and upload it with hf/README.md to Hugging Face: the page downloads it there')]
function publish_corpus(): void
{
    if (!is_dir(WASM_APP . '/vendor')) {
        prepare();
    }
    snapshot();

    $file = WASM_APP . '/' . SNAPSHOT;
    run(['hf', 'upload', CORPUS_REPO, $file, 'bard.sqlite', '--type', 'dataset', '--commit-message', 'bard.sqlite, sha256 ' . hash_file('sha256', $file)]);
    run(['hf', 'upload', CORPUS_REPO, __DIR__ . '/hf/README.md', 'README.md', '--type', 'dataset', '--commit-message', 'The card of the dataset']);

    if (is_dir(__DIR__ . '/site/build')) {
        describe_corpus();
    }

    io()->success(\sprintf('%s: %s', CORPUS_REPO, CORPUS_URL));
}

/**
 * Copies the files of the application that git knows, as they are in the working tree, and makes
 * the copy a production application for the browser: its own .env.local, its dependencies without
 * the dev ones, its assets compiled.
 */
function prepare(): void
{
    io()->section('Preparing the application');

    $data = WASM_DATA;
    fs()->remove(WASM_APP);
    fs()->mkdir(WASM_APP);

    $files = run(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '-z'], context: context()->withQuiet())->getOutput();
    foreach (array_filter(explode("\0", $files)) as $file) {
        if (is_file(__DIR__ . '/' . $file) && !preg_match('#^(site|tests|hf)/#', $file)) {
            fs()->copy(__DIR__ . '/' . $file, WASM_APP . '/' . $file);
        }
    }

    // Nothing here is a secret: it runs in a browser
    fs()->dumpFile(WASM_APP . '/.env.local', <<<ENV
        APP_ENV=prod
        APP_DEBUG=0
        APP_SECRET=it-runs-in-a-browser-it-is-not-a-secret
        DATABASE_URL="sqlite:///{$data}/data.db"
        MESSENGER_TRANSPORT_DSN=sync://
        MAILER_DSN=null://null
        BARD_CHAT_ENABLED=0
        OPENAI_API_KEY=
        SESSIONS_DIR={$data}/sessions
        ENV);
    fs()->dumpFile(WASM_APP . '/config/packages/wasm.yaml', <<<'YAML'
        # Written by castor.php: the sessions of the browser stay with its database
        framework:
            session:
                handler_id: null
                save_path: '%env(SESSIONS_DIR)%'
        YAML);
    fs()->dumpFile(WASM_APP . '/.dockerignore', <<<'IGNORE'
        # What the stack does not embed. Symfony makes its cache in the paths of the WASM
        # filesystem, when the stack is built
        /var/
        # public/assets/ has what the pages load, compiled
        /assets/
        /node_modules/
        # The corpus is a file of its own: the page downloads it
        /data/
        # The application speaks English
        /vendor/symfony/intl/Resources/data/*/*
        !/vendor/symfony/intl/Resources/data/*/en.php
        !/vendor/symfony/intl/Resources/data/*/meta.php
        !/vendor/symfony/intl/Resources/data/*/root.php
        # What the application never runs
        /vendor/**/Tests/
        /vendor/**/tests/
        /vendor/**/doc/
        /vendor/**/docs/
        IGNORE);

    // ext-pdo_pgsql: the browser has SQLite
    run(['composer', 'install', '--no-dev', '--classmap-authoritative', '--no-interaction', '--no-progress', '--ignore-platform-req=ext-pdo_pgsql'], context: wasm_context());
    run(['php', 'bin/console', 'asset-map:compile'], context: wasm_context());
}

/**
 * Loads the corpus into SQLite, with the PHP of this machine, for publish-corpus. The build does not
 * load it: SQLite writes its own version in the file, so a corpus loaded elsewhere is another file.
 */
function snapshot(): void
{
    io()->section('Loading the corpus into ' . SNAPSHOT);

    // Downloaded once, by app:load here or there
    if (is_file(__DIR__ . '/data/oss-textdb.zip')) {
        fs()->copy(__DIR__ . '/data/oss-textdb.zip', WASM_APP . '/data/oss-textdb.zip');
    }

    $context = wasm_context()->withEnvironment([
        'DATABASE_URL' => 'sqlite:///%kernel.project_dir%/' . SNAPSHOT,
        // WASM_DATA is only in the browser
        'SESSIONS_DIR' => WASM_APP . '/var/sessions',
    ], false);
    run(['php', 'bin/console', 'doctrine:schema:create'], context: $context);
    run(['php', 'bin/console', 'app:load'], context: $context);
    run(['php', 'bin/console', 'cache:clear'], context: wasm_context());

    // Only the corpus: the queue of Messenger, that schema:create made, stays out of it
    $pdo = new PDO('sqlite:' . WASM_APP . '/' . SNAPSHOT);
    $pdo->exec('DROP TABLE IF EXISTS messenger_messages');
    $pdo->exec('VACUUM');
    $pdo = null;
}

/**
 * The page downloads the corpus once per version: data.json, next to PHP, says where it is, its
 * size and its sha256, as Hugging Face publishes them.
 */
function describe_corpus(): void
{
    $response = file_get_contents('https://huggingface.co/api/datasets/' . CORPUS_REPO . '/paths-info/main', context: stream_context_create(['http' => [
        'method' => 'POST',
        'header' => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query(['paths' => 'bard.sqlite']),
    ]]));
    $lfs = json_decode($response ?: 'null', true)[0]['lfs'] ?? throw new ProblemException(\sprintf('%s has no bard.sqlite: run castor wasm:publish-corpus.', CORPUS_REPO));

    fs()->dumpFile(__DIR__ . '/site/build/data.json', json_encode([
        'url' => CORPUS_URL,
        'size' => $lfs['size'],
        'sha256' => $lfs['oid'],
    ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES) . "\n");

    io()->text(\sprintf('site/build/data.json: %s, %d KB', CORPUS_URL, $lfs['size'] / 1024));
}

function wasm_context(): Castor\Context
{
    return context()->withWorkingDirectory(WASM_APP)->withQuiet()->withEnvironment(['APP_ENV' => 'prod', 'APP_DEBUG' => '0']);
}

/**
 * PHP, compiled to WASM by lyrixx/php-wasm-builder, with bard in it. Keep in sync with the cache in
 * .github/workflows/pages.yml.
 */
function stack(): Stack
{
    return Stack::named('bard')
        ->php('8.6.0')
        // What Symfony, Doctrine, Twig, intl and zip:// need. Not pgsql: SQLite.
        ->extensions('ctype', 'dom', 'fileinfo', 'filter', 'iconv', 'intl', 'mbstring', 'pdo_sqlite', 'session', 'simplexml', 'tokenizer', 'xml', 'zip', 'zlib')
        ->embed('build/wasm/app', at: '/app')
        ->warmup('bin/console', 'cache:warmup')
        ->opcache(Opcache::Runtime)
        // What is embedded, and the data of ICU, stay in the memory
        ->memory('256mb')
        ->targets(Target::Web)
        ->outputDir('site/build');
}

function build_if_missing(): void
{
    if (!is_file(stack()->artifact(Target::Web, 'wasm'))) {
        build();
    }
}

function is_listened_to(int $port): bool
{
    $socket = @fsockopen('127.0.0.1', $port, timeout: 1);
    if (false === $socket) {
        return false;
    }

    fclose($socket);

    return true;
}
