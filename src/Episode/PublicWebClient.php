<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The HTTP client that reads the pages given as sources. Their URLs are typed in a
 * form: it never calls the private network, and gives up on a slow page.
 */
final class PublicWebClient implements HttpClientInterface
{
    use DecoratorTrait {
        DecoratorTrait::__construct as private decorate;
    }

    /** Without any data from the site. */
    private const IDLE_SECONDS = 10;
    private const MAX_SECONDS = 20;
    private const MAX_REDIRECTS = 5;

    public function __construct(HttpClientInterface $client)
    {
        $this->decorate(new NoPrivateNetworkHttpClient($client->withOptions([
            'timeout' => self::IDLE_SECONDS,
            'max_duration' => self::MAX_SECONDS,
            'max_redirects' => self::MAX_REDIRECTS,
            'headers' => [
                'Accept' => 'text/html, text/plain',
                'User-Agent' => 'PodcastStudio (+https://github.com/anthonyhacart/podcast-studio)',
            ],
        ])));
    }
}
