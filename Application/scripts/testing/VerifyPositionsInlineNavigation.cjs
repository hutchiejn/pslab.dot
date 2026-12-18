/* Offline navigation test: no Laravel, orders, network, or database required. */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

(async () => {
    const partial = fs.readFileSync(path.resolve(__dirname, '../../resources/views/user/bots/partials/positions-inline-navigation.blade.php'), 'utf8');
    const script = partial.match(/<script>\s*([\s\S]*?)\s*<\/script>/);
    assert(script, 'inline script must render with Bot Details');
    const view = fs.readFileSync(path.resolve(__dirname, '../../resources/views/user/bots/show.blade.php'), 'utf8');
    assert(view.includes("@include('user.bots.partials.positions-inline-navigation')"));

    const events = {};
    const domEvents = [];
    let oldWorkspace = {dataset: {}};
    const region = {
        dataset: {}, attrs: {}, html: 'Before',
        querySelector(q) {return q === '[data-bot-position-workspace]' ? oldWorkspace : null;},
        contains(el) {return !!el?.insideRegion;},
        setAttribute(key,val) {this.attrs[key] = val;}, removeAttribute(key) {delete this.attrs[key];},
        set innerHTML(val) {this.html = val; oldWorkspace = {dataset: {}};},
        get innerHTML() {return this.html;}, prepend(el) {this.html = el.textContent + this.html;},
    };
    const document = {
        querySelector(q) {return q === '[data-bot-positions-fragment]' ? region : null;},
        addEventListener(type, handler, capture) {(events[type] ||= []).push({handler,capture});},
        dispatchEvent(event) {domEvents.push(event.type);},
        createElement() {return {attrs:{}, setAttribute(k,v) {this.attrs[k]=v;}, textContent:''};},
    };
    const state = {url:'https://pscriptlab.test/user/bots/abc?position_view=open&positions_page=3',requests:[],pushes:[],back:0};
    const window = {
        location: {
            get href() {return state.url;},
            get origin() {return new URL(state.url).origin;},
            get pathname() {return new URL(state.url).pathname;}
        },
        history: {pushState(_a,_b,next) {state.pushes.push(next);state.url=String(next);}},
        addEventListener(type,handler) {window[type]=handler;},
    };
    class DOMParser {
        parseFromString(markup) {
            return {querySelector(selector) {return selector === '[data-bot-positions-fragment]' && markup.startsWith('FRAGMENT#') ? {innerHTML:markup.slice(9)} : null;}};
        }
    }
    let fail = false;
    const fetch = async (url,options) => {
        state.requests.push({url,options});
        assert.equal(options.method,'GET');
        assert.equal(options.credentials,'same-origin');
        assert.equal(options.headers['X-PSLab-Positions'],'fragment');
        const view = new URL(url).searchParams.get('position_view');
        return {ok: !fail, url, text: async () => 'FRAGMENT#Rows for ' + view};
    };
    const context = vm.createContext({window,document,URL,AbortController,DOMParser,Event:class {constructor(type){this.type=type;}}, fetch});
    new vm.Script(script[1], {filename:'positions-inline-navigation.js'}).runInContext(context);
    assert.equal(region.dataset.botPositionsReady,'1');
    assert.equal(oldWorkspace.dataset.botPositionsReady,'1');
    const listeners = (type) => {
        const matches = events[type] || [];
        assert(matches.length > 0, `Missing ${type} handler`);
        assert(matches.every(x=>x.capture===true), `${type} needs capture for stale bundles`);
        return matches.map(x=>x.handler);
    };
    const tick=()=>new Promise(resolve=>setImmediate(resolve));
    const status = {
        href:'https://pscriptlab.test/user/bots/abc?position_view=history&positions_page=3',insideRegion:true,target:'',
        hasAttribute(){return false;},matches(q){return q==='[data-bot-positions-view]';},closest(){return null;}
    };
    const click = (link, properties={}) => {
        const e={button:0,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;},
            stopPropagation(){this.propagationStopped=true;},target:{closest(q){return q==='a[href]'?link:null;}},...properties};
        listeners('click').forEach(fn=>fn(e));return e;
    };
    const e = click(status);
    assert.equal(e.defaultPrevented,true, 'Normal link navigation must be cancelled synchronously');
    assert.equal(e.propagationStopped,true, 'Stale delegated handler must not run');
    await tick();
    assert.match(region.html,/Rows for history/);
    assert.equal(new URL(state.url).searchParams.get('positions_page'),'1');
    assert.equal(state.requests.length,1);
    assert(domEvents.includes('bot:positions-updated'));
    assert.equal(oldWorkspace.dataset.botPositionsReady,'1', 'Replaced DOM blocks stale initialization');

    const modified = click(status,{ctrlKey:true});
    assert.equal(modified.defaultPrevented,false, 'Ctrl-click opens new tab normally');
    assert.equal(state.requests.length,1);

    const pager = {href:'https://pscriptlab.test/user/bots/abc?position_view=history&positions_page=2',insideRegion:true,target:'',hasAttribute(){return false;},matches(){return false;},closest(q){return q==='[data-bot-positions-pagination]' ? {} : null;}};
    click(pager); await tick();
    assert.equal(new URL(state.url).searchParams.get('positions_page'),'2');

    const select = {insideRegion:true,value:'21',closest(q) {return q==='[data-bot-positions-exchange]'?this:null;}};
    const change={target:select,stopPropagation(){this.stopped=true;}};
    listeners('change').forEach(fn=>fn(change));await tick();
    assert(change.stopped);
    assert.equal(new URL(state.url).searchParams.get('position_exchange'),'21');
    assert.equal(new URL(state.url).searchParams.get('positions_page'),'1');

    const beforeBackPushes=state.pushes.length;
    state.url='https://pscriptlab.test/user/bots/abc?position_view=open&positions_page=1';
    window.popstate(); await tick();
    assert.match(region.html,/Rows for open/);
    assert.equal(state.pushes.length,beforeBackPushes);

    const detailRow={getAttribute(){return '123';},nextElementSibling:{
        attrs:{'data-bot-position-details':'123'},hidden:true,classList:{toggle(_cls,hidden){this.hidden=hidden;}},
        getAttribute(q){return this.attrs[q];}
    }};
    const button={insideRegion:true,attrs:{'aria-expanded':'false'},
        getAttribute(q){return this.attrs[q];},setAttribute(q,v){this.attrs[q]=v;},
        closest(q){return q==='tr[data-bot-position-id]'?detailRow:null;}};
    const detailClick={button:0,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;},stopPropagation(){this.stopped=true;},
        target:{closest(q){return q==='[data-bot-position-detail-toggle]'?button:null;}}};
    listeners('click').forEach(fn=>fn(detailClick));
    assert(detailClick.defaultPrevented && detailClick.stopped);
    assert.equal(button.attrs['aria-expanded'],'true');
    assert.equal(detailRow.nextElementSibling.hidden,false);

    fail=true;
    click(status);await tick();
    assert.match(region.html,/Could not load positions/);
    assert.equal(state.pushes.length,beforeBackPushes,'Failed requests must not change the URL');
    assert.equal(region.attrs['aria-busy'],undefined);
    console.log('PASS: inline capture intercepts normal clicks; status/pagination/exchange/back/details; stale-bundle guard; no page navigation; errors preserve state');
})().catch(error=>{console.error(error);process.exitCode=1;});
