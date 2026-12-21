const assert = require('node:assert/strict');
const fs = require('node:fs');
const {setTimeout: delay} = require('node:timers/promises');
const vm = require('node:vm');

const blade = fs.readFileSync(require('node:path').join(__dirname, '../../src/Resources/views/shop/components/products/card.blade.php'), 'utf8');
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
        assert.equal(opts.timeout, 3000);
        return {data: {coming_soon_ids: [126]}};
    });
    const pre = normal(126), inStock = normal(127);
    await delay(20);
    assert.equal(pre.isComingSoon, true);
    assert.equal(inStock.isComingSoon, false);

    for (const get of [
        async () => { throw Object.assign(new Error('throttled'), {response: {status: 429}}); },
        async () => { throw new Error('network timeout'); },
        async () => ({data: {coming_soon_ids: {1: 126}}}),
    ]) {
        const [make, component] = init(get);
        const card = make(126);
        await delay(20);
        assert.equal(card.isComingSoon, false, 'native price/purchase controls must return after lookup failure');
        const stale = make(127);
        stale.product = {id: 300};
        await delay(20);
        assert.equal(stale.isComingSoon, null, 'failed lookup must not update a different mounted product');
    }
    assert.ok(blade.includes('v-if="isComingSoon === false"'));
    console.log('Card status: list success, 429/timeout/malformed fallback, stale-product isolation PASS');
})().catch(error => { console.error(error); process.exitCode = 1; });
