<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The legal pages there can be. The value is the end of the address, as in /legal/terms. */
enum Page: string implements TranslatableInterface
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Cookies = 'cookies';
    case Refunds = 'refund-policy';

    /** The page's title. */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('page.'.$this->value, [], 'stijnhau_legal', $locale);
    }
}
