<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\EventListener;

use Stijnhau\LegalBundle\LegalAcceptances;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends a signed-in user who hasn't accepted the terms, or not since they
 * changed in a way that matters, to the page that asks for it.
 *
 * Only pages the browser opens: what a page itself asks for (JSON, frames)
 * goes on, so nobody's action is lost halfway. The next page asks.
 */
final class RequireAcceptanceListener
{
    /**
     * @param list<string> $allowedRoutes
     */
    public function __construct(
        private readonly LegalAcceptances $acceptances,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
        private readonly array $allowedRoutes,
        private readonly bool $enforce = true,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$this->enforce || !$event->isMainRequest() || !$request->isMethod('GET') || !self::isPage($request) || $this->isAllowed($request)) {
            return;
        }

        // Not while a sign-in still waits for its second factor. An admin looking around as a user can't accept for them.
        $user = $this->security->getUser();
        if (!$user instanceof ModeratableUserInterface
            || !$this->security->isGranted('IS_AUTHENTICATED_REMEMBERED')
            || $this->security->isGranted('IS_IMPERSONATOR')
            || [] === $this->acceptances->pending($user)
        ) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urls->generate('stijnhau_legal_accept', ['next' => $request->getRequestUri()])));
    }

    private static function isPage(Request $request): bool
    {
        return !$request->isXmlHttpRequest()
            && !$request->headers->has('Turbo-Frame')
            // Older browsers don't send it.
            && \in_array($request->headers->get('Sec-Fetch-Dest', 'document'), ['document', 'empty'], true)
            && str_contains((string) $request->headers->get('Accept'), 'text/html');
    }

    private function isAllowed(Request $request): bool
    {
        $route = $request->attributes->get('_route');
        if (!\is_string($route)) {
            return true;
        }
        // Reading the pages, and the profiler and the like.
        foreach (['stijnhau_legal_page', 'stijnhau_legal_accept', '_*', ...$this->allowedRoutes] as $allowed) {
            if (fnmatch($allowed, $route)) {
                return true;
            }
        }

        return false;
    }
}
