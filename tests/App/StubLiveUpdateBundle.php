<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/** Stands in for the real one: same name, and it takes any configuration. */
final class StubLiveUpdateBundle extends AbstractBundle
{
    protected string $name = 'StijnhauLiveUpdateBundle';
    protected string $extensionAlias = 'stijnhau_live_update';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()->ignoreExtraKeys();
    }
}
