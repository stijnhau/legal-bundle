<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Controller;

use Stijnhau\LegalBundle\LegalAcceptances;
use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Asks a signed-in user to accept what they haven't yet - see RequireAcceptanceListener. */
final class AcceptController extends AbstractController
{
    public const string CSRF_TOKEN = 'stijnhau_legal_accept';

    public function __construct(
        private readonly LegalTexts $texts,
        private readonly LegalAcceptances $acceptances,
    ) {
    }

    #[Route('/accept', name: 'stijnhau_legal_accept', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_REMEMBERED');
        $user = $this->getUser();
        if (!$user instanceof ModeratableUserInterface || $this->isGranted('IS_IMPERSONATOR')) {
            throw $this->createAccessDeniedException();
        }

        if ($request->isMethod('POST') && !$this->isCsrfTokenValid(self::CSRF_TOKEN, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $next = self::localPath($request->query->getString('next'));
        $versions = [];
        foreach ($this->acceptances->pending($user) as $page) {
            $versions[$page->value] = $this->texts->current($page)->getVersion();
        }
        if ([] === $versions) {
            return $this->redirect($next);
        }

        $changed = false;
        if ($request->isMethod('POST')) {
            // What they read may have been replaced since: then they get to read that first.
            // == : the form sends the versions as strings.
            if ($request->request->all('versions') == $versions) {
                $this->acceptances->accept($user);

                return $this->redirect($next, Response::HTTP_SEE_OTHER);
            }
            $changed = true;
        }

        $isUpdate = false;
        foreach ($this->acceptances->pages() as $page) {
            $isUpdate = $isUpdate || null !== $this->acceptances->acceptedVersion($user, $page);
        }

        return $this->render('@StijnhauLegal/page/accept.html.twig', [
            'pages' => array_values(array_filter($this->acceptances->pages(), static fn ($page): bool => isset($versions[$page->value]))),
            'versions' => $versions,
            'is_update' => $isUpdate,
            'next' => $next,
        ], new Response(status: $changed ? Response::HTTP_CONFLICT : Response::HTTP_OK));
    }

    /** Only a path on this site: anything else would make this an open redirect. */
    private static function localPath(string $path): string
    {
        return 1 === preg_match('#^/(?![/\\\\])[^\x00-\x20\\\\]*$#', $path) ? $path : '/';
    }
}
