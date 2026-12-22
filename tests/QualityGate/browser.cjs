const assert = require('node:assert/strict');
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');
const { chromium } = require(process.env.QUALITY_PLAYWRIGHT || '/opt/announce-browser/node_modules/playwright-core');

const base = new URL(process.env.QUALITY_BASE_URL || 'http://127.0.0.1:8000');
assert.equal(base.hostname, '127.0.0.1', 'Never run against a merchant');
const metadata = JSON.parse(fs.readFileSync(process.env.QUALITY_CONFIG_JSON, 'utf8'));
const products = JSON.parse(fs.readFileSync(process.env.QUALITY_PRODUCTS_JSON, 'utf8'));
const fixture = process.env.QUALITY_FIXTURE_COMMAND;
const browserPath = process.env.CHROMIUM || '/usr/bin/chromium';
const failures = [];
const checks = [];
const check = async (label, fn) => {
    try {
        await fn();
        checks.push(label);
        console.log('PASS:', label);
    } catch (error) {
        failures.push(label + ': ' + error.message);
        console.error('FAIL:', failures.at(-1));
    }
};
function textLimit(field) {
    const found = String(field.rules).match(/(?:^|\|)max:(\d+)(?:\||$)/);
    assert.ok(found, 'Text field needs an explicit bounded input contract: '+field.code);
    return Number(found[1]);
}
const valueFor = (field, length) => ('Z' + field.name.replace(/[^a-z0-9]/gi,'') + 'é').repeat(length).slice(0,length);
const fieldLocator = (page, field) => page.locator('input:not([type=hidden])[name='+JSON.stringify(field.name)+'],textarea[name='+JSON.stringify(field.name)+'],select[name='+JSON.stringify(field.name)+']');
async function enter(page, item, value) {
    const locator = fieldLocator(page,item);
    if (item.type === 'boolean') {
        // Bagisto uses checkbox + hidden zero value. Verify actual type rather than bypassing it.
        if (!(await locator.isChecked())) { await locator.check({force:true}); }
    } else if (['text','textarea'].includes(item.type)) {
        await locator.fill(value);
    } else {
        throw Error('New control requires an explicit user interaction strategy: '+item.code+' '+item.type);
    }
}
async function submit(page, group) {
    const post = page.waitForRequest(r => r.method()==='POST' && new URL(r.url()).pathname===group.url, {timeout: 6000});
    // Attach rejection handler now so a synchronous client validator failure cannot be hidden.
    const seen = post.then(r=>r,()=>null);
    await page.getByRole('button',{name:/save configuration/i}).click();
    const request=await seen;
    assert.ok(request, 'Native Save did not submit a POST');
    const response=await request.response();
    assert.ok(response&&response.status()>=200&&response.status()<400,'Native configuration save returned an error');
    await page.waitForLoadState('domcontentloaded');
}
(async()=>{
    assert.ok(metadata.length && products.future && products.ordinary && fixture);
    const browser=await chromium.launch({executablePath:browserPath, headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
    try {
        for(const group of metadata) {
            const ctx=await browser.newContext({locale:'en-US',viewport:{width:1440,height:1000}});
            const page=await ctx.newPage();
            page.setDefaultTimeout(9000);
            const js=[];
            page.on('pageerror',e=>js.push(e.message));
            page.on('console',m=>{ if(m.type()==='error' && !/Failed to load resource/.test(m.text()))js.push(m.text()); });
            // Known fresh-seed account only. The script refuses non-loopback hosts.
            await check('browser save and reload every field '+group.url,async()=>{
                await page.goto(new URL('/admin/login',base).href);
                await page.locator('input[name=email]').fill('admin@example.com');
                await page.locator('input[name=password]').fill('admin123');
                await page.getByRole('button',{name:/sign in/i}).click();
                await page.waitForURL(u=>!u.pathname.endsWith('/login'));
                await page.goto(new URL(group.url,base).href);
                const expected = new Map();
                for(const field of group.fields) {
                    const value = ['text','textarea'].includes(field.type) ? valueFor(field,textLimit(field)) : true;
                    await enter(page,field,value);
                    expected.set(field.code,value);
                }
                try { await submit(page,group); } catch(error) {
                    throw Error(error.message+'; browser errors: '+js.join('; '));
                }
                await page.goto(new URL(group.url,base).href);
                for(const field of group.fields) {
                    const loc=fieldLocator(page,field);
                    if(field.type==='boolean') assert.equal(await loc.isChecked(),true,field.code);
                    else assert.equal(await loc.inputValue(),expected.get(field.code),field.code);
                }
                assert.deepEqual(js,[],'Unhandled browser errors when saving legal boundary values');
            });
            // Each invalid boundary must leave the last committed value untouched. Never accept a silent no-op.
            for(const field of group.fields.filter(x=>['text','textarea'].includes(x.type))) {
                await check('reject max+1 '+field.code,async()=>{
                    await page.goto(new URL(group.url,base).href);
                    const loc=fieldLocator(page,field);
                    const before=await loc.inputValue();
                    const invalid=valueFor(field,textLimit(field)+1);
                    await loc.fill(invalid);
                    const errorsBefore=js.length;
                    const save=page.getByRole('button',{name:/save configuration/i});
                    await save.click();
                    // Wait for either native validation UI or a server response that navigates back.
                    const validation=page.locator('.text-red-600,.text-red-500,[role=alert]').filter({hasText:/character|maximum|at most|less|invalid|length/i}).first();
                    await validation.waitFor({state:'visible',timeout:5000});
                    assert.equal(js.length,errorsBefore,'Unexpected JS error instead of validation');
                    await page.goto(new URL(group.url,base).href);
                    assert.equal(await fieldLocator(page,field).inputValue(),before,'Invalid value persisted');
                });
            }
            await ctx.close();
        }
        const permissions=JSON.parse(execFileSync(fixture,['acl'],{encoding:'utf8'}));
        for(const [index,permission] of permissions.entries()) {
            await check('native role selection, ancestor permissions, navigation '+permission.key,async()=>{
                const ctx=await browser.newContext({locale:'en-US',viewport:{width:1440,height:1000}});
                try {
                    const page=await ctx.newPage();
                    page.setDefaultTimeout(9000);
                    await page.goto(new URL('/admin/login',base).href);
                    await page.locator('input[name=email]').fill('admin@example.com');
                    await page.locator('input[name=password]').fill('admin123');
                    await page.getByRole('button',{name:/sign in/i}).click();
                    await page.waitForURL(u=>!u.pathname.endsWith('/login'));
                    await page.goto(new URL('/admin/settings/roles/create',base).href);
                    const name='quality-gate-'+(Date.now()+index);
                    await page.locator('input[name=name]').fill(name);
                    await page.locator('textarea[name=description]').fill('Synthetic permission contract');
                    await page.getByPlaceholder('Search permissions').fill('Dashboard');
                    await page.locator('label').filter({has:page.locator('input[type=checkbox][value="dashboard"]')}).click();
                    await page.getByPlaceholder('Search permissions').fill(permission.label);
                    await page.locator('label').filter({has:page.locator('input[type=checkbox][value='+JSON.stringify(permission.key)+']')}).click();
                    await page.getByRole('button',{name:'Save Role'}).click();
                    await page.waitForURL(u=>u.pathname.endsWith('/settings/roles'));
                    const identity=JSON.parse(execFileSync(fixture,['role-user',name,permission.key],{encoding:'utf8'}));
                    const member=await browser.newContext({locale:'en-US',viewport:{width:1440,height:1000}});
                    try {
                        const p=await member.newPage();
                        p.setDefaultTimeout(9000);
                        await p.goto(new URL('/admin/login',base).href);
                        await p.locator('input[name=email]').fill(identity.email);
                        await p.locator('input[name=password]').fill('quality-test-only-123');
                        await p.getByRole('button',{name:/sign in/i}).click();
                        await p.waitForURL(u=>!u.pathname.endsWith('/login'));
                        const response=await p.goto(new URL(permission.url,base).href);
                        assert.equal(response.status(),200,'Authorized role cannot open the module');
                        const native=p.locator('nav a:not([data-announce-shortcut])').filter({hasText:permission.label});
                        assert.ok(await native.count()>0,'Native permission navigation missing (floating shortcut does not count)');
                        assert.ok(await native.first().isVisible(),'Native page navigation is not visible');
                        assert.equal(await p.locator('[data-announce-shortcut]').count(),0,'Native path must not use a duplicate floating fallback');
                    } finally { await member.close(); }
                } finally { await ctx.close(); }
            });
        }
        // Seed independent copy variants, even if the configuration browser itself is broken.
        // Generate from the configured length instead of freezing a particular label.
        const button=metadata.flatMap(x=>x.fields).find(x=>x.code.endsWith('.button'));
        assert.ok(button,'Notify form copy requires a discoverable button length');
        const n=textLimit(button);
        const variants=[
            ['short','Notify me'],['max-spaced',('Notify readers about this edition ').repeat(n).slice(0,n)],
            ['max-unbroken','W'.repeat(n)],['max-unicode','Ж'.repeat(n)],
            ['max-rtl','م'.repeat(n)]
        ];
        for(const [name,copy] of variants) {
            execFileSync(fixture,['layout',copy],{stdio:['ignore','pipe','inherit']});
            const ctx=await browser.newContext();
            const page=await ctx.newPage();
            page.setDefaultTimeout(9000);
            const js=[];
            page.on('pageerror',e=>js.push(e.message));
            for(const width of [320,375,768,1024,1440]) {
                await check('layout '+name+' '+width,async()=>{
                    await page.setViewportSize({width,height:1000});
                    await page.goto(new URL('/'+products.future,base).href);
                    const panel=page.locator('.announce-notify-panel');
                    await panel.waitFor();
                    const metrics=await panel.evaluate(el=>{
                        const input=el.querySelector('input[type=email]');
                        const button=el.querySelector('button[type=submit]');
                        const box=x=>{const r=x.getBoundingClientRect();return {w:r.width,h:r.height,l:r.left,r:r.right,t:r.top,b:r.bottom};};
                        return {panel:box(el),email:box(input),button:box(button),copy:button.innerText.trim(),
                            body:document.documentElement.scrollWidth, viewport:innerWidth,overflow:el.scrollWidth-el.clientWidth,
                            column:!!el.closest('[data-announce-product-information]'),nested:!!el.querySelector('form').parentElement.closest('form')};
                    });
                    assert.equal(metrics.copy,copy.trim(),'Fixture copy did not reach actual storefront');
                    assert.ok(metrics.column&&!metrics.nested,JSON.stringify(metrics));
                    assert.ok(metrics.body<=metrics.viewport+1&&metrics.overflow<=1,JSON.stringify(metrics));
                    assert.ok(metrics.email.w>=Math.min(140,metrics.panel.w-36)&&metrics.email.h>=44, 'Unusable email input: '+JSON.stringify(metrics));
                    assert.ok(metrics.button.h>=44&&metrics.button.w>=44,JSON.stringify(metrics));
                    for(const box of [metrics.email,metrics.button]) assert.ok(box.l>=metrics.panel.l-1&&box.r<=metrics.panel.r+1,JSON.stringify(metrics));
                    assert.deepEqual(js,[],'Storefront runtime errors');
                });
            }
            await page.goto(new URL('/'+products.ordinary,base).href);
            await check('normal product unaffected '+name,async()=>{
                assert.equal(await page.locator('.announce-notify-panel').count(),0);
                assert.ok(await page.locator('button[type=submit]').count()>0);
            });
            await ctx.close();
        }
        const locales=JSON.parse(execFileSync(fixture,['locales'],{encoding:'utf8'}));
        assert.equal(locales.length,23,'Expected real storefront locale coverage');
        for(const entry of locales) {
            const ctx=await browser.newContext();
            try {
                const page=await ctx.newPage();
                page.setDefaultTimeout(9000);
                for(const width of [375,768,1024,1440]) {
                    await check('real locale '+entry.locale+' '+entry.direction+' '+width,async()=>{
                        await page.setViewportSize({width,height:1000});
                        const res=await page.goto(new URL(entry.url,base).href);
                        assert.equal(res.status(),200,'Localized product page unavailable');
                        const panel=page.locator('.announce-notify-panel');
                        await panel.waitFor();
                        const result=await panel.evaluate(el=>({lang:document.documentElement.lang,dir:document.documentElement.dir,button:el.querySelector('button').innerText.trim(),email:el.querySelector('label span').innerText.trim(),width:el.querySelector('input[type=email]').getBoundingClientRect().width,doc:document.documentElement.scrollWidth,viewport:innerWidth,overflow:el.scrollWidth-el.clientWidth}));
                        assert.equal(result.lang.replace('-','_').toLowerCase(),entry.locale.replace('-','_').toLowerCase(),'Requested locale was not actually activated');
                        assert.equal(result.dir,entry.direction,'Wrong page writing direction');
                        assert.equal(result.button,entry.button,'Localized button text missing');
                        assert.equal(result.email,entry.email,'Localized email label missing');
                        assert.ok(result.doc<=result.viewport+1&&result.overflow<=1&&result.width>=120,JSON.stringify(result));
                    });
                }
            } finally { await ctx.close(); }
        }
    } finally { await browser.close(); }
    console.log('Browser gate',checks.length,'pass',failures.length,'fail');
    if(failures.length) process.exitCode=1;
})().catch(error=>{console.error(error);process.exitCode=1;});
