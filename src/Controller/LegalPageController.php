<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Controller;

use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\LegalBundle\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages themselves. An app that draws them itself leaves out
 * config/routes.php and names its own route stijnhau_legal_page.
 */
final class LegalPageController extends AbstractController
{
    public function __construct(
        private readonly LegalTexts $texts,
    ) {
    }

    #[Route('/{page<terms|privacy|cookies|refund-policy>}', name: 'stijnhau_legal_page', methods: ['GET'])]
    public function show(Page $page): Response
    {
        if (!$this->texts->has($page)) {
            throw $this->createNotFoundException();
        }

        return $this->render('@StijnhauLegal/page/show.html.twig', ['page' => $page, 'text' => $this->texts->current($page)]);
    }
}
