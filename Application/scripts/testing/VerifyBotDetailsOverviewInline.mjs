// Read-only asset contract: the Blade-local tabs bind even with no Vite or Chart.js.
// Run: node scripts/testing/VerifyBotDetailsOverviewInline.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/user/bots/partials/target-overview.blade.php', import.meta.url), 'utf8');
const matches = [...template.matchAll(/<script>\s*([\s\S]*?)\s*<\/script>/g)];
assert.equal(matches.length, 1, 'The overview should have exactly one local initialization script');
assert.match(template, /<svg class="bot-target-overview-svg"/);
assert.match(template, /\$stats\['chart'\]/, 'The SVG must use actual saved-position cumulative data');
assert.match(template, /<polyline points="{{ \$plotPolyline }}"/);
assert.match(template, /@if \(\$plotCount > 1\)/);
const script = matches[0][1];

const tabs = ['overall','target-9','target-10'].map(key => ({
    dataset:{overviewTab:key}, tabIndex:-1, selected:false, handlers:{},
    classList:{toggle(){}}, setAttribute(name,value){this[name]=value;},
    addEventListener(type,fn){assert.equal(this.handlers[type],undefined, 'No duplicate tab handlers');this.handlers[type]=fn;},
    focus(){this.focused=true;}
}));
const panels = ['overall','target-9','target-10'].map(key => ({dataset:{overviewPanel:key},hidden:key!=='overall'}));
const root = {
    dataset:{},
    querySelectorAll(s){return s==='[data-overview-tab]'?tabs:s==='[data-overview-panel]'?panels:[];}
};
const scriptElement = {closest(s){return s==='[data-bot-target-overview]'?root:null;}};
const disclosure = {open:false};
const link = {handler:undefined, addEventListener(type,fn){if(type==='click') this.handler=fn;}};
const links=[link];
const lifecycle = {};
let disclosureInserted = false;
const document = {
    currentScript:scriptElement, readyState:'loading',
    getElementById(id){return id==='botWebhookTemplatesDisclosure' && disclosureInserted ? disclosure:null;},
    querySelectorAll(){return links;},
    addEventListener(name,fn){lifecycle[name]=fn;}
};
const window = {location:{hash:''}};
const ctx={document,window,Array,String};
runInNewContext(script,ctx);
assert.equal(root.dataset.overviewInitialized,'true');
assert.equal(tabs[0]['aria-selected'],'true');
assert.equal(typeof lifecycle.DOMContentLoaded, 'function', 'Shortcut binding must wait for later Blade content');
disclosureInserted = true;
lifecycle.DOMContentLoaded();
assert.equal(typeof link.handler, 'function');
link.handler();
assert.equal(disclosure.open, true);

assert.equal(panels[0].hidden,false);
assert.equal(panels[1].hidden,true);
tabs[1].handlers.click();
assert.equal(tabs[1]['aria-selected'],'true');
assert.equal(tabs[0]['aria-selected'],'false');
assert.equal(panels[0].hidden,true);
assert.equal(panels[1].hidden,false);
tabs[1].handlers.keydown({key:'ArrowRight',preventDefault(){this.prevented=true;}});
assert.equal(panels[2].hidden,false);
assert.equal(tabs[2].focused,true);
tabs[2].handlers.keydown({key:'Home',preventDefault(){}});
assert.equal(panels[0].hidden,false);
// Vite/standalone module may be loaded later: repeat must be idempotent.
runInNewContext(script,ctx);
assert.equal(root.dataset.overviewInitialized,'true');
console.log('PASS: Blade-local Overall/Binance/Bitget tabs, keyboard switching, idempotence, and server-side SVG chart contract');
