<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\LegalBundle\Exception\LegalException;
use Stijnhau\LegalBundle\Model\AbstractLegalText;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Stijnhau\ModerationBundle\Service\AuditLog;
use Stijnhau\RichTextBundle\Format;
use Stijnhau\RichTextBundle\RichTextSanitizer;

/** The legal pages: reading them, and publishing new versions. */
final class LegalTexts
{
    /**
     * @param class-string<AbstractLegalText> $textClass
     * @param list<string>                    $pages
     * @param list<string>                    $locales
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly DefaultTexts $defaults,
        private readonly RichTextSanitizer $sanitizer,
        private readonly AuditLog $auditLog,
        private readonly string $textClass,
        private readonly array $pages,
        private readonly array $locales,
        private readonly string $auditAction,
    ) {
    }

    /** @return list<Page> the pages this app has */
    public function pages(): array
    {
        return array_map(Page::from(...), $this->pages);
    }

    public function has(Page $page): bool
    {
        return \in_array($page->value, $this->pages, true);
    }

    /** @return list<string> */
    public function locales(): array
    {
        return $this->locales;
    }

    /** What the page says now: its latest version, or the default text as version 0. */
    public function current(Page $page): AbstractLegalText
    {
        return $this->latest($page) ?? $this->text($page, 0, $this->defaults->bodies($page), true, false, false);
    }

    public function find(Page $page, int $version): ?AbstractLegalText
    {
        return $this->entityManager->getRepository($this->textClass)->findOneBy(['page' => $page, 'version' => $version]);
    }

    /**
     * Every published version, latest first.
     *
     * @return list<AbstractLegalText>
     */
    public function history(Page $page): array
    {
        return $this->entityManager->getRepository($this->textClass)->findBy(['page' => $page], ['version' => 'DESC']);
    }

    /** The version a user must have accepted, or a later one. */
    public function requiredVersion(Page $page): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('MAX(t.version)')
            ->from($this->textClass, 't')
            ->where('t.page = :page')
            ->andWhere('t.mustAccept = true')
            ->setParameter('page', $page->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Publishes an edited text as a new version. A language left empty shows the first one.
     *
     * @param array<string, string> $bodies locale => HTML
     *
     * @throws LegalException
     */
    public function publish(ModeratableUserInterface $admin, Page $page, array $bodies, bool $reviewed = false, bool $mustAccept = false): AbstractLegalText
    {
        $this->assertAdmin($admin);

        $clean = [];
        foreach ($this->locales as $locale) {
            $body = $this->sanitizer->sanitize($bodies[$locale] ?? '', Format::Page);
            if (mb_strlen($body) > Format::Page->maxLength()) {
                throw new LegalException('error.too_long', ['%locale%' => strtoupper($locale)]);
            }
            if (!RichTextSanitizer::isBlank($body)) {
                $clean[$locale] = $body;
            }
        }
        if (!isset($clean[$this->locales[0]])) {
            throw new LegalException('error.empty', ['%locale%' => strtoupper($this->locales[0])]);
        }

        return $this->save($page, $clean, false, $reviewed, $mustAccept, $admin);
    }

    /**
     * Publishes the default text again, dropping the edits. The edited versions stay in the history.
     *
     * @throws LegalException
     */
    public function restoreDefault(ModeratableUserInterface $admin, Page $page, bool $mustAccept = false): AbstractLegalText
    {
        $this->assertAdmin($admin);

        return $this->save($page, $this->defaults->bodies($page), true, false, $mustAccept, $admin);
    }

    /**
     * Stores the default texts: for pages without a version yet, and for
     * those still on a default that has changed since. Pages an admin edited
     * are left alone. Run on every deploy, by stijnhau:legal:publish-defaults.
     *
     * @return list<AbstractLegalText> the versions this published
     */
    public function publishDefaults(): array
    {
        $published = [];
        foreach ($this->pages() as $page) {
            $latest = $this->latest($page);
            $bodies = $this->defaults->bodies($page);
            // == : a database may give the languages back in another order.
            if (null === $latest || ($latest->isDefault() && $latest->getBodies() != $bodies)) {
                $published[] = $this->save($page, $bodies, true, false, false, null);
            }
        }

        return $published;
    }

    private function latest(Page $page): ?AbstractLegalText
    {
        return $this->entityManager->getRepository($this->textClass)->findOneBy(['page' => $page], ['version' => 'DESC']);
    }

    /**
     * @param array<string, string> $bodies
     */
    private function save(Page $page, array $bodies, bool $isDefault, bool $reviewed, bool $mustAccept, ?ModeratableUserInterface $admin): AbstractLegalText
    {
        $text = $this->text($page, ($this->latest($page)?->getVersion() ?? 0) + 1, $bodies, $isDefault, $reviewed, $mustAccept);
        $this->entityManager->persist($text);
        $this->auditLog->record($this->auditAction, $admin, $page->value, ['version' => $text->getVersion(), 'default' => $isDefault, 'reviewed' => $reviewed, 'must_accept' => $mustAccept], flush: false);
        $this->entityManager->flush();

        return $text;
    }

    /**
     * @param array<string, string> $bodies
     */
    private function text(Page $page, int $version, array $bodies, bool $isDefault, bool $reviewed, bool $mustAccept): AbstractLegalText
    {
        return new ($this->textClass)($page, $version, $bodies, $isDefault, $reviewed, $mustAccept, $this->clock->now());
    }

    private function assertAdmin(ModeratableUserInterface $admin): void
    {
        if (!$admin->isAdmin()) {
            throw new LegalException('error.not_admin');
        }
    }
}
