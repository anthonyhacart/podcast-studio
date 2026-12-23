<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Gets a public page or a feed, up to a size: what is after it is left out.
 */
final readonly class Downloader
{
    private const MAX_BYTES = 2_000_000;

    public function __construct(
        #[Autowire(service: PublicWebClient::class)] private HttpClientInterface $client,
    ) {
    }

    /**
     * @param string $types   a pattern of the content types to accept
     * @param string $refusal what to say of the others
     *
     * @return array{string, string} the body and its content type
     *
     * @throws UnreadableSourceException
     */
    public function download(string $url, string $types, string $refusal): array
    {
        try {
            $response = $this->client->request('GET', $url);
            $type = $response->getHeaders()['content-type'][0] ?? 'text/html';
            if (!preg_match($types, $type)) {
                $response->cancel();

                throw new UnreadableSourceException($url, $refusal);
            }
            $body = '';
            foreach ($this->client->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();
                    break;
                }
            }
        } catch (HttpExceptionInterface $e) {
            throw new UnreadableSourceException($url, \sprintf('the site answered with an error %d', $e->getResponse()->getStatusCode()), $e);
        } catch (ExceptionInterface $e) {
            throw new UnreadableSourceException($url, 'the site could not be reached', $e);
        }

        return [$body, $type];
    }
}
