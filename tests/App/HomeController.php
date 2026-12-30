<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App;

use Stijnhau\LegalBundle\Form\AcceptTermsType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class HomeController extends AbstractController
{
    public function home(): Response
    {
        return new Response('home');
    }

    public function register(Request $request): Response
    {
        $form = $this->createFormBuilder()->add('terms', AcceptTermsType::class)->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            return new Response('registered');
        }

        return $this->render('register.html.twig', ['form' => $form]);
    }
}
