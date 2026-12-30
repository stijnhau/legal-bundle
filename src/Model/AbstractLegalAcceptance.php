<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Model;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\LegalBundle\Page;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;

/**
 * That a user accepted a version of a page, and when. The app maps a
 * concrete subclass:
 *
 *     #[ORM\Entity]
 *     class LegalAcceptance extends AbstractLegalAcceptance {}
 */
#[ORM\MappedSuperclass]
abstract class AbstractLegalAcceptance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    final public function __construct(
        #[ORM\ManyToOne(targetEntity: ModeratableUserInterface::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        protected ModeratableUserInterface $user,
        #[ORM\Column(length: 32, enumType: Page::class)]
        protected Page $page,
        #[ORM\Column]
        protected int $version,
        #[ORM\Column]
        protected \DateTimeImmutable $acceptedAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ModeratableUserInterface
    {
        return $this->user;
    }

    public function getPage(): Page
    {
        return $this->page;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getAcceptedAt(): \DateTimeImmutable
    {
        return $this->acceptedAt;
    }
}
