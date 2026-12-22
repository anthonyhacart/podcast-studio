<?php

declare(strict_types=1);

namespace App\Tests\Series;

use App\Episode\Downloader;
use App\Episode\UnreadableSourceException;
use App\Series\FeedItem;
use App\Series\FeedReader;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FeedReaderTest extends TestCase
{
    public function testReadsRssNewestFirst(): void
    {
        $items = $this->read(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:atom="http://www.w3.org/2005/Atom">
                <channel>
                    <title>The blog</title>
                    <link>https://example.com</link>
                    <atom:link href="https://example.com/feed.xml" rel="self"/>
                    <item>
                        <title>Older</title>
                        <link>https://example.com/older</link>
                        <pubDate>Mon, 02 Nov 2026 08:00:00 +0000</pubDate>
                    </item>
                    <item>
                        <media:title>A picture</media:title>
                        <title><![CDATA[Newer &amp; better]]></title>
                        <link> https://example.com/newer </link>
                        <description>&lt;p&gt;It is &lt;b&gt;faster&lt;/b&gt;.&lt;/p&gt;&lt;p&gt;And smaller.&lt;/p&gt;</description>
                        <pubDate>Tue, 03 Nov 2026 08:00:00 +0000</pubDate>
                    </item>
                </channel>
            </rss>
            XML);

        self::assertSame(['https://example.com/newer', 'https://example.com/older'], array_column($items, 'url'));
        self::assertSame('Newer & better', $items[0]->title);
        self::assertStringStartsWith('It is faster', $items[0]->summary);
        self::assertStringEndsWith('And smaller.', $items[0]->summary);
        self::assertStringNotContainsString('<', $items[0]->summary);
        self::assertSame('2026-11-03', $items[0]->publishedAt?->format('Y-m-d'));
    }

    public function testReadsAtom(): void
    {
        $items = $this->read(<<<'XML'
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>Releases</title>
                <entry>
                    <title>v2</title>
                    <link rel="replies" href="https://example.com/v2/comments"/>
                    <link rel="alternate" href="https://example.com/v2"/>
                    <updated>2026-11-03T08:00:00Z</updated>
                    <content type="html">&lt;ul&gt;&lt;li&gt;A fix&lt;/li&gt;&lt;/ul&gt;</content>
                </entry>
            </feed>
            XML, 'application/atom+xml; charset=utf-8');

        self::assertCount(1, $items);
        self::assertSame(['v2', 'https://example.com/v2', 'A fix'], [$items[0]->title, $items[0]->url, $items[0]->summary]);
    }

    public function testKeepsTheOrderOfAFeedWithoutAllItsDates(): void
    {
        $items = $this->read('<rss><channel><item><title>A</title><link>https://example.com/a</link></item><item><title>B</title><link>https://example.com/b</link><pubDate>Tue, 03 Nov 2026 08:00:00 +0000</pubDate></item></channel></rss>');

        self::assertSame(['A', 'B'], array_column($items, 'title'));
    }

    public function testLeavesOutWhatIsNotAWebPage(): void
    {
        self::assertSame([], $this->read('<rss><channel><item><title>A</title><link>javascript:alert(1)</link></item><item><title>B</title></item></channel></rss>'));
    }

    #[TestWith(['<html><body>Not found</body></html>'])]
    #[TestWith(['<rss><channel>'])]
    #[TestWith([''])]
    #[TestWith(['<!DOCTYPE rss [<!ENTITY a "aaaa">]><rss><channel><item><title>&a;</title><link>https://example.com/a</link></item></channel></rss>'])]
    #[TestWith(['{}', 'application/json'])]
    public function testRefusesWhatIsNotAFeed(string $body, string $type = 'text/xml'): void
    {
        $this->expectException(UnreadableSourceException::class);
        $this->expectExceptionMessage('Could not read https://example.com/feed.xml: it is not an RSS or Atom feed.');

        $this->read($body, $type);
    }

    /**
     * @return list<FeedItem>
     */
    private function read(string $body, string $type = 'application/rss+xml'): array
    {
        return (new FeedReader(new Downloader(new MockHttpClient(new MockResponse($body, ['response_headers' => ['Content-Type' => $type]])))))->read('https://example.com/feed.xml');
    }
}
