/* No Laravel/network/trading orders. Run: node scripts/testing/VerifyPositionsTabNavigation.cjs */
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const assert = require('assert');

(async () => {
    const source = fs.readFileSync(path.resolve(__dirname, '../../../assets/extra/js/bot-positions-table.js'), 'utf8');
    const callbacks = {};
    const events = [];
    const document = {
        readyState: 'loading',
        addEventListener(name, cb) { callbacks[name] = cb; },
        createElement() { return { attrs: {}, setAttribute(n, v) {this.attrs[n] = v;}, textContent:'', remove() {} }; },
        dispatchEvent(event) { events.push(event.type); },
    };
    class Parser {
        parseFromString(html, mime) {
            assert.strictEqual(mime, 'text/html');
            return {querySelector(selector) {return html.includes('data-bot-positions-fragment') && selector === '[data-bot-positions-fragment]'
                ? {innerHTML: html.split('###')[1]} : null; }};
        }
    }
    const ctx = vm.createContext({document, DOMParser: Parser, Event: class {constructor(type){this.type=type;}},
        URL, URLSearchParams, AbortController});
    vm.runInContext(source, ctx, {filename: 'bot-positions-table.js'});
    assert.equal(typeof ctx.__pslabPositionsUi.init, 'function');

    const state = {current: 'https://pslab.test/bots/token?position_view=open&positions_page=3&position_exchange=all', requests: [], pushes: []};
    const listeners = {};
    const environment = {
        location: {get href() {return state.current;}},
        history: {pushState(_state, _title, url) {state.pushes.push(url);state.current=url;}},
        addEventListener(type, fn) {listeners[type]=fn;},
        async fetch(url, options) {
            state.requests.push({url,options});
            assert.equal(options.method, 'GET');
            assert.equal(options.headers['X-PSLab-Positions'], 'fragment');
            assert.equal(options.credentials, 'same-origin');
            return {ok:true, async text(){return '<div data-bot-positions-fragment>###Server rows for ' + new URL(url).searchParams.get('position_view') + '</div>';}};
        },
    };
    let markup = 'Existing OPEN rows';
    const listenersOnRegion = {};
    const region = {dataset: {}, attributes:{}, contains(){return true;},
        set innerHTML(v){markup=v;},get innerHTML(){return markup;},
        setAttribute(k,v){this.attributes[k]=v;},removeAttribute(k){delete this.attributes[k];},
        querySelector(){return null;}, prepend(){throw new Error('No error expected');},
        addEventListener(name,cb){listenersOnRegion[name]=cb;},
    };
    const api = ctx.__pslabPositionsUi.init(region, environment);
    assert(api);
    const nextTick = () => new Promise(resolve=>setImmediate(resolve));
    function clickLink(link, modifiers={}) {
        const event={defaultPrevented:false,button:0,ctrlKey:false,metaKey:false,shiftKey:false,altKey:false,
            preventDefault(){this.defaultPrevented=true;}, target:{closest(selector){return selector==='[data-bot-position-detail-toggle]'?null:selector==='a[href]'?link:null;}},...modifiers};
        listenersOnRegion.click(event);
        return event;
    }
    const link = {href:'https://pslab.test/bots/token?position_view=history&positions_page=1&position_exchange=all',
        matches(q){return q==='[data-bot-positions-view]';},closest(){return null;},target:''};
    const event=clickLink(link);
    await nextTick();
    assert.equal(event.defaultPrevented,true);
    assert.match(markup,/Server rows for history/);
    assert.equal(state.requests.length,1);
    assert.equal(state.pushes.length,1);
    assert.equal(new URL(state.current).searchParams.get('positions_page'),'1');
    assert(!('assign' in environment.location),'No full-page navigation');
    assert(events.includes('bot:positions-updated'),'Must notify the P&L refresh');

    const modified=clickLink(link,{ctrlKey:true});
    await nextTick();
    assert.equal(modified.defaultPrevented,false);
    assert.equal(state.requests.length,1,'Ctrl-click uses normal browser behavior');

    // Pagination loads just the next fragment and keeps the active History view.
    const page2={href:'https://pslab.test/bots/token?position_view=history&positions_page=2&position_exchange=all',
        matches(){return false;},closest(s){return s==='[data-bot-positions-pagination]'?{}:null;},target:''};
    clickLink(page2);
    await nextTick();
    assert.equal(new URL(state.current).searchParams.get('positions_page'),'2');

    const select = {value:'21',closest(s){return s==='[data-bot-positions-exchange]'?this:null;}};
    listenersOnRegion.change({target:select});
    await nextTick();
    assert.equal(new URL(state.current).searchParams.get('position_exchange'),'21');
    assert.equal(new URL(state.current).searchParams.get('positions_page'),'1');
    const beforeBack = state.pushes.length;
    state.current='https://pslab.test/bots/token?position_view=open&positions_page=3&position_exchange=all';
    listeners.popstate();
    await nextTick();
    assert.match(markup,/Server rows for open/);
    assert.equal(state.pushes.length,beforeBack,'Back must not add a history entry');
    assert.equal(region.attributes['aria-busy'],undefined);

    console.log('PASS: AJAX history, pagination, exchange reset, back navigation, modified click and no whole-page reload');
})().catch(error=>{console.error(error);process.exitCode=1;});
