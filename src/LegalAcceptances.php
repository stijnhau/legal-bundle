<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\LegalBundle\Model\AbstractLegalAcceptance;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;

/** Who accepted which version of the pages that need it. */
final class LegalAcceptances
{
    /**
     * @param class-string<AbstractLegalAcceptance> $acceptanceClass
     * @param list<string>                          $pages
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LegalTexts $texts,
        private readonly string $acceptanceClass,
        private readonly array $pages,
    ) {
    }

    /** @return list<Page> the pages users have to accept */
    public function pages(): array
    {
        return array_map(Page::from(...), $this->pages);
    }

    /**
     * Records that the user accepts what the pages say now. Call it once the
     * account is saved, after a form with AcceptTermsType.
     */
    public function accept(ModeratableUserInterface $user): void
    {
        foreach ($this->pages() as $page) {
            $version = $this->texts->current($page)->getVersion();
            if ($this->acceptedVersion($user, $page) !== $version) {
                $this->entityManager->persist(new ($this->acceptanceClass)($user, $page, $version, $this->clock->now()));
            }
        }
        $this->entityManager->flush();
    }

    /** @return list<Page> what the user still has to accept: never did, or it changed in a way that matters */
    public function pending(ModeratableUserInterface $user): array
    {
        return array_values(array_filter($this->pages(), function (Page $page) use ($user): bool {
            $accepted = $this->acceptedVersion($user, $page);

            return null === $accepted || $accepted < $this->texts->requiredVersion($page);
        }));
    }

    /** The latest version the user accepted; null: none. */
    public function acceptedVersion(ModeratableUserInterface $user, Page $page): ?int
    {
        $version = $this->entityManager->createQueryBuilder()
            ->select('MAX(a.version)')
            ->from($this->acceptanceClass, 'a')
            ->where('a.user = :user')
            ->andWhere('a.page = :page')
            ->setParameter('user', $user)
            ->setParameter('page', $page->value)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $version ? null : (int) $version;
    }
}
