const filter = document.querySelector('#tool-filters');
const search = document.querySelector('#tool-search');
const category = document.querySelector('#tool-category');
const empty = document.querySelector('#tool-empty');
const chips = [...filter.querySelectorAll('[data-category]')];
function update() {
    let count = 0;
    for (const group of document.querySelectorAll('.ct-group')) {
        let matches = 0;
        for (const card of group.querySelectorAll('.ct-card')) {
            card.hidden = Boolean(category.value && group.id !== category.value)
                || !card.textContent.toLowerCase().includes(search.value.trim().toLowerCase());
            if (!card.hidden) matches++;
        }
        group.hidden = !matches;
        const groupCount = group.querySelector('.ct-group-count');
        if (groupCount) groupCount.textContent = matches + (matches === 1 ? ' tool' : ' tools');
        count += matches;
    }
    for (const chip of chips) {
        chip.setAttribute('aria-pressed', String(chip.dataset.category === category.value));
    }
    empty.hidden = count !== 0;
    document.querySelector('#tool-count').textContent = count + (count === 1 ? ' tool' : ' tools');
}
filter.hidden = false;
filter.addEventListener('input', update);
category.addEventListener('change', update);
for (const chip of chips) {
    chip.addEventListener('click', () => {
        category.value = chip.dataset.category;
        update();
    });
}
empty.querySelector('button').addEventListener('click', () => {
    search.value = category.value = '';
    update();
    search.focus();
});
update();
