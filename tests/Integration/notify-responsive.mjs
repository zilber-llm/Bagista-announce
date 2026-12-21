import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const browser = process.env.CHROMIUM || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const port = Number(process.env.CHROME_DEBUG_PORT || 49212);
const base=process.env.PROOF_BASE_URL || 'http://127.0.0.1:49112';
assert.ok(new URL(base).hostname === '127.0.0.1');
const chrome = spawn(browser, [
    '--headless=new','--disable-gpu','--disable-background-networking','--disable-default-apps',
    '--disable-sync','--no-first-run','--disable-component-update',
    `--user-data-dir=${process.cwd()}/chrome-profile`,`--remote-debugging-port=${port}`,'about:blank',
], { stdio: 'ignore' });
const failures = [];
let ws;
try {
    const endpoint = `http://127.0.0.1:${port}/json/list`;
    let tab;
    for (let i=0; i<40 && !tab; i++) {
        try {
            const tabs = await (await fetch(endpoint)).json();
            tab = tabs.find(row=> row.type === 'page');
        } catch { await pause(250); }
    }
    assert.ok(tab, 'Chromium did not launch');
    ws = new WebSocket(tab.webSocketDebuggerUrl);
    await new Promise((resolve,reject) => { ws.addEventListener('open',resolve,{once:true}); ws.addEventListener('error',reject,{once:true}); });
    let count=0;
    const pending = new Map;
    ws.addEventListener('message', ({data}) => {
        const msg=JSON.parse(data);
        if (msg.id && pending.has(msg.id)) {
            const [resolve,reject] = pending.get(msg.id);
            pending.delete(msg.id);
            msg.error ? reject(new Error(JSON.stringify(msg.error))) : resolve(msg.result);
        }
        if (msg.method==='Runtime.exceptionThrown') {
            failures.push(msg.params.exceptionDetails?.exception?.description ?? msg.params.exceptionDetails?.text ?? 'exception');
        }
    });
    const send = (method,params={}) => new Promise((resolve,reject)=>{
        const id=++count; pending.set(id,[resolve,reject]);
        ws.send(JSON.stringify({id,method,params}));
    });
    await send('Page.enable');
    await send('Runtime.enable');
    const evaluate=async fn => (await send('Runtime.evaluate',{expression:`(${fn.toString()})()`,returnByValue:true})).result.value;
    const waitFor=async fn => {
        for (let i=0;i<75;i++) {
            const result=await evaluate(fn);
            if (result !== null && result !== undefined && result !== false) return result;
            await pause(200);
        }
        throw new Error('Element did not render: '+JSON.stringify(await evaluate(()=>({
            url:location.href,title:document.title,page:document.body?.innerText.substring(0,200),
        })))+' js '+failures.join(';').slice(0,1600));
    };
    const products=JSON.parse(await fs.readFile('products.json','utf8'));
    for (const width of [375,768,1024,1440]) {
        await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
        await send('Page.navigate',{url:`${base}/${products.future}?width=${width}`});
        await waitFor(()=> document.querySelectorAll('.announce-notify-panel').length === 1 && document.images.length > 0);
        const metrics=await evaluate(() => {
            const panel=document.querySelector('.announce-notify-panel');
            const details=panel.closest('[data-announce-product-information]');
            const title=details?.querySelector('h1');
            const slot=panel.closest('[data-announce-notify-slot]');
            const input=panel.querySelector('input[type=email]');
            const button=panel.querySelector('button');
            const form=panel.querySelector('form');
            const rect=element=> {
                const b=element?.getBoundingClientRect();
                return b ? Object.fromEntries(['left','right','top','bottom','width','height'].map(k=>[k,Math.round(b[k])])) : null;
            };
            const reread=rect(panel);
            return {
                title:rect(title), panel:reread, slot:rect(slot), details:rect(details), input:rect(input), button:rect(button),
                panelOverflow:panel.scrollWidth-panel.clientWidth, documentWidth:document.documentElement.scrollWidth,
                viewport:innerWidth, nested:Boolean(form.parentElement.closest('form')),
                purchaseBody:Boolean(details?.querySelector('[name=quantity], [name=is_buy_now]')),
                checkboxCount:panel.querySelectorAll('input[type=checkbox]').length,
                label:button.innerText,
                grid:getComputedStyle(panel.querySelector('.announce-notify-fields')).gridTemplateColumns,
            };
        });
        assert.ok(metrics.slot&&metrics.details&&metrics.title, JSON.stringify(metrics));
        assert.ok(metrics.panel.top>=metrics.title.bottom);
        assert.ok(metrics.panel.left>=0 && metrics.panel.right<=width, JSON.stringify(metrics));
        assert.ok(metrics.input.right<=metrics.panel.right && metrics.button.right<=metrics.panel.right);
        assert.ok(metrics.panelOverflow<=1, JSON.stringify(metrics));
        assert.equal(metrics.nested,false);
        assert.equal(metrics.purchaseBody,false);
        assert.ok(metrics.input.height>=44 && metrics.button.height>=44);
        assert.ok(width===375 ? metrics.button.top>=metrics.input.bottom : Math.abs(metrics.button.bottom-metrics.input.bottom)<=1);
        assert.ok(metrics.panel.width<=metrics.details.width);
        console.log(width, JSON.stringify(metrics));
        const shot=await send('Page.captureScreenshot',{format:'png'});
        await fs.writeFile(`notify-${width}.png`, Buffer.from(shot.data,'base64'));
    }
    await send('Page.navigate',{url:`${base}/${products.ordinary}`});
    await waitFor(()=>document.querySelector('[name=product_id]')?.closest('form')?.querySelector('button[type=submit]'));
    assert.equal(await evaluate(()=>document.querySelectorAll('.announce-notify-panel').length),0);
    assert.deepEqual(failures,[]);
    console.log('PASS: native desktop/tablet/mobile placement, accessible dimensions and ordinary purchase form unaffected.');
} finally {
    ws?.close();
    chrome.kill('SIGTERM');
}
