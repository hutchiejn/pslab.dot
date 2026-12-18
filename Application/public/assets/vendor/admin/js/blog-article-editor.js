(() => {
    const field = document.querySelector('[data-blog-editor]');
    if (!field) return;

    const controls = field.querySelector('[data-blog-editor-controls]');
    const source = field.querySelector('[name="content"]');
    const visual = field.querySelector('[data-blog-visual]');
    const status = field.querySelector('[data-blog-editor-status]');
    const sourceButton = controls.querySelector('[data-blog-mode="source"]');
    const visualButton = controls.querySelector('[data-blog-mode="visual"]');
    const selectButton = controls.querySelector('[data-blog-select-elements]');
    const removeButton = controls.querySelector('[data-blog-remove-element]');
    const selectionHelp = controls.querySelector('[data-blog-selection-help]');
    const selectionCount = controls.querySelector('[data-blog-selection-count]');
    const clearButton = controls.querySelector('[data-blog-clear-selection]');
    const removeLabel = controls.querySelector('[data-blog-remove-label]');
    let resetSelection = () => {};
    const help = field.querySelector('#blog-source-help');
    const preservedHtml = 'data-blog-preserved-html';
    const preservedContainer = 'data-blog-preserved-container';
    const contentContainers = new Set(['article', 'div', 'main', 'section']);
    const previewTags = new Set([
        'abbr', 'article', 'b', 'blockquote', 'br', 'caption', 'code', 'dd', 'div', 'dl', 'dt',
        'em', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'kbd',
        'li', 'main', 'mark', 'ol', 'p', 'pre', 's', 'section', 'small', 'span', 'strong',
        'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ]);
    const omittedPreviewTags = new Set(['iframe', 'object', 'script', 'style', 'template']);
    const table = `
<table>
    <thead><tr><th scope="col">Column 1</th><th scope="col">Column 2</th></tr></thead>
    <tbody><tr><td>Cell 1</td><td>Cell 2</td></tr></tbody>
</table>
`;

    function showSource() {
        resetSelection();
        visual.hidden = true;
        selectButton.hidden = true;
        removeButton.hidden = true;
        selectionHelp.hidden = true;
        source.hidden = false;
        help.hidden = false;
        status.hidden = true;
        sourceButton.setAttribute('aria-pressed', 'true');
        sourceButton.classList.add('active');
        visualButton.setAttribute('aria-pressed', 'false');
        visualButton.classList.remove('active');
        source.focus();
    }

    controls.hidden = false;
    visualButton.disabled = true;
    sourceButton.addEventListener('click', showSource);
    controls.querySelector('[data-blog-insert-table]').addEventListener('click', () => {
        const offset = source.hidden ? source.value.length : source.selectionEnd;
        source.setRangeText(table, offset, offset, 'end');
        showSource();
    });

    if (!window.ClassicEditor) return;

    function parseHtml(html) {
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        return fragment;
    }

    function appendPreview(parent, source) {
        for (const node of source.childNodes) {
            if (node.nodeType === Node.TEXT_NODE) {
                parent.append(node.textContent);
                continue;
            }

            const tag = node.localName;
            if (!tag || omittedPreviewTags.has(tag)) continue;
            if (tag === 'img') {
                parent.append(node.getAttribute('alt') || 'Image');
                continue;
            }
            if (!previewTags.has(tag)) {
                appendPreview(parent, node);
                continue;
            }

            // Rebuild the preview with inert elements and no authored URLs or styling.
            const element = document.createElement(tag);
            if (tag === 'table') element.className = 'table table-sm table-bordered mb-0';
            if (tag === 'th' || tag === 'td') {
                for (const attribute of ['colspan', 'rowspan', 'scope']) {
                    if (node.hasAttribute(attribute)) element.setAttribute(attribute, node.getAttribute(attribute));
                }
            }
            appendPreview(element, node);
            parent.append(element);
        }
    }

    function PreservedHtmlPlugin(editor) {
        editor.model.schema.register('blogHtmlBlock', {
            inheritAllFrom: '$blockObject',
            allowAttributes: ['html'],
        });
        editor.conversion.for('upcast').elementToElement({
            view: { name: 'div', attributes: [preservedHtml] },
            model: (element, { writer }) => writer.createElement('blogHtmlBlock', {
                html: element.getAttribute(preservedHtml),
            }),
        });
        editor.conversion.for('dataDowncast').elementToElement({
            model: 'blogHtmlBlock',
            view: (element, { writer }) => writer.createRawElement('div', {
                [preservedHtml]: element.getAttribute('html'),
            }),
        });
        editor.conversion.for('editingDowncast').elementToElement({
            model: 'blogHtmlBlock',
            view: (element, { writer }) => {
                const fragment = parseHtml(element.getAttribute('html')).content;
                const tag = fragment.firstElementChild?.localName;
                const label = tag === 'table' ? 'Table' : tag === 'pre' ? 'Code block' : '';
                return writer.createRawElement('div', {
                    class: label ? 'border rounded px-3 py-2 my-2 mw-100 overflow-auto' : 'mw-100 overflow-auto',
                    contenteditable: 'false',
                    tabindex: '0',
                    title: 'Edit this content in Source',
                }, domElement => {
                    domElement.replaceChildren();
                    if (label) {
                        const hint = document.createElement('div');
                        hint.className = 'small text-muted mb-2';
                        hint.textContent = `${label} · Edit in Source`;
                        domElement.append(hint);
                    }
                    appendPreview(domElement, fragment);
                    domElement.onfocus = domElement.onclick = () => {
                        if (editor.isReadOnly) return;
                        editor.model.change(modelWriter => modelWriter.setSelection(element, 'on'));
                    };
                });
            },
        });

        editor.model.schema.register('blogHtmlContainer', {
            allowWhere: '$block',
            allowContentOf: '$root',
            allowAttributes: ['html'],
        });
        editor.conversion.for('upcast').elementToElement({
            view: { name: 'div', attributes: [preservedContainer] },
            model: (element, { writer }) => writer.createElement('blogHtmlContainer', {
                html: element.getAttribute(preservedContainer),
            }),
        });
        editor.conversion.for('dataDowncast').elementToElement({
            model: 'blogHtmlContainer',
            view: (element, { writer }) => writer.createContainerElement('div', {
                [preservedContainer]: element.getAttribute('html'),
            }),
        });
        editor.conversion.for('editingDowncast').elementToElement({
            model: 'blogHtmlContainer',
            view: 'div',
        });
    }

    function comparableHtml(fragment) {
        if (!fragment.content.querySelector('ol, ul')) return fragment.innerHTML;

        const comparable = fragment.cloneNode(true);
        for (const list of comparable.content.querySelectorAll('ol, ul')) {
            for (const node of [...list.childNodes]) {
                if (node.nodeType === Node.TEXT_NODE && !node.textContent.trim()) node.remove();
            }
        }
        return comparable.innerHTML;
    }

    function prepareVisualNodes(parent, editor) {
        for (const node of [...parent.childNodes]) {
            if (node.nodeType === Node.TEXT_NODE && !node.textContent.trim()) {
                node.remove();
                continue;
            }

            const block = document.createElement('template');
            block.content.append(node.cloneNode(true));
            const converted = editor.data.stringify(editor.data.parse(block.innerHTML));
            if (comparableHtml(block) === comparableHtml(parseHtml(converted))) continue;

            const placeholder = document.createElement('div');
            if (contentContainers.has(node.localName) && node.children.length > 0 &&
                [...node.childNodes].every(child => child.nodeType !== Node.TEXT_NODE || !child.textContent.trim())) {
                block.content.replaceChildren(node.cloneNode(false));
                placeholder.setAttribute(preservedContainer, block.innerHTML);
                prepareVisualNodes(node, editor);
                placeholder.append(...node.childNodes);
            } else {
                // ponytail: retain unsupported markup verbatim until the editor supports editing it.
                placeholder.setAttribute(preservedHtml, block.innerHTML);
            }
            node.replaceWith(placeholder);
        }
    }

    function restorePreservedHtml(html) {
        if (!html.includes(preservedHtml) && !html.includes(preservedContainer)) return html;

        const fragment = parseHtml(html);
        for (const placeholder of fragment.content.querySelectorAll(`div[${preservedHtml}]`)) {
            placeholder.replaceWith(parseHtml(placeholder.getAttribute(preservedHtml)).content);
        }
        for (const placeholder of fragment.content.querySelectorAll(`div[${preservedContainer}]`)) {
            const wrapper = parseHtml(placeholder.getAttribute(preservedContainer)).content.firstElementChild;
            wrapper.append(...placeholder.childNodes);
            placeholder.replaceWith(wrapper);
        }
        return fragment.innerHTML;
    }

    function UploadAdapterPlugin(editor) {
        editor.plugins.get('FileRepository').createUploadAdapter = loader => new UploadAdapter(loader);
    }

    window.ClassicEditor.create(visual.firstElementChild, {
        extraPlugins: [UploadAdapterPlugin, PreservedHtmlPlugin],
        toolbar: {
            items: [...window.ClassicEditor.defaultConfig.toolbar.items, '|', 'undo'],
            removeItems: ['sourceEditing'],
        },
        mediaEmbed: { previewsInData: true },
    }).then(editor => {
        const model = editor.model;
        const selection = model.document.selection;
        const { view, mapper } = editor.editing;
        const editable = editor.ui.getEditableElement();
        const picked = new Set();
        let selecting = false;

        function selectionBlocks() {
            const object = selection.getSelectedElement();
            if (object && model.schema.isObject(object)) return [object];

            return [...selection.getSelectedBlocks()].filter(block => !selection.isCollapsed || !block.isEmpty);
        }

        function selectedElements() {
            if (!selecting) return selectionBlocks();

            return [...picked].filter(element => !element.getAncestors().some(ancestor => picked.has(ancestor)));
        }

        function updateRemoveButton() {
            const count = selectedElements().length;
            removeButton.disabled = editor.isReadOnly || !count;
            removeLabel.textContent = count > 1 ? `Remove ${count} elements` : 'Remove element';
            selectionCount.textContent = `${count} ${count === 1 ? 'element' : 'elements'} selected`;
            clearButton.disabled = !selecting || !count;
        }

        function highlight(element, selected) {
            const viewElement = mapper.toViewElement(element);
            if (!viewElement) return;

            view.change(writer => {
                if (selected) writer.addClass('blog-element-selected', viewElement);
                else writer.removeClass('blog-element-selected', viewElement);
            });
        }

        function setSelecting(active) {
            for (const element of picked) highlight(element, false);
            picked.clear();
            selecting = active;
            selectButton.setAttribute('aria-pressed', String(active));
            selectButton.classList.toggle('active', active);
            selectionHelp.hidden = !active;
            updateRemoveButton();
        }

        resetSelection = () => setSelecting(false);
        clearButton.addEventListener('click', () => {
            if (!selecting) return;
            setSelecting(true);
            selectButton.focus();
        });

        function toggleElement(element) {
            const selected = !picked.delete(element);
            if (selected) picked.add(element);
            highlight(element, selected);
            updateRemoveButton();
        }

        selectButton.addEventListener('click', () => {
            if (editor.isReadOnly) return;
            setSelecting(!selecting);
            if (selecting) view.focus();
        });

        editable.addEventListener('click', event => {
            if (!selecting) return;

            event.preventDefault();
            event.stopPropagation();
            for (let target = event.target; target instanceof Element && target !== editable; target = target.parentElement) {
                const viewElement = view.domConverter.mapDomToView(target);
                const element = viewElement && mapper.toModelElement(viewElement);
                if (!element || (!model.schema.isBlock(element) && !model.schema.isObject(element))) continue;

                toggleElement(element);
                break;
            }
        }, true);

        editable.addEventListener('keydown', event => {
            if (!selecting || event.key !== ' ' || event.ctrlKey || event.metaKey) return;

            event.preventDefault();
            event.stopPropagation();
            const [element] = selectionBlocks();
            if (element && !event.repeat) toggleElement(element);
        }, true);

        removeButton.addEventListener('click', () => {
            const elements = selectedElements();
            if (visual.hidden || editor.isReadOnly || !elements.length) return;

            setSelecting(false);
            model.change(writer => {
                writer.setSelection(writer.createPositionBefore(elements[0]));
                for (const element of elements) writer.remove(element);
            });
            view.focus();
        });
        selection.on('change:range', updateRemoveButton);
        editor.on('change:isReadOnly', () => {
            selectButton.disabled = editor.isReadOnly;
            setSelecting(false);
        });

        function showVisual(interactive = false) {
            if (source.hidden) return;
            setSelecting(false);
            const prepared = parseHtml(source.value);
            prepareVisualNodes(prepared.content, editor);
            editor.setData(prepared.innerHTML);
            const visualData = editor.getData();
            if (comparableHtml(prepared) !== comparableHtml(parseHtml(visualData))) {
                status.textContent = 'Use Source to edit this article and keep its HTML formatting.';
                status.hidden = false;
                return;
            }

            source.hidden = true;
            help.hidden = true;
            visual.hidden = false;
            selectButton.hidden = false;
            removeButton.hidden = false;
            updateRemoveButton();
            status.textContent = 'Tables, code blocks, and unsupported formatting are shown as previews. Edit them in Source.';
            status.hidden = !visualData.includes(preservedHtml);
            visualButton.setAttribute('aria-pressed', 'true');
            visualButton.classList.add('active');
            sourceButton.setAttribute('aria-pressed', 'false');
            sourceButton.classList.remove('active');
            if (interactive) view.focus();
        }

        editor.model.document.on('change:data', () => {
            if (selecting) setSelecting(false);
            else updateRemoveButton();
            if (source.hidden) source.value = restorePreservedHtml(editor.getData());
        });
        visualButton.disabled = false;
        visualButton.addEventListener('click', () => showVisual(true));
        showVisual();
    }).catch(() => {
        status.textContent = 'Visual editor is unavailable. You can edit and save in Source.';
        status.hidden = false;
    });
})();
