<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Model;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\LegalBundle\Page;

/**
 * One published version of a legal page, in every language. A version is
 * never changed: an edit is a new one, so what a user accepted can always be
 * looked up. The highest version is the one shown.
 *
 * The app maps a concrete subclass:
 *
 *     #[ORM\Entity]
 *     #[ORM\UniqueConstraint(columns: ['page', 'version'])]
 *     class LegalText extends AbstractLegalText {}
 */
#[ORM\MappedSuperclass]
abstract class AbstractLegalText
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    /**
     * @param array<string, string> $bodies locale => sanitized HTML
     */
    final public function __construct(
        #[ORM\Column(length: 32, enumType: Page::class)]
        protected Page $page,
        /** 0: the default text, not published yet. */
        #[ORM\Column]
        protected int $version,
        #[ORM\Column(type: 'json')]
        protected array $bodies,
        /** Whether this is the bundle's own text. An edited page no longer follows the defaults. */
        #[ORM\Column]
        protected bool $isDefault,
        /** Whether a lawyer has approved it. */
        #[ORM\Column]
        protected bool $reviewed,
        /** Whether users who accepted an earlier version have to accept this one. */
        #[ORM\Column]
        protected bool $mustAccept,
        #[ORM\Column]
        protected \DateTimeImmutable $publishedAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPage(): Page
    {
        return $this->page;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /** @return array<string, string> */
    public function getBodies(): array
    {
        return $this->bodies;
    }

    /** The text in this language, or else in the first one it has. */
    public function getBody(string $locale): string
    {
        // "nl_BE" reads the "nl" text.
        return $this->bodies[$locale] ?? $this->bodies[substr($locale, 0, 2)] ?? (reset($this->bodies) ?: '');
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function isReviewed(): bool
    {
        return $this->reviewed;
    }

    public function mustAccept(): bool
    {
        return $this->mustAccept;
    }

    /** Null for a default text that isn't published yet. */
    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return 0 === $this->version ? null : $this->publishedAt;
    }
}
