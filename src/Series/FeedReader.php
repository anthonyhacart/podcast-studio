<?php

declare(strict_types=1);

namespace App\Series;

use App\Episode\Downloader;
use App\Episode\UnreadableSourceException;
use DateTimeImmutable;
use DateTimeInterface;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;
use Exception;

use function Symfony\Component\String\u;

/**
 * Reads the entries of an RSS or Atom feed.
 */
final readonly class FeedReader
{
    private const TYPES = '~^(text/|application/([a-z]+\+)?xml)~i';
    private const NOT_A_FEED = 'it is not an RSS or Atom feed';

    /** The root elements of RSS 2.0, Atom and RSS 1.0. */
    private const ROOTS = ['rss', 'feed', 'RDF'];

    /** Where an entry has its text: RSS, then Atom. */
    private const SUMMARIES = ['description', 'summary', 'content'];

    /** Where an entry has its date: RSS 2.0, Atom (twice), then RSS 1.0. */
    private const DATES = ['pubDate', 'published', 'updated', 'date'];

    /** Media RSS: its titles and descriptions are those of the pictures, not of the entry. */
    private const MEDIA_NAMESPACE = 'http://search.yahoo.com/mrss/';

    public function __construct(
        private Downloader $downloader,
    ) {
    }

    /**
     * @return list<FeedItem> newest first, in the order of the feed when it gives no dates
     *
     * @throws UnreadableSourceException
     */
    public function read(string $url): array
    {
        [$xml] = $this->downloader->download($url, self::TYPES, self::NOT_A_FEED);

        if ('' === $xml = trim($xml)) {
            throw new UnreadableSourceException($url, self::NOT_A_FEED);
        }

        $errors = libxml_use_internal_errors(true);
        try {
            $feed = XMLDocument::createFromString($xml, \LIBXML_NONET);
        } catch (DOMException $e) {
            throw new UnreadableSourceException($url, self::NOT_A_FEED, $e);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
        // no feed needs a doctype, and entities can make a small file a huge one
        if (null !== $feed->doctype || !\in_array($feed->documentElement?->localName, self::ROOTS, true)) {
            throw new UnreadableSourceException($url, self::NOT_A_FEED);
        }

        $items = [];
        foreach ([...$feed->getElementsByTagNameNS('*', 'item'), ...$feed->getElementsByTagNameNS('*', 'entry')] as $entry) {
            $link = $this->link($entry);
            if (preg_match('~^https?://~i', $link)) {
                $items[] = new FeedItem(
                    $this->text($entry, 'title') ?: $link,
                    $link,
                    $this->text($entry, ...self::SUMMARIES),
                    $this->date($entry),
                );
            }
        }
        // a feed is most often in order already: without all the dates, its order is the best guess
        if (!\in_array(null, array_column($items, 'publishedAt'), true)) {
            usort($items, static fn (FeedItem $a, FeedItem $b) => $b->publishedAt <=> $a->publishedAt);
        }

        return $items;
    }

    /**
     * RSS has the link as text, Atom as an attribute, with others for the comments, the enclosure.
     */
    private function link(Element $entry): string
    {
        foreach ($this->children($entry, 'link') as $link) {
            if (!$link->hasAttribute('href')) {
                return trim((string) $link->textContent);
            }
            if (\in_array($link->getAttribute('rel') ?? 'alternate', ['', 'alternate'], true)) {
                return trim((string) $link->getAttribute('href'));
            }
        }

        return '';
    }

    /**
     * The plain text of the first of these elements that has some.
     */
    private function text(Element $entry, string ...$names): string
    {
        foreach ($names as $name) {
            foreach ($this->children($entry, $name) as $element) {
                // the HTML is most often escaped, as the text of the element
                $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $element->textContent)), \ENT_QUOTES | \ENT_HTML5);
                if ('' !== $text = u($text)->collapseWhitespace()->toString()) {
                    return $text;
                }
            }
        }

        return '';
    }

    private function date(Element $entry): ?DateTimeImmutable
    {
        foreach (self::DATES as $name) {
            foreach ($this->children($entry, $name) as $element) {
                $date = trim((string) $element->textContent);
                try {
                    return DateTimeImmutable::createFromFormat(DateTimeInterface::RSS, $date) ?: new DateTimeImmutable($date);
                } catch (Exception) {
                    // a feed with its own idea of a date
                }
            }
        }

        return null;
    }

    /**
     * @return list<Element> whatever their namespace, as RSS has none and Atom has one; those of media extensions are left out
     */
    private function children(Element $entry, string $name): array
    {
        $children = [];
        foreach ($entry->childNodes as $child) {
            if ($child instanceof Element && $child->localName === $name && self::MEDIA_NAMESPACE !== $child->namespaceURI) {
                $children[] = $child;
            }
        }

        return $children;
    }
}
