import { chromium } from 'playwright';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

const [directory, stage] = process.argv.slice(2);
if (!directory || !['before','after'].includes(stage)) throw new Error('Supply an evidence directory and before or after.');
const origin = 'https://pscriptlab.test';
const paths = ['', 'crypto-profit-calculator','position-size-calculator','risk-reward-calculator','liquidation-calculator','trading-fee-calculator','dca-calculator','crypto-converter','portfolio-calculator','exchange-comparison-tool','strategy-backtester','bitcoin-halving-tracker','market-sentiment-tracker','strategy-analyzer','tradingview-strategy-tester'];
const folder = join(directory, stage);
await mkdir(folder, { recursive: true });
const browser = await chromium.launch({ channel:'chrome' });
const report = [];
try {
    const jobs = paths.flatMap(slug => ['light','dark'].map(theme => ({slug,theme})));
    async function worker() {
        const context = await browser.newContext({ignoreHTTPSErrors:true, reducedMotion:'reduce', viewport:{width:1440,height:900}});
        await context.addCookies([{name:'cookie_accepted',value:'1',url:origin}]);
        while (jobs.length) {
            const {slug,theme} = jobs.shift();
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('console', msg => { if(msg.type()==='error') errors.push(msg.text()); });
            await page.addInitScript(t => localStorage.setItem('pscriptlab.theme',t),theme);
            const response = await page.goto(origin+'/tools'+(slug?'/'+slug:''),{waitUntil:'load',timeout:90000});
            if (!response.ok()) throw new Error('Unexpected HTTP '+response.status()+' for '+slug);
            const consent = page.locator('#acceptCookie');
            if (await consent.isVisible()) await consent.click();
            if (await page.locator('#ct-results').count()) await page.waitForFunction(()=>document.querySelector('#ct-results dd') || /unavailable|Could not/.test(document.querySelector('#ct-status')?.textContent||''),null,{timeout:15000}).catch(()=>{});
            const metadata = await page.evaluate(()=>({
                title:document.title, description:document.querySelector('meta[name=description]')?.content,
                canonical:document.querySelector('link[rel=canonical]')?.href, schema:[...document.querySelectorAll('script[type="application/ld+json"]')].map(s=>JSON.parse(s.textContent)),
                links:[...document.querySelectorAll('main a[href]')].map(a=>a.href)
            }));
            for(const width of [1440,1024,768,390,360]){
                await page.setViewportSize({width,height:900});
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                const measured = await page.evaluate(()=>({
                    theme:document.documentElement.dataset.theme, width:innerWidth,
                    pageOverflow:document.documentElement.scrollWidth-innerWidth,
                    mainOverflow:document.querySelector('main').scrollWidth-document.querySelector('main').clientWidth,
                    h1:document.querySelector('main h1')?.innerText,
                    unlabeled:[...document.querySelectorAll('main input:not([type=hidden]),main select,main textarea')].filter(e=>e.offsetWidth&&!e.labels?.length&&!e.getAttribute('aria-label')&&!e.getAttribute('aria-labelledby')).map(e=>e.id)
                }));
                const file=(slug||'directory')+'-'+theme+'-'+width+'.jpg';
                await page.screenshot({path:join(folder,file),fullPage:true,type:'jpeg',quality:67,animations:'disabled',style:'.phpdebugbar,.phpdebugbar-openhandler{display:none!important}'});
                if (measured.theme !== theme || measured.width !== width || !measured.h1) throw new Error('Unexpected layout for '+file);
                report.push({slug,theme,width,status:response.status(),file,...measured,metadata,errors:[...new Set(errors)]});
            }
            await page.close();
        }
        await context.close();
    }
    await Promise.all([worker(),worker(),worker()]);
} finally { await writeFile(join(folder,'audit.json'),JSON.stringify(report,null,2)); await browser.close(); }
console.log(stage,report.length,'captures; overflow cases:',report.filter(r=>r.pageOverflow>1||r.mainOverflow>1).length);
