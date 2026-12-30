<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Command;

use Stijnhau\LegalBundle\LegalTexts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('stijnhau:legal:publish-defaults', 'Stores the default legal texts that are new or have changed; pages an admin edited stay as they are')]
final class PublishDefaultsCommand
{
    public function __construct(
        private readonly LegalTexts $texts,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach ($this->texts->publishDefaults() as $text) {
            $io->writeln(\sprintf('Published version %d of %s.', $text->getVersion(), $text->getPage()->value));
        }

        return Command::SUCCESS;
    }
}
