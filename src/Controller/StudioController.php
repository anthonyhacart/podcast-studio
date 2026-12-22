<?php

declare(strict_types=1);

namespace App\Controller;

use App\Episode\AlreadyPublishedException;
use App\Episode\Brief;
use App\Episode\Briefing;
use App\Episode\BusyEpisodeException;
use App\Episode\Draft;
use App\Episode\EpisodeRepository;
use App\Episode\InvalidLineException;
use App\Episode\InvalidScriptException;
use App\Episode\LineEdit;
use App\Episode\NewEpisode;
use App\Episode\NothingFoundException;
use App\Episode\Researcher;
use App\Episode\Revision;
use App\Episode\Script;
use App\Episode\StaleLineException;
use App\Episode\Studio;
use App\Episode\UnreadableSourceException;
use App\Episode\UnspeakableLineException;
use App\Episode\VoicelessHostException;
use App\Form\DiscardType;
use App\Form\LineEditType;
use App\Form\ListenType;
use App\Form\NewEpisodeType;
use App\Form\PublishType;
use App\Form\RevisionType;
use App\Show\Show;
use InvalidArgumentException;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The control room in the browser, for an editor without an MCP client: the same
 * draft, review and publish steps as the MCP tools, with links read as sources, given
 * by the editor or found by the "researcher" agent.
 */
#[Route('/studio', name: 'app_studio_')]
final class StudioController extends AbstractController
{
    private const UNAVAILABLE = 'The hosts are not available right now. Try again in a moment.';

    public function __construct(
        private readonly Studio $studio,
        private readonly EpisodeRepository $episodes,
        private readonly Briefing $briefing,
        private readonly Researcher $researcher,
        private readonly Show $show,
        private readonly FormFactoryInterface $forms,
    ) {
    }

    #[Route('', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        // the hosts search for their sources unless the editor unticks it
        $episode = new NewEpisode(search: $this->researcher->isAvailable(), hosts: $this->show->cast);
        $form = $this->createForm(NewEpisodeType::class, $episode)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                [$id] = $this->studio->draft($this->briefing->brief($episode));

