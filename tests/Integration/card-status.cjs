const assert = require('node:assert/strict');
const fs = require('node:fs');
const {setTimeout: delay} = require('node:timers/promises');
const vm = require('node:vm');

const root = process.env.QUALITY_PACKAGE_ROOT || require('node:path').join(__dirname, '../..');
const blade = fs.readFileSync(require('node:path').join(root, 'src/Resources/views/shop/components/products/card.blade.php'), 'utf8');
assert.ok(blade.includes('const waitingForStatus'), 'Card render lacks bounded per-card status lookup');
const chunk = blade.slice(
    blade.indexOf('const waitingForStatus'),
    blade.indexOf('            methods: {', blade.indexOf('const waitingForStatus'))
).replaceAll(/@json\(route\([^)]*\)\)/g, '"/announce/card-status"')
 .replaceAll(/\{\{.*?\}\}/g, '').trimEnd().replace(/,$/, '') + '});';

function init(get) {
    let component;
    vm.runInNewContext(chunk, {app: {component(name, definition) { component = definition; }}, URLSearchParams, setTimeout});
    const newCard = (id) => {
        const card = {...component.data(), product: {id}, $axios: {get}};
        component.watch['product.id'].handler.call(card, id);
        return card;
    };
    return [newCard, component];
}

(async () => {
    const [normal] = init(async (url, opts) => {
        assert.equal(url, '/announce/card-status');
        // Bound the network call separately; keep success/failure behavior checks independent.
        return {data: {coming_soon_ids: [126]}};
    });
    const pre = normal(126), inStock = normal(127);
    await delay(20);
    assert.equal(pre.isComingSoon, true);
    assert.equal(inStock.isComingSoon, false);

    const failures = [];
    for (const [label, get] of [
        ['429', async () => { throw Object.assign(new Error('throttled'), {response: {status: 429}}); }],
        ['network failure', async () => { throw new Error('network timeout'); }],
        ['malformed payload', async () => ({data: {coming_soon_ids: {1: 126}}})],
    ]) {
        const [make, component] = init(get);
        const card = make(126);
        await delay(20);
        if (card.isComingSoon !== false) failures.push(label+': native price/purchase controls must return after lookup failure');
        const stale = make(127);
        stale.product = {id: 300};
        await delay(20);
        if (stale.isComingSoon !== null) failures.push(label+': failed lookup updated a different mounted product');
    }
    assert.ok(blade.includes('v-if="isComingSoon === false"'));
    assert.deepEqual(failures, [], 'Card fallback contract');
    console.log('Card status: list success, 429/timeout/malformed fallback, stale-product isolation PASS');
})().catch(error => { console.error(error); process.exitCode = 1; });
