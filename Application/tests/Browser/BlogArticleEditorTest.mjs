import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const view = await readFile(new URL('../../resources/views/admin/blog/articles/partials/content-editor.blade.php', import.meta.url), 'utf8');
const asset = path => fileURLToPath(new URL(`../../public/assets/vendor/${path}`, import.meta.url));
const table = '<table><thead><tr><th scope="col">Name</th></tr></thead><tbody><tr><td><ul>\n  <li>Example</li>\n</ul></td></tr></tbody></table>';
const code = '<pre><code class="language-text">first\n    second\n</code></pre>';
const section = '<section class="copied-content"><div class="inner"><h2 id="details">Imported details</h2><p>Text inside the imported section.</p></div></section>';
const list = '<ul>\n  <li>First item</li>\n  <li>Second item</li>\n</ul>';
const article = `<p>Introduction</p>\n${section}\n${list}\n${table}\n${code}\n<p>Conclusion</p>`;
const browser = await chromium.launch({ channel: 'chrome', headless: true });

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(7000);
    await page.setContent(`<form>${view.split('@push')[0].replace(/{{.*?}}/g, '')}</form>`);
    const source = page.locator('textarea[name="content"]');
    await source.fill(article);
    for (const path of [
        'libs/ckeditor/ckeditor.js',
        'libs/ckeditor/plugins/uploadAdapterPlugin.js',
        'admin/js/blog-article-editor.js',
    ]) {
        await page.addScriptTag({ path: asset(path) });
    }

    const visual = page.locator('.ck-editor__editable');
    await visual.waitFor({ state: 'visible', timeout: 5000 });
    const selectionCount = page.locator('[data-blog-selection-count]');
    const clear = page.getByRole('button', { name: 'Clear selection', exact: true });
    assert.equal(await clear.isVisible(), false);
    assert.equal(await page.getByRole('button', { name: 'Visual', exact: true }).getAttribute('aria-pressed'), 'true');
    assert.equal(await source.inputValue(), article);
    assert.ok(await visual.getByRole('heading', { name: 'Imported details' }).isVisible());
    assert.ok(await visual.getByText('Text inside the imported section.').isVisible());
    const listItem = visual.getByRole('listitem').filter({ hasText: 'First item' });
    assert.ok(await listItem.evaluate(item => item.isContentEditable));
    assert.ok(await visual.getByRole('table').getByText('Example').isVisible());
    assert.equal(await visual.locator('pre code').textContent(), 'first\n    second\n');
    assert.equal(await visual.locator('#details, .copied-content, .inner').count(), 0);

    await visual.locator('p').first().click();
    await page.keyboard.press('Home');
    await page.keyboard.insertText('Updated ');
    await visual.getByText('Text inside the imported section.').click();
    await page.keyboard.press('Home');
    await page.keyboard.insertText('Updated ');
    const submitted = await page.locator('form').evaluate(form => new FormData(form).get('content'));
    assert.match(submitted, /<p>Updated Introduction<\/p>/);
    assert.ok(submitted.includes(section.replace('<p>Text inside', '<p>Updated Text inside')));
    assert.ok(submitted.includes(table));
    assert.ok(submitted.includes(code));

    await page.getByRole('button', { name: 'Source', exact: true }).click();
    assert.equal(await source.inputValue(), submitted);
    await page.getByRole('button', { name: 'Visual', exact: true }).click();
    assert.ok(await visual.isVisible());
    assert.equal(await source.inputValue(), submitted);

    const remove = page.getByRole('button', { name: 'Remove element', exact: true });
    const undo = page.getByRole('button', { name: /^Undo\b/ });
    const importedParagraph = visual.getByText('Updated Text inside the imported section.');
    await importedParagraph.click();
    await remove.click();
    assert.equal(await importedParagraph.count(), 0);
    const afterParagraph = await source.inputValue();
    assert.ok(afterParagraph.includes('<section class="copied-content"><div class="inner"><h2 id="details">Imported details</h2></div></section>'));
    assert.ok(afterParagraph.includes(table) && afterParagraph.includes(code));
    await undo.click();
    assert.equal(await source.inputValue(), submitted);

    await visual.getByRole('table').getByText('Example').click();
    await remove.click();
    assert.equal(await visual.getByRole('table').count(), 0);
    assert.equal(await source.inputValue(), submitted.replace(table, ''));
    await undo.click();
    assert.equal(await source.inputValue(), submitted);

    await visual.locator('[contenteditable="false"]').filter({ has: page.locator('pre') }).focus();
    await remove.click();
    assert.equal(await visual.locator('pre').count(), 0);
    assert.equal(await source.inputValue(), submitted.replace(code, ''));
    await undo.click();
    assert.equal(await source.inputValue(), submitted);

    const selectElements = page.getByRole('button', { name: 'Select elements', exact: true });
    await selectElements.click();
    assert.equal(await selectElements.getAttribute('aria-pressed'), 'true');
    assert.equal(await remove.isEnabled(), false);
    assert.equal(await selectionCount.textContent(), '0 elements selected');
    assert.equal(await clear.isEnabled(), false);
    await importedParagraph.click();
    assert.equal(await selectionCount.textContent(), '1 element selected');
    await clear.click();
    assert.equal(await selectionCount.textContent(), '0 elements selected');
    assert.equal(await visual.locator('.blog-element-selected').count(), 0);
    assert.equal(await selectElements.getAttribute('aria-pressed'), 'true');
    assert.equal(await source.inputValue(), submitted);
    await importedParagraph.click();
    await visual.getByRole('table').getByText('Example').click();
    await listItem.click();
    await listItem.click();
    await visual.locator('[contenteditable="false"]').filter({ has: page.locator('pre') }).focus();
    await page.keyboard.press('Space');
    assert.equal(await visual.locator('.blog-element-selected').count(), 3);
    assert.equal(await selectionCount.textContent(), '3 elements selected');
    assert.equal(await source.inputValue(), submitted);
    await page.getByRole('button', { name: 'Remove 3 elements', exact: true }).click();
    assert.equal(await importedParagraph.count(), 0);
    assert.equal(await visual.getByRole('table').count(), 0);
    assert.equal(await visual.locator('pre').count(), 0);
    assert.ok(await listItem.isVisible());
    assert.equal(await source.inputValue(), submitted.replace('<p>Updated Text inside the imported section.</p>', '').replace(table, '').replace(code, ''));
    await undo.click();
    assert.equal(await source.inputValue(), submitted);
    assert.equal(await visual.locator('.blog-element-selected').count(), 0);

    await selectElements.click();
    await importedParagraph.click();
    await page.getByRole('button', { name: 'Source', exact: true }).click();
    assert.equal(await selectElements.isVisible(), false);
    assert.equal(await clear.isVisible(), false);
    assert.equal(await page.locator('[data-blog-select-elements]').getAttribute('aria-pressed'), 'false');
    assert.equal(await source.inputValue(), submitted);
    await page.getByRole('button', { name: 'Visual', exact: true }).click();
    assert.equal(await selectElements.getAttribute('aria-pressed'), 'false');
    assert.equal(await visual.locator('.blog-element-selected').count(), 0);

    await listItem.click();
    await page.keyboard.press('Home');
    await page.keyboard.press('Shift+ArrowDown');
    await page.keyboard.press('Shift+End');
    await page.getByRole('button', { name: 'Remove 2 elements', exact: true }).click();
    assert.equal(await visual.getByText('Second item').count(), 0);
    assert.equal(await source.inputValue(), submitted.replace('<ul><li>First item</li><li>Second item</li></ul>', ''));
    await undo.click();
    assert.equal(await source.inputValue(), submitted);

    await listItem.click();
    await remove.click();
    assert.equal(await listItem.count(), 0);
    assert.ok(await visual.getByText('Second item').isVisible());
    await page.getByRole('button', { name: 'Source', exact: true }).click();
    assert.equal(await remove.isVisible(), false);
    const finalHtml = await page.locator('form').evaluate(form => new FormData(form).get('content'));
    assert.equal(finalHtml, submitted.replace('<li>First item</li>', ''));
    console.log('Blog article editor supports batch and single removal, undo, and Source round-trips.');
} finally {
    await browser.close();
}
