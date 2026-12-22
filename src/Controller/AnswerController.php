<?php

declare(strict_types=1);

namespace App\Controller;

use App\Episode\EpisodeRepository;
use App\Episode\Line;
use App\Episode\NoAnswerException;
use App\Episode\Responder;
use App\Episode\VoicelessHostException;
use App\Mailbox\Interruption;
use App\Mailbox\Transcriber;
use App\Show\Show;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * A listener stops an episode to ask the hosts a question, and hears their answer at once.
 * Neither is kept. Each answer spends the API keys: they are limited per listener.
 */
final class AnswerController extends AbstractController
{
    public function __construct(
        private readonly EpisodeRepository $episodes,
        private readonly Transcriber $transcriber,
        private readonly Responder $responder,
        private readonly Show $show,
        #[Target('answers.limiter')] private readonly RateLimiterFactoryInterface $limiter,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/episodes/{id}/answers', name: 'app_episode_answer', requirements: ['id' => EpisodeRepository::ID], methods: ['POST'], format: 'json')]
    public function answer(
        string $id,
        Request $request,
        // what browsers record: webm (Chrome, Firefox) or mp4 (Safari), sometimes detected as video
        #[MapUploadedFile([new Assert\File(maxSize: '10M', mimeTypes: ['audio/*', 'video/webm', 'video/mp4'])])]
        UploadedFile $audio,
        #[MapRequestPayload] Interruption $interruption = new Interruption(),
    ): JsonResponse {
        if (!$this->episodes->isPublished($id)) {
            throw $this->createNotFoundException(\sprintf('Episode "%s" is not published.', $id));
        }
        if (!$this->isCsrfTokenValid('submit', $interruption->token)) {
            return $this->error('Reload the page and try again.', Response::HTTP_FORBIDDEN);
        }

        $limit = $this->limiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            $wait = max(1, $limit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp());

            return $this->error(\sprintf('The hosts have answered you a lot already. Ask again in %d min.', (int) ceil($wait / 60)), Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $wait]);
        }

        try {
            if ('' === $question = $this->transcriber->transcribe($audio->getPathname())) {
                return $this->error('The hosts heard nothing. Is your microphone on?', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $reply = $this->responder->answer($id, $question, $interruption->at);
        } catch (NoAnswerException $e) {
            $this->logger->warning('No answer to a listener of episode {id}.', ['id' => $id, 'exception' => $e]);

            return $this->error('The hosts did not find their words. Ask it another way?', Response::HTTP_BAD_GATEWAY);
        } catch (AgentException|PlatformException|TransportExceptionInterface|VoicelessHostException|InvalidArgumentException $e) {
            $this->logger->error('The hosts of episode {id} cannot answer.', ['id' => $id, 'exception' => $e]);

            return $this->error('The hosts are not available right now. Try again in a moment.', Response::HTTP_BAD_GATEWAY);
        }

        return $this->json([
            'question' => $question,
            'lines' => array_map(fn (Line $line) => ['host' => $this->show->hosts[$line->host]->name ?? $line->host, 'text' => $line->text], $reply->lines),
            'audio' => 'data:audio/mpeg;base64,'.base64_encode($reply->mp3),
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function error(string $message, int $status, array $headers = []): JsonResponse
    {
        return $this->json(['error' => $message], $status, $headers);
    }
}
