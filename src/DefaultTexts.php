<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle;

use Stijnhau\RichTextBundle\Format;
use Stijnhau\RichTextBundle\RichTextSanitizer;
use Symfony\Component\Intl\Countries;
use Twig\Environment;

/**
 * The texts the bundle comes with: templates/defaults/{locale}/{page}.html.twig,
 * filled in with what the app does (see the bundle's `facts`). An app adds what
 * only it does by overriding a template's blocks.
 */
final class DefaultTexts
{
    /**
     * @param list<string>         $locales
     * @param array<string, mixed> $facts
     */
    public function __construct(
        private readonly Environment $twig,
        private readonly RichTextSanitizer $sanitizer,
        private readonly array $locales,
        private readonly string $appName,
        private readonly string $contactEmail,
        private readonly ?string $operator,
        private readonly string $country,
        private readonly array $facts,
    ) {
    }

    /** @return array<string, string> locale => HTML */
    public function bodies(Page $page): array
    {
        $bodies = [];
        foreach ($this->locales as $locale) {
            $html = $this->twig->render(\sprintf('@StijnhauLegal/defaults/%s/%s.html.twig', $locale, $page->value), [
                'app_name' => $this->appName,
                'email' => $this->contactEmail,
                'operator' => $this->operator ?: null,
                'country' => $this->country,
                'country_name' => Countries::getName($this->country, $locale),
                'facts' => $this->facts,
            ]);
            // Whitespace only shows between words: how a template is indented mustn't make a new version.
            $html = preg_replace('/\s+/', ' ', $html) ?? $html;
            $html = preg_replace('#\s*(</?(?:h2|h3|p|ul|li)>)\s*#', '$1', $html) ?? $html;
            $bodies[$locale] = $this->sanitizer->sanitize(trim($html), Format::Page);
        }

        return $bodies;
    }
}
