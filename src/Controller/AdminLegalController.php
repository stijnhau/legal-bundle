<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Controller;

use Stijnhau\LegalBundle\Exception\LegalException;
use Stijnhau\LegalBundle\Form\LegalTextType;
use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\LegalBundle\Page;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Where admins edit the pages. Every page requires stijnhau_legal.admin_role;
 * LegalTexts then checks the user is an admin in the moderation bundle's sense too.
 */
final class AdminLegalController extends AbstractController
{
    private const string PAGE = '{page<terms|privacy|cookies|refund-policy>}';

    public function __construct(
        private readonly LegalTexts $texts,
        private readonly TranslatorInterface $translator,
        private readonly string $adminRole,
    ) {
    }

    #[Route('', name: 'stijnhau_legal_admin', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);

        return $this->render('@StijnhauLegal/admin/index.html.twig', ['texts' => array_map($this->texts->current(...), $this->texts->pages())]);
    }

    #[Route('/'.self::PAGE, name: 'stijnhau_legal_admin_edit', methods: ['GET', 'POST'])]
    public function edit(Page $page, Request $request): Response
    {
        $admin = $this->admin($page);
        $current = $this->texts->current($page);
        $form = $this->createForm(LegalTextType::class, ['bodies' => $current->getBodies(), 'reviewed' => $current->isReviewed()], ['locales' => $this->texts->locales()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                $this->texts->publish($admin, $page, array_map(strval(...), $data['bodies']), (bool) $data['reviewed'], (bool) $data['mustAccept']);
                $this->flash('flash.published');

                return $this->redirectToRoute('stijnhau_legal_admin', [], Response::HTTP_SEE_OTHER);
            } catch (LegalException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauLegal/admin/edit.html.twig', [
            'form' => $form,
            'page' => $page,
            'text' => $current,
            'history' => $this->texts->history($page),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/'.self::PAGE.'/versions/{version<\d+>}', name: 'stijnhau_legal_admin_version', methods: ['GET'])]
    public function version(Page $page, int $version): Response
    {
        $this->admin($page);

        return $this->render('@StijnhauLegal/admin/version.html.twig', [
            'page' => $page,
            'text' => $this->texts->find($page, $version) ?? throw $this->createNotFoundException(),
        ]);
    }

    #[Route('/'.self::PAGE.'/restore', name: 'stijnhau_legal_admin_restore', methods: ['POST'])]
    public function restore(Page $page, Request $request): Response
    {
        $admin = $this->admin($page);
        if (!$this->isCsrfTokenValid('legal-'.$page->value, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $this->texts->restoreDefault($admin, $page);
        $this->flash('flash.restored');

        return $this->redirectToRoute('stijnhau_legal_admin', [], Response::HTTP_SEE_OTHER);
    }

    private function admin(Page $page): ModeratableUserInterface
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $user = $this->getUser();
        if (!$user instanceof ModeratableUserInterface) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->texts->has($page)) {
            throw $this->createNotFoundException();
        }

        return $user;
    }

    private function flash(string $key): void
    {
        $this->addFlash('success', $this->translator->trans($key, [], LegalException::DOMAIN));
    }
}
