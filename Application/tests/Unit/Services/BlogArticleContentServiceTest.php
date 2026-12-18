<?php

namespace Tests\Unit\Services;

use App\Services\Blog\BlogArticleContentService;
use DOMXPath;
use Masterminds\HTML5;
use PHPUnit\Framework\TestCase;

class BlogArticleContentServiceTest extends TestCase
{
    public function test_editor_fences_render_as_escaped_code_with_line_breaks(): void
    {
        $source = '<p>Example</p><p>```html<br>&lt;label&gt;<br>&nbsp; &nbsp; A &amp; B<br>&lt;/label&gt;<br>```</p>';

        $this->assertSame(
            "<p>Example</p><pre tabindex=\"0\"><code>&lt;label&gt;\n    A &amp; B\n&lt;/label&gt;</code></pre>",
            (new BlogArticleContentService())->render($source),
        );
    }

    public function test_preformatted_and_inline_code_are_preserved(): void
    {
        $source = "<p>Use <code>format()</code>.</p><pre><code>first\n    second</code></pre><p>``` incomplete</p>";

        $this->assertSame(str_replace('<pre>', '<pre tabindex="0">', $source), (new BlogArticleContentService())->render($source));
    }

    public function test_source_html_retains_table_semantics_and_other_article_elements(): void
    {
        [$xpath, $root] = $this->renderHtml(<<<'HTML'
<h4>Example</h4><table><caption>Features</caption><thead><tr><th scope="col" colspan="2">Details</th></tr></thead>
<tbody><tr><td><p>A</p></td><td><p><strong>B</strong></p></td></tr></tbody></table>
<blockquote><p>Quote</p></blockquote><ol start="3"><li><em>Item</em></li></ol>
<figure><img src="/images/example.png" alt="Example"><figcaption>Caption</figcaption></figure>
<details><summary>Read more</summary><p>Additional info</p></details>
<a href="/blog" target="_blank">Other articles</a><p style="text-align:center;color:#334455">Styled text</p>
HTML);

        $this->assertSame('Features', $xpath->evaluate('string(.//div[@class="blog-table-scroll"]/table/caption)', $root));
        $this->assertSame('0', $xpath->evaluate('string(.//div[@class="blog-table-scroll"]/@tabindex)', $root));
        $this->assertSame(1, $xpath->query('.//table/thead/tr/th[@scope="col" and @colspan="2"]', $root)->length);
        foreach (['.//h4', './/tbody/tr/td/p/strong', './/blockquote/p', './/ol[@start="3"]/li/em', './/figure/img[@alt="Example"]', './/figure/figcaption', './/details/summary', './/a[@href="/blog"]', './/p[@style="text-align: center; color: #334455"]'] as $element) {
            $this->assertSame(1, $xpath->query($element, $root)->length, $element);
        }
    }

    public function test_public_html_filters_unsupported_active_content_and_keeps_supported_video_embeds(): void
    {
        [$xpath, $root] = $this->renderHtml(<<<'HTML'
<p style="text-align: center; position: fixed">Retained text</p><script>console.info('fixture');</script>
<iframe src="https://example.test/embed/example"></iframe>
<figure class="media"><oembed url="https://www.youtube.com/watch?v=abcdefghijk"></oembed></figure>
<iframe src="https://player.vimeo.com/video/123456"></iframe>
HTML);

        $this->assertSame(0, $xpath->query('.//script | .//iframe[contains(@src, "example.test")]', $root)->length);
        $this->assertSame('text-align: center', $xpath->evaluate('string(.//p[@style]/@style)', $root));
        $this->assertSame(2, $xpath->query('.//iframe[@loading="lazy"]', $root)->length);
    }

    public function test_reading_navigation_uses_sanitized_headings_and_unique_ids(): void
    {
        $reading = (new BlogArticleContentService())->renderForReading(
            '<h2>Fees &amp; costs</h2><h2>Fees &amp; costs</h2><h3>Details</h3><script>alert(1)</script><p>Readable content.</p>'
        );
        $this->assertSame(['Fees & costs', 'Fees & costs', 'Details'], array_column($reading['sections'], 'label'));
        $ids = array_column($reading['sections'], 'id');
        $this->assertCount(3, array_unique($ids));
        foreach ($ids as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $reading['html']);
        }
        $this->assertStringNotContainsString('<script', $reading['html']);
        $this->assertSame(1, $reading['minutes']);
    }

    public function test_reading_navigation_restores_exchange_section_links_and_estimates_reading_time(): void
    {
        $reading = (new BlogArticleContentService())->renderForReading(
            '<h2>Trading and withdrawal fees</h2><p>'.str_repeat('word ', 400).'</p><h2>Using this exchange with Tradeless</h2>', true
        );
        $this->assertSame(['fees', 'tradeless'], array_column($reading['sections'], 'id'));
        $this->assertSame(3, $reading['minutes']);
        $empty = (new BlogArticleContentService())->renderForReading('<p>No headings</p>');
        $this->assertSame([], $empty['sections']);
    }

    private function renderHtml(string $source): array
    {
        $html = (new BlogArticleContentService())->render($source);
        $fragment = (new HTML5(['disable_html_ns' => true]))->loadHTMLFragment($html);
        $document = $fragment->ownerDocument;
        $root = $document->appendChild($document->createElement('main'));
        $root->appendChild($fragment);

        return [new DOMXPath($document), $root];
    }
}
