<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Twig;

use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\LegalBundle\Page;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** legal_pages(): the app's legal pages, for a footer. `page|trans` is a page's title. */
final class LegalExtension extends AbstractExtension
{
    public function __construct(
        private readonly LegalTexts $texts,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('legal_pages', $this->pages(...))];
    }

    /** @return list<Page> */
    public function pages(): array
    {
        return $this->texts->pages();
    }
}
