// What a browser asks bard, from node: `castor wasm:smoke` runs it. PHP runs as it does in the
// page, with the same build. What is not here is what only a browser does: the service worker,
// IndexedDB and the JavaScript of the application.

import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

const origin = 'https://example.test';

test('bard answers, with the corpus', async () => {
    const build = await import('../site/build/php-web.mjs');
    const php = await build.default();
    // What site/index.html does on the first visit: the corpus is not embedded, data.json says
    // where it is published
    const data = JSON.parse(await readFile(new URL('../site/build/data.json', import.meta.url), 'utf8'));
    const corpus = new Uint8Array(await (await fetch(data.url)).arrayBuffer());
    assert.equal(corpus.length, data.size, `${data.url} is not the corpus that data.json describes.`);
    php.FS.mkdirTree('/bard');
    php.FS.writeFile('/bard/data.db', corpus);

    const get = async (path) => {
        const response = await php.request({ url: `${origin}/app${path}`, headers: [] }, { documentRoot: '/app/public', basePath: '/app' });
        return { status: response.status, body: new TextDecoder().decode(response.body) };
    };

    const index = await get('/');
    assert.equal(index.status, 200, `/ answers ${index.status}: ${index.body.slice(0, 500)}`);
    assert.match(index.body, /Hamlet/, 'The index does not list Hamlet: the corpus is not there.');

    const folger = await get('/works/hamlet/folger');
    assert.equal(folger.status, 200);
    assert.match(folger.body, /Folger Shakespeare Library/);
    assert.doesNotMatch(folger.body, /Ask Bardado Chat/);
    assert.equal((await get('/works/hamlet/chat')).status, 404);

    const workId = /\/works\/([^"/.?]+)"/.exec(index.body)?.[1];
    assert.ok(workId, 'The index links to no work.');
    for (const path of [`/works/${workId}`, `/works/${workId}.lantern.xml`, `/works/${workId}.cast.lantern.xml`]) {
        const { status, body } = await get(path);
        assert.equal(status, 200, `${path} answers ${status}: ${body.slice(0, 500)}`);
    }
});
