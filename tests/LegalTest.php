<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Stijnhau\LegalBundle\DefaultTexts;
use Stijnhau\LegalBundle\Exception\LegalException;
use Stijnhau\LegalBundle\LegalAcceptances;
use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\LegalBundle\Page;
use Stijnhau\LegalBundle\Tests\App\Entity\AuditLogEntry;
use Stijnhau\LegalBundle\Tests\App\Entity\LegalAcceptance;
use Stijnhau\LegalBundle\Tests\App\Entity\User;
use Stijnhau\LegalBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class LegalTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    public function testThePagesShowTheDefaultsUntilSomethingIsPublished(): void
    {
        $this->client->request('GET', '/legal/privacy');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Privacy policy');
        self::assertSelectorTextContains('.legal', 'Responsible for your personal data: the administrators of Test Game.');
        self::assertSelectorTextContains('.legal', 'deleted after 90 days');
        self::assertSelectorTextContains('.legal', 'erased 14 days later');
        self::assertSelectorTextNotContains('.legal', 'Stripe');
        self::assertSelectorTextNotContains('.legal', 'Last updated');

        $this->client->request('GET', '/legal/privacy', server: ['HTTP_ACCEPT_LANGUAGE' => 'nl']);
        self::assertSelectorTextContains('.legal', 'Wat we verzamelen');

        $this->client->request('GET', '/legal/refund-policy');
        self::assertResponseStatusCodeSame(404, 'This app has no such page.');
    }

    /** @param array<string, mixed> $facts */
    #[DataProvider('facts')]
    public function testEveryDefaultTextIsWhole(array $facts): void
    {
        $kernel = new TestKernel('test', true, $facts);
        $kernel->boot();
        $defaults = $kernel->getContainer()->get('test.service_container')->get(DefaultTexts::class);
        foreach (Page::cases() as $page) {
            $bodies = $defaults->bodies($page);
            self::assertSame(['en', 'nl', 'fr'], array_keys($bodies));
            foreach ($bodies as $locale => $html) {
                $where = $page->value.' in '.$locale;
                self::assertDoesNotMatchRegularExpression('/[\[\]{}]|  | \.|<li><\/li>|<p><\/p>|<ul><\/ul>/', $html, $where);
                foreach (['h2', 'p', 'ul', 'li', 'a', 'strong'] as $tag) {
                    self::assertSame(preg_match_all("#<$tag\\b#", $html), substr_count($html, "</$tag>"), "$where: <$tag>");
                }
                self::assertSame(substr_count($bodies['en'], '<h2>'), substr_count($html, '<h2>'), "$where has the same sections");
                self::assertSame(substr_count($bodies['en'], '<li>'), substr_count($html, '<li>'), "$where has the same points");
            }
        }
        $kernel->shutdown();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function facts(): iterable
    {
        yield 'nothing' => [[]];
        yield 'everything' => [['avatar' => true, 'google' => true, 'two_factor' => true, 'recaptcha' => true, 'push' => true, 'purchases' => true, 'sign_in_days' => 90, 'inactive_warn_days' => 180, 'inactive_grace_days' => 30, 'deletion_grace_days' => 14, 'live_cookie' => 'live', 'live_cookie_hours' => 12]];
    }

    public function testTheTextsNameWhoRunsTheAppWhenConfigured(): void
    {
        $responsible = static function (string $operator): string {
            $_ENV['LEGAL_OPERATOR'] = $operator;
            $kernel = new TestKernel('test', true);
            $kernel->boot();
            $body = $kernel->getContainer()->get('test.service_container')->get(DefaultTexts::class)->bodies(Page::Privacy)['en'];
            $kernel->shutdown();
            unset($_ENV['LEGAL_OPERATOR']);

            return $body;
        };

        self::assertStringContainsString('personal data: the administrators of Test Game. For', $responsible(''));
        self::assertStringContainsString('personal data: Jane Doe. For', $responsible('Jane Doe'));
    }

    public function testTheTextsSayWhatTheOtherBundlesAreConfiguredToDo(): void
    {
        $kernel = new TestKernel('test', true, ['detect' => true]);
        $kernel->boot();
        $defaults = $kernel->getContainer()->get('test.service_container')->get(DefaultTexts::class);

        self::assertStringContainsString('deleted after 45 days', $defaults->bodies(Page::Privacy)['en']);
        $cookies = $defaults->bodies(Page::Cookies)['en'];
        self::assertStringContainsString('__Secure-mercure_access_token', $cookies);
        self::assertStringContainsString('It lasts 2 hours', $cookies);
        $kernel->shutdown();
    }

    public function testDefaultsArePublishedOnceAndLeaveEditedPagesAlone(): void
    {
        $command = new CommandTester((new Application(self::$kernel))->find('stijnhau:legal:publish-defaults'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
        self::assertStringContainsString('Published version 1 of terms.', $command->getDisplay());
        self::assertCount(1, $this->texts()->history(Page::Terms));

        $this->em->clear();
        self::assertSame([], $this->texts()->publishDefaults(), 'Nothing changed.');

        // As if an update of the bundle changed the text.
        $this->em->getConnection()->executeStatement("UPDATE LegalText SET bodies = '{\"en\":\"<p>Old</p>\"}' WHERE page IN ('terms', 'privacy')");
        $this->em->clear();
        [$admin] = $this->users();
        $this->texts()->publish($admin, Page::Privacy, ['en' => '<p>Ours</p>']);

        $published = $this->texts()->publishDefaults();
        self::assertCount(1, $published);
        self::assertSame(Page::Terms, $published[0]->getPage());
        self::assertSame(2, $published[0]->getVersion());
        self::assertSame('<p>Ours</p>', $this->texts()->current(Page::Privacy)->getBody('nl'), 'A language left out shows the first.');
    }

    public function testOnlyAdminsPublishAndEveryVersionIsKeptAndAudited(): void
    {
        [$admin, $player] = $this->users();
        $this->assertRefused('error.not_admin', fn () => $this->texts()->publish($player, Page::Terms, ['en' => '<p>Mine</p>']));
        $this->assertRefused('error.not_admin', fn () => $this->texts()->restoreDefault($player, Page::Terms));
        $this->assertRefused('error.empty', fn () => $this->texts()->publish($admin, Page::Terms, ['en' => '<p> </p>', 'nl' => '<p>Tekst</p>']));
        $this->assertRefused('error.too_long', fn () => $this->texts()->publish($admin, Page::Terms, ['en' => str_repeat('a', 50_001)]));

        $first = $this->texts()->publish($admin, Page::Terms, ['en' => '<p onclick="x()">One<script>x()</script></p>'], reviewed: true);
        self::assertSame('<p>One</p>', $first->getBody('en'));
        self::assertTrue($first->isReviewed());
        $this->texts()->publish($admin, Page::Terms, ['en' => '<p>Two</p>']);
        $restored = $this->texts()->restoreDefault($admin, Page::Terms);

        self::assertSame(3, $restored->getVersion());
        self::assertTrue($restored->isDefault());
        self::assertSame('<p>One</p>', $this->texts()->find(Page::Terms, 1)?->getBody('en'));
        $log = $this->em->getRepository(AuditLogEntry::class)->findAll();
        self::assertSame(['legal.published', 'legal.published', 'legal.published'], array_map(static fn (AuditLogEntry $e) => $e->getAction(), $log));
    }

    public function testUsersAcceptOnceAndAgainOnlyAfterAChangeThatMatters(): void
    {
        [$admin, $player] = $this->users();
        self::assertSame([Page::Terms], $this->acceptances()->pending($player));

        $this->acceptances()->accept($player);
        self::assertSame(0, $this->acceptances()->acceptedVersion($player, Page::Terms));
        self::assertSame([], $this->acceptances()->pending($player));

        $this->texts()->publishDefaults();
        $this->texts()->publish($admin, Page::Terms, ['en' => '<p>A typo less</p>']);
        self::assertSame([], $this->acceptances()->pending($player));

        $this->texts()->publish($admin, Page::Terms, ['en' => '<p>Something else</p>'], mustAccept: true);
        $this->texts()->publish($admin, Page::Terms, ['en' => '<p>Something else.</p>']);
        self::assertSame([Page::Terms], $this->acceptances()->pending($player), 'The one that matters was skipped over, not withdrawn.');

        $this->acceptances()->accept($player);
        $this->acceptances()->accept($player);
        self::assertSame(4, $this->acceptances()->acceptedVersion($player, Page::Terms));
        self::assertSame([], $this->acceptances()->pending($player));
        self::assertCount(2, $this->em->getRepository(LegalAcceptance::class)->findAll());
    }

    public function testAnAppCanLeaveItAtRecordingWhoAccepted(): void
    {
        $_ENV['LEGAL_ENFORCE'] = '0';
        try {
            $this->client->loginUser($this->users()[1]);
            $this->client->request('GET', '/', server: self::PAGE);
            self::assertResponseIsSuccessful();
        } finally {
            unset($_ENV['LEGAL_ENFORCE']);
        }
    }

    public function testPagesWaitUntilTheUserAccepts(): void
    {
        $this->client->request('GET', '/', server: self::PAGE);
        self::assertResponseIsSuccessful('Guests just look around.');

        [, $player] = $this->users();
        $this->client->loginUser($player);
        $this->client->request('GET', '/?tab=2', server: self::PAGE);
        self::assertResponseRedirects('/legal/accept?next=/?tab%3D2');

        foreach (['/open' => self::PAGE, '/legal/terms' => self::PAGE, '/' => ['HTTP_ACCEPT' => 'application/json']] as $path => $server) {
            $this->client->request('GET', $path, server: $server);
            self::assertResponseIsSuccessful($path);
        }
        $this->client->request('GET', '/', server: ['HTTP_SEC_FETCH_DEST' => 'iframe'] + self::PAGE);
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/', server: self::PAGE);
        self::assertResponseIsSuccessful('What they were sending is not lost.');

        $this->client->request('GET', '/legal/accept?next=/?tab%3D2');
        self::assertSelectorTextContains('h1', 'Before you play on');
        // Meanwhile, the text they are looking at is replaced.
        $this->publishAsAdmin('<p>New</p>');
        $this->client->submitForm('I agree');
        self::assertResponseStatusCodeSame(409);
        self::assertNull($this->acceptances()->acceptedVersion($player, Page::Terms));

        $this->client->submitForm('I agree');
        self::assertResponseRedirects('/?tab=2');
        $this->client->request('GET', '/', server: self::PAGE);
        self::assertResponseIsSuccessful();

        $this->publishAsAdmin('<p>Newer</p>');
        $this->client->request('GET', '/legal/accept');
        self::assertSelectorTextContains('h1', 'Our terms have changed');
    }

    #[DataProvider('otherSites')]
    public function testAcceptingNeverLeadsToAnotherSite(string $next): void
    {
        [, $player] = $this->users();
        $this->client->loginUser($player);
        $this->client->request('GET', '/legal/accept?next='.urlencode($next));
        $this->client->submitForm('I agree');
        self::assertResponseRedirects('/');
    }

    /** @return iterable<array{string}> */
    public static function otherSites(): iterable
    {
        yield ['https://evil.example'];
        yield ['//evil.example'];
        yield ['/\\evil.example'];
        yield ["/\t/evil.example"];
        yield ['javascript:alert(1)'];
    }

    public function testAcceptingNeedsATokenAndASignIn(): void
    {
        $this->client->catchExceptions(true);
        $this->client->request('GET', '/legal/accept');
        self::assertResponseStatusCodeSame(401);

        [, $player] = $this->users();
        $this->client->loginUser($player);
        $this->client->request('POST', '/legal/accept', ['versions' => ['terms' => '0']]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->acceptances()->acceptedVersion($player, Page::Terms));

        // Nor is it skipped when there's nothing left to accept.
        $this->acceptances()->accept($this->em->find($player::class, $player->getId()));
        $this->client->request('POST', '/legal/accept');
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheSignUpFormNeedsTheTick(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertCount(1, $crawler->filter('label a[href="/legal/terms"]'));
        self::assertCount(1, $crawler->filter('form a[href="/legal/privacy"]'));

        $form = $crawler->filter('form')->form();
        $this->client->submit($form);
        self::assertSelectorTextContains('form', 'You need to agree to this');

        $form['form[terms]']->tick();
        $this->client->submit($form);
        self::assertSame('registered', $this->client->getResponse()->getContent());
    }

    public function testTheAdminPages(): void
    {
        [$admin, $player] = $this->users();
        $this->client->loginUser($player);
        $this->client->request('GET', '/admin/legal');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/legal');
        self::assertSelectorCount(3, 'tr[data-legal-page]');
        $this->client->clickLink('Terms of service');
        $this->client->submitForm('Publish new version', ['legal_text[bodies][en]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Write the text in EN first');

        $this->client->submitForm('Publish new version', ['legal_text[bodies][en]' => '<p>House rules</p>', 'legal_text[mustAccept]' => true]);
        self::assertResponseRedirects('/admin/legal');
        self::assertSame(1, $this->texts()->requiredVersion(Page::Terms));

        $this->client->request('GET', '/admin/legal/terms/versions/1');
        self::assertSelectorTextContains('.legal-admin', 'House rules');
        $this->client->request('GET', '/admin/legal/terms');
        $this->client->submitForm('Go back to the default text');
        self::assertResponseRedirects('/admin/legal');
        self::assertTrue($this->texts()->current(Page::Terms)->isDefault());
        $this->client->request('GET', '/legal/terms');
        self::assertSelectorTextContains('.legal', 'Last updated: 2026-01-01');
    }

    public function testTheFooterAndTheCookieNotice(): void
    {
        $crawler = $this->client->request('GET', '/legal/cookies');
        self::assertSame(['Terms of service', 'Privacy policy', 'Cookie policy'], $crawler->filter('footer a')->each(static fn ($a) => $a->text()));
        self::assertNotNull($crawler->filter('#cookie-notice')->attr('hidden'));
        self::assertCount(1, $crawler->filter('#cookie-notice button[data-cookie-notice-accept]'));
    }

    private const array PAGE = ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml'];

    /** Requests clear the entity manager, so the admin is looked up again. */
    private function publishAsAdmin(string $terms): void
    {
        $admin = $this->em->getRepository(User::class)->findOneBy(['name' => 'admin']);
        $this->texts()->publish($admin, Page::Terms, ['en' => $terms], mustAccept: true);
    }

    private function assertRefused(string $key, \Closure $change): void
    {
        try {
            $change();
            self::fail('Not refused: '.$key);
        } catch (LegalException $e) {
            self::assertSame($key, $e->getKey());
        }
    }

    /** @return array{User, User} */
    private function users(): array
    {
        $users = [new User('admin', true), new User('player')];
        array_map($this->em->persist(...), $users);
        $this->em->flush();

        return $users;
    }

    private function texts(): LegalTexts
    {
        return self::getContainer()->get('test.'.LegalTexts::class);
    }

    private function acceptances(): LegalAcceptances
    {
        return self::getContainer()->get('test.'.LegalAcceptances::class);
    }
}
