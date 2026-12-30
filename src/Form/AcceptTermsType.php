<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Form;

use Stijnhau\LegalBundle\Page;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "I agree to the terms of service", with links, for a sign-up form. It must
 * be ticked. Call LegalAcceptances::accept() once the account is saved.
 */
final class AcceptTermsType extends AbstractType
{
    /**
     * @param list<string> $accept
     * @param list<string> $pages
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
        private readonly array $accept,
        private readonly array $pages,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $message = $this->translator->trans('accept.required', [], 'stijnhau_legal');
        // Privacy isn't something to agree to, but people must be told about it when they sign up.
        $tellAboutPrivacy = \in_array(Page::Privacy->value, $this->pages, true) && !\in_array(Page::Privacy->value, $this->accept, true);

        $resolver->setDefaults([
            'mapped' => false,
            'label' => $this->translator->trans('accept.label', ['%pages%' => implode(', ', array_map($this->link(...), $this->accept))], 'stijnhau_legal'),
            'label_html' => true,
            'help' => $tellAboutPrivacy ? $this->translator->trans('accept.privacy', ['%page%' => $this->link(Page::Privacy->value)], 'stijnhau_legal') : null,
            'help_html' => true,
            // Translated already.
            'translation_domain' => false,
            'constraints' => [new IsTrue(message: $message)],
        ]);
    }

    public function getParent(): string
    {
        return CheckboxType::class;
    }

    private function link(string $page): string
    {
        return \sprintf(
            '<a href="%s" target="_blank">%s</a>',
            htmlspecialchars($this->urls->generate('stijnhau_legal_page', ['page' => $page])),
            htmlspecialchars(Page::from($page)->trans($this->translator)),
        );
    }
}
