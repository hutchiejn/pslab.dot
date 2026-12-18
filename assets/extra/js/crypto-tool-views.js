function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
}

export function bars(title, items) {
    const figure = element('figure', undefined, 'ct-figure');
    figure.append(element('figcaption', title));
    const max = Math.max(1e-12, ...items.map(item => Math.abs(item[1])));
    for (const [label, value, formatted] of items) {
        const line = element('div', undefined, 'ct-bar-row');
        line.append(element('span', label), element('b', formatted));
        const track = element('div', undefined, 'ct-track');
        const fill = element('span');
        fill.style.width = Math.abs(value) / max * 100 + '%';
        track.append(fill);
        line.append(track);
        figure.append(line);
    }
    return figure;
}

export function lineChart(title, values, format, first, last) {
    const figure = element('figure', undefined, 'ct-figure');
    figure.append(element('figcaption', title));
    const min = Math.min(...values), max = Math.max(...values);
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 400 90');
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', title + ', ' + first + ' to ' + last + ', range ' + format(min) + ' to ' + format(max));
    const line = document.createElementNS(svg.namespaceURI, 'polyline');
    line.setAttribute('points', values.map((v,i) => (2 + i * 396 / Math.max(1, values.length - 1)) + ',' + (max === min ? 45 : 87 - 84 * (v - min) / (max - min))).join(' '));
    line.setAttribute('vector-effect','non-scaling-stroke');
    svg.append(line);
    figure.append(element('span', 'Range: ' + format(min) + ' – ' + format(max), 'ct-scale'), svg);
    const axis = element('div', undefined, 'ct-axis');
    axis.append(element('span',first),element('span',last));
    figure.append(axis);
    return figure;
}

export function records(title, columns, rows) {
    const details = element('details',undefined,'ct-records');
    details.append(element('summary', title + ' (' + rows.length + ')'));
    const wrap = element('div',undefined,'ct-scroll');
    wrap.tabIndex = 0;
    wrap.setAttribute('role','region');
    wrap.setAttribute('aria-label',title);
    const table = element('table',undefined,'table');
    const head = table.createTHead().insertRow();
    columns.forEach(col => head.append(element('th',col)));
    const body = table.createTBody();
    for (const row of rows) {
        const tr = body.insertRow();
        row.forEach(value => tr.insertCell().textContent = value);
    }
    wrap.append(table);
    details.append(wrap);
    return details;
}

// The textarea remains the calculator's input and the lossless paste/edit mode.
export function rowEditor(textarea, columns) {
    const portfolio = columns.length > 1;
    const host = element('div',undefined,'ct-row-editor');
    const toggle = element('button','Edit as rows','btn btn-outline-secondary btn-sm');
    toggle.type = 'button';
    toggle.setAttribute('aria-expanded','false');
    const panel = element('div');
    panel.hidden = true;
    const table = element('table',undefined,'table');
    const head = table.createTHead().insertRow();
    [...columns,'Actions'].forEach(col=>head.append(element('th',col)));
    const body = table.createTBody();
    const scroll = element('div',undefined,'ct-scroll');
    scroll.append(table);
    const add = element('button',portfolio?'Add holding':'Add purchase','btn btn-outline-secondary btn-sm');
    add.type = 'button';
    function sync() {
        textarea.value = [...body.rows].map(row=>[...row.querySelectorAll('input')].map(input=>input.value).join(',')).join(portfolio?'\n':', ');
        textarea.dispatchEvent(new Event('input',{bubbles:true}));
    }
    function append(values) {
        const row = body.insertRow();
        columns.forEach((col,i)=>{
            const input = element('input',undefined,'form-control');
            input.value = values[i] ?? '';
            input.required = true;
            input.setAttribute('aria-label',col);
            if (!portfolio || i > 0) input.inputMode = 'decimal';
            input.addEventListener('input',sync);
            row.insertCell().append(input);
        });
        const remove = element('button','Remove','btn btn-link btn-sm');
        remove.type='button';
        remove.addEventListener('click',()=>{
            row.remove(); sync(); add.focus();
        });
        row.insertCell().append(remove);
        return row;
    }
    function close() {
        panel.hidden=true; textarea.hidden=false; textarea.required=true; body.replaceChildren();
        toggle.textContent='Edit as rows'; toggle.setAttribute('aria-expanded','false');
    }
    toggle.addEventListener('click',()=>{
        if (!panel.hidden) { close(); textarea.focus(); return; }
        const rows = portfolio ? textarea.value.trim().split(/\r?\n/).map(l=>l.split(',').map(v=>v.trim())) : textarea.value.trim().split(/[\s,;]+/).map(v=>[v]);
        if (portfolio && rows.some(row=>row.length>columns.length)) { textarea.setCustomValidity('Use four values per holding before switching to rows.'); textarea.reportValidity(); return; }
        rows.forEach(append);
        textarea.hidden=true; textarea.required=false; panel.hidden=false;
        toggle.textContent='Paste or edit text'; toggle.setAttribute('aria-expanded','true');
        body.querySelector('input')?.focus();
    });
    textarea.addEventListener('input',()=>textarea.setCustomValidity(''));
    add.addEventListener('click',()=>{append([]).querySelector('input').focus(); sync();});
    textarea.form.addEventListener('reset',()=>{close();textarea.setCustomValidity('');});
    panel.append(scroll,add); host.append(toggle,panel); textarea.after(host);
}
