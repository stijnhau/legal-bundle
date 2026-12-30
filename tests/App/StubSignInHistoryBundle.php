<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/** Stands in for the real one: same name, and it takes any configuration. */
final class StubSignInHistoryBundle extends AbstractBundle
{
    protected string $name = 'StijnhauSignInHistoryBundle';
    protected string $extensionAlias = 'stijnhau_sign_in_history';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()->ignoreExtraKeys();
    }
}
