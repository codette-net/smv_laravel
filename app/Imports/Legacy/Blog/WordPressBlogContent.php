<?php

namespace App\Imports\Legacy\Blog;

use App\Support\Content\LimitedRichText;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class WordPressBlogContent
{
    public function __construct(private readonly LimitedRichText $richText) {}

    /** @param array<string, string> $slugMap */
    public function normalize(string $html, array $slugMap): string
    {
        // WordPress stores mixed bare paragraphs, Gutenberg comments and editor HTML.
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $html = preg_replace(['/<h1\b/i', '/<\/h1\s*>/i'], ['<h2', '</h2>'], $html) ?? $html;
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        foreach ($document->getElementsByTagName('a') as $link) {
            $parts = parse_url($link->getAttribute('href'));
            if ($parts === false || isset($parts['user']) || isset($parts['pass'])
                || (isset($parts['host']) && ! in_array(strtolower($parts['host']), ['salesenmarketingvacatures.nl', 'www.salesenmarketingvacatures.nl'], true))
                || (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true))) {
                continue;
            }
            $slug = trim($parts['path'] ?? '', '/');
            if (isset($slugMap[$slug])) {
                $link->setAttribute('href', '/blog/'.$slugMap[$slug].(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''));
            }
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $content = $this->richText->sanitize($body === null ? '' : $this->blocks($body));
        if (mb_strlen($this->richText->plainText($content)) < 100) {
            throw new InvalidArgumentException('De blog bevat onvoldoende leesbare tekst na HTML-normalisatie.');
        }

        return $content;
    }

    public function excerpt(string $excerpt, string $content): string
    {
        return Str::limit($this->richText->plainText($excerpt !== '' ? $excerpt : $content), 300);
    }

    private function blocks(DOMNode $parent): string
    {
        $output = '';
        $inline = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText || ($node instanceof DOMElement && in_array(strtolower($node->tagName), ['a', 'span', 'strong', 'b', 'em', 'i', 'br', 'img'], true))) {
                $inline .= $node->ownerDocument->saveHTML($node);
            } elseif ($node instanceof DOMElement) {
                $output .= $this->paragraphs($inline);
                $inline = '';
                $output .= strtolower($node->tagName) === 'div'
                    ? $this->blocks($node)
                    : $node->ownerDocument->saveHTML($node);
            }
        }

        return $output.$this->paragraphs($inline);
    }

    private function paragraphs(string $html): string
    {
        $output = '';
        foreach (preg_split('/\n\s*\n/', $html) ?: [] as $paragraph) {
            if (Str::squish(html_entity_decode(strip_tags($paragraph), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '') {
                $output .= '<p>'.trim($paragraph).'</p>';
            }
        }

        return $output;
    }
}
