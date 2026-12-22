const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require(process.env.QUALITY_PLAYWRIGHT || '/opt/announce-browser/node_modules/playwright-core');

const base = new URL(process.env.QUALITY_BASE_URL || 'http://127.0.0.1:8000');
assert.equal(base.hostname,'127.0.0.1');
const products = JSON.parse(fs.readFileSync(process.env.QUALITY_PRODUCTS_JSON,'utf8'));
(async()=>{
    const browser=await chromium.launch({executablePath:process.env.CHROMIUM || '/usr/bin/chromium',headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
    const failures=[];
    try {
        for(const width of [375,768,1024,1440]) {
            const page=await browser.newPage({viewport:{width,height:1000}});
            try {
                await page.goto(new URL('/'+products.future,base).href);
                const form=page.locator('form').filter({has:page.locator('input[type=email][autocomplete=email]')});
                await form.first().waitFor({timeout:8000});
                assert.equal(await form.count(),1,'Exactly one reachable subscription form');
                const result=await form.evaluate(el=>{
                    const title=document.querySelector('h1'),email=el.querySelector('input[type=email]'),button=el.querySelector('button[type=submit]');
                    if(!title||!email||!button) throw Error('Missing product title or purchase control');
                    const r=x=>{const b=x.getBoundingClientRect();return {x:b.left,right:b.right,top:b.top,bottom:b.bottom,width:b.width,height:b.height};};
                    return {form:r(el),title:r(title),email:r(email),button:r(button),viewport:innerWidth,document:document.documentElement.scrollWidth,nested:!!el.parentElement.closest('form')};
                });
                assert.ok(!result.nested&&result.form.top>=result.title.bottom-1,'Form must be in the information flow below product title: '+JSON.stringify(result));
                assert.ok(result.document<=result.viewport+1&&result.email.right<=result.viewport+1&&result.button.right<=result.viewport+1,'Page and controls must fit viewport: '+JSON.stringify(result));
                assert.ok(result.email.width>=120,'Email input is unusable');
                if(width>=1024) assert.ok(result.form.x>=result.title.x-24&&result.form.right<=result.title.right+24,'Form must be aligned with product information, not below full-width gallery: '+JSON.stringify(result));
                console.log('PASS stock form',width);
            } catch(error) {
                failures.push(width+': '+error.message);
                console.error('FAIL stock form',failures.at(-1));
            } finally {await page.close();}
        }
    } finally {await browser.close();}
    console.log('Stock form contract',4-failures.length,'passed',failures.length,'failed');
    if(failures.length)process.exitCode=1;
})().catch(err=>{console.error(err);process.exitCode=1;});
