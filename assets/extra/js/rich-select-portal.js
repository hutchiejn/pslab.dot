export function richSelectPortal() {
    let portal = document.querySelector('.bot-rich-select-portal');

    if (!portal) {
        portal = document.createElement('div');
        portal.className = 'bot-ui bot-rich-select-portal';
        document.body.appendChild(portal);
    }

    return portal;
}

export function resetRichSelectMenuPlacement(state) {
    state.list.classList.remove('is-portaled', 'drop-up');
    state.list.removeAttribute('style');

    if (state.list.parentNode !== state.wrapper) {
        state.wrapper.appendChild(state.list);
    }
}

export function positionRichSelectMenu(state) {
    if (!state.wrapper.classList.contains('open')) {
        return;
    }

    const portal = richSelectPortal();
    const rect = state.button.getBoundingClientRect();
    const viewportPadding = 12;
    const gap = 6;
    const minMenuHeight = 180;
    const belowSpace = window.innerHeight - rect.bottom - viewportPadding;
    const aboveSpace = rect.top - viewportPadding;
    const openUp = belowSpace < 260 && aboveSpace > belowSpace;
    const availableSpace = Math.max(openUp ? aboveSpace : belowSpace, minMenuHeight);
    const maxHeight = Math.min(360, Math.max(minMenuHeight, availableSpace - gap));
    const width = Math.min(
        Math.max(rect.width, 260),
        window.innerWidth - (viewportPadding * 2),
    );
    const left = Math.min(
        Math.max(viewportPadding, rect.left),
        Math.max(viewportPadding, window.innerWidth - width - viewportPadding)
    );

    if (state.list.parentNode !== portal) {
        portal.appendChild(state.list);
    }

    state.list.classList.add('is-portaled');
    state.list.classList.toggle('drop-up', openUp);
    state.list.style.display = 'block';
    state.list.style.position = 'fixed';
    state.list.style.width = `${width}px`;
    state.list.style.maxHeight = `${maxHeight}px`;
    state.list.style.left = `${left}px`;

    const menuHeight = Math.min(maxHeight, state.list.scrollHeight || maxHeight);
    const top = openUp
        ? Math.max(viewportPadding, rect.top - menuHeight - gap)
        : Math.min(rect.bottom + gap, window.innerHeight - menuHeight - viewportPadding);

    state.list.style.top = `${top}px`;
}

export function positionOpenRichSelectMenus(states) {
    states.forEach(function (state) {
        positionRichSelectMenu(state);
    });
}
