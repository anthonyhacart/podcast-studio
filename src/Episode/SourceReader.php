<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\String\TruncateMode;

use function Symfony\Component\String\u;

/**
 * Reads a web page into a source, for an editor who brings links instead of notes:
 * the page's own text, not a summary of it, so nothing is made up on the way.
 */
final readonly class SourceReader
{
    /** What the writer gets from one page: about 1,500 words. */
    public const MAX_CHARACTERS = 10_000;

    public function __construct(
        private Downloader $downloader,
    ) {
    }

    public function read(string $url): Source
    {
        [$body, $type] = $this->downloader->download($url, '~^text/~', 'it is not a web page');

        [$title, $text] = str_contains($type, 'html') ? $this->page($body, $type, $url) : [null, trim($body)];
        if ('' === $text) {
            throw new UnreadableSourceException($url, 'no text was found on the page');
        }

        return new Source(
            $title ?? (string) parse_url($url, \PHP_URL_HOST),
            u($text)->truncate(self::MAX_CHARACTERS, '…', TruncateMode::WordBefore)->toString(),
            $url,
        );
    }

    /**
     * @return array{?string, string} the page's title and the text of its main content
     */
    private function page(string $html, string $type, string $url): array
    {
        $page = new Crawler(uri: $url);
        $page->addContent($html, $type);

        $title = $page->filter('title');
        $title = 0 === $title->count() || '' === $title->text() ? null : $title->text();

        // what is around the content, on most sites
        foreach ($page->filter('script, style, noscript, template, svg, nav, header, footer, aside, form') as $node) {
            $node->parentNode?->removeChild($node);
        }

        // table cells and list items have no space between them
        foreach ($page->filter('p, br, li, tr, td, th, dt, dd, div, h1, h2, h3, h4, h5, h6') as $node) {
            if (null !== $document = $node->ownerDocument) {
                $node->parentNode?->insertBefore($document->createTextNode(' '), $node->nextSibling);
            }
        }

        foreach (['main', 'article', 'body'] as $selector) {
            $content = $page->filter($selector);
            if (0 !== $content->count() && '' !== $text = $content->text()) {
                return [$title, $text];
            }
        }

        return [$title, ''];
    }
}