                return $this->redirectToRoute('app_studio_review', ['id' => $id], Response::HTTP_SEE_OTHER);
            } catch (UnreadableSourceException $e) {
                $form->get('links')->addError(new FormError($e->getMessage()));
            } catch (NothingFoundException|InvalidScriptException $e) {
                $form->addError(new FormError($e->getMessage()));
            } catch (AgentException|PlatformException) {
                $form->addError(new FormError(self::UNAVAILABLE));
            }
        }

        return $this->render('studio/new.html.twig', ['show' => $this->show, 'form' => $form, 'drafts' => $this->drafts()]);
    }

    #[Route('/{id}', name: 'review', requirements: ['id' => EpisodeRepository::ID], methods: ['GET', 'POST'])]
    public function review(string $id, Request $request): Response
    {
        [$brief, $script] = $this->draft($id);
        if ($this->episodes->isPublished($id)) {
            return $this->redirectToRoute('app_home');
        }

        $form = $this->createForm(RevisionType::class, $revision = new Revision())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->studio->revise($id, $revision->instructions);

                return $this->redirectToRoute('app_studio_review', ['id' => $id], Response::HTTP_SEE_OTHER);
            } catch (BusyEpisodeException|AlreadyPublishedException|InvalidScriptException $e) {
                $form->addError(new FormError($e->getMessage()));
            } catch (AgentException|PlatformException) {
                $form->addError(new FormError(self::UNAVAILABLE));
            }
        }

        return $this->render('studio/review.html.twig', ['id' => $id, 'show' => $this->show, 'brief' => $brief, 'script' => $script, 'form' => $form, 'publish' => $this->publishForm($id), 'listen' => $this->createForm(ListenType::class)]);
    }

    #[Route('/{id}/publish', name: 'publish', requirements: ['id' => EpisodeRepository::ID], methods: ['POST'])]
    public function publish(string $id, Request $request): Response
    {
        $this->draft($id);
        if ($this->episodes->isPublished($id)) {
            return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
        }

        $form = $this->publishForm($id)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'The episode was not recorded, try again.');

            return $this->redirectToRoute('app_studio_review', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        try {
            $episode = $this->studio->publish($id);
        } catch (AlreadyPublishedException|BusyEpisodeException|UnspeakableLineException|VoicelessHostException|InvalidScriptException|AgentException|PlatformException $e) {
            // the studio's own refusals say what to do; an outage of the API does not
            $this->addFlash('danger', $e instanceof AgentException || $e instanceof PlatformException ? self::UNAVAILABLE : $e->getMessage());

            return $this->redirectToRoute('app_studio_review', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $this->addFlash('success', \sprintf('"%s" is published.', $episode->title).(null === $episode->rephrased ? '' : " {$episode->rephrased}."));

        return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * The form to change a line, in place of the line on the review page (a Turbo frame).
     */
    #[Route('/{id}/lines/{number}', name: 'line', requirements: ['id' => EpisodeRepository::ID, 'number' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function line(string $id, int $number, Request $request): Response
    {
        [$brief, $script] = $this->draft($id);
        if ($this->episodes->isPublished($id)) {
            return $this->redirectToRoute('app_home');
        }
        try {
            $line = $script->line($number);
        } catch (InvalidArgumentException $e) {
            throw $this->createNotFoundException($e->getMessage(), $e);
        }

        $host = $this->show->hosts[$line->host] ?? null;
        $form = $this->createForm(LineEditType::class, $edit = new LineEdit($line->text, $line->emotion, $line->text), [
            'host' => $host->name ?? $line->host,
            // the line keeps its emotion, even one the voice engine in use does not have
            'emotions' => array_values(array_unique([...array_keys($host->voices ?? []), $line->emotion])),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->studio->editLine($id, $number, $edit->current, $edit->text, $edit->emotion);

                return $this->redirectToRoute('app_studio_review', ['id' => $id, 'line' => $number], Response::HTTP_SEE_OTHER);
            } catch (InvalidLineException $e) {
                foreach ($e->problems as $problem) {
                    $form->addError(new FormError($problem));
                }
            } catch (StaleLineException|BusyEpisodeException|AlreadyPublishedException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('studio/line.html.twig', ['id' => $id, 'number' => $number, 'show' => $this->show, 'brief' => $brief, 'script' => $script, 'line' => $line, 'form' => $form]);
    }

    /**
     * A POST, though it only answers audio: a line heard for the first time spends the voices.
     */
    #[Route('/{id}/lines/{number}/listen', name: 'listen', requirements: ['id' => EpisodeRepository::ID, 'number' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function listen(string $id, int $number, Request $request): Response
    {
        $form = $this->createForm(ListenType::class)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return new JsonResponse(['error' => 'The line was not voiced: reload the page and try again.'], Response::HTTP_FORBIDDEN);
        }

        try {
            return new Response($this->studio->listen($id, $number), headers: ['Content-Type' => 'audio/mpeg']);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (AlreadyPublishedException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (UnspeakableLineException) {
            return new JsonResponse(['error' => 'The voice service refused this line, most likely its moderation. Edit it, or ask for another wording below.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (VoicelessHostException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (PlatformException) {
            return new JsonResponse(['error' => self::UNAVAILABLE], Response::HTTP_BAD_GATEWAY);
        }
    }

    #[Route('/{id}/discard', name: 'discard', requirements: ['id' => EpisodeRepository::ID], methods: ['POST'])]
    public function discard(string $id, Request $request): Response
    {
        [, $script] = $this->draft($id);

        $form = $this->discardForm($id)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'The draft was not deleted, try again.');

            return $this->redirectToRoute('app_studio_new', status: Response::HTTP_SEE_OTHER);
        }

        try {
            $this->studio->discard($id);
            $this->addFlash('success', \sprintf('The draft "%s" is deleted.', $script->title));
        } catch (AlreadyPublishedException|BusyEpisodeException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_studio_new', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return list<array{draft: Draft, discard: FormView}>
     */
    private function drafts(): array
    {
        return array_map(fn (Draft $draft) => ['draft' => $draft, 'discard' => $this->discardForm($draft->id)->createView()], $this->episodes->drafts());
    }

    /**
     * Named after the draft: the page has one such form per draft, and their fields must not share an id.
     *
     * @return FormInterface<null>
     */
    private function discardForm(string $id): FormInterface
    {
        return $this->forms->createNamed("discard-{$id}", DiscardType::class, options: ['action' => $this->generateUrl('app_studio_discard', ['id' => $id])]);
    }

    /**
     * @return FormInterface<null>
     */
    private function publishForm(string $id): FormInterface
    {
        return $this->createForm(PublishType::class, options: ['action' => $this->generateUrl('app_studio_publish', ['id' => $id])]);
    }

    /**
     * Turns an unknown draft into a 404.
     *
     * @return array{Brief, Script}
     */
    private function draft(string $id): array
    {
        try {
            return [$this->episodes->brief($id), $this->episodes->script($id)];
        } catch (InvalidArgumentException $e) {
            throw $this->createNotFoundException($e->getMessage(), $e);
        }
    }
}
