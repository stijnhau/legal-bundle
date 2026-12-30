<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\LegalBundle\LegalAcceptances;
use Stijnhau\LegalBundle\LegalTexts;
use Stijnhau\LegalBundle\StijnhauLegalBundle;
use Stijnhau\LegalBundle\Tests\App\Entity\AuditLogEntry;
use Stijnhau\LegalBundle\Tests\App\Entity\LegalAcceptance;
use Stijnhau\LegalBundle\Tests\App\Entity\LegalText;
use Stijnhau\LegalBundle\Tests\App\Entity\User;
use Stijnhau\ModerationBundle\StijnhauModerationBundle;
use Stijnhau\RichTextBundle\StijnhauRichTextBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** @param array<string, mixed> $facts */
    public function __construct(string $environment, bool $debug, private readonly array $facts = ['sign_in_days' => 90, 'deletion_grace_days' => 14, 'push' => true])
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StijnhauModerationBundle();
        yield new StijnhauRichTextBundle();
        yield new StijnhauLegalBundle();
        if (isset($this->facts['detect'])) {
            yield new StubSignInHistoryBundle();
            yield new StubLiveUpdateBundle();
        }
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_legal_bundle_tests/'.md5(serialize($this->facts)).'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_legal_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'form' => true,
            'validation' => true,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
            'set_locale_from_accept_language' => true,
            'enabled_locales' => ['en', 'nl', 'fr'],
            'router' => ['utf8' => true],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\LegalBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'name']]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->extension('stijnhau_moderation', [
            'user_class' => User::class,
            'audit_log' => ['entry_class' => AuditLogEntry::class],
            'enforcement' => ['enabled' => false],
        ]);
        if (isset($this->facts['detect'])) {
            $container->extension('stijnhau_sign_in_history', ['retention' => '45 days']);
            $container->extension('stijnhau_live_update', ['issuer' => 'urn:app', 'cookie_lifetime' => 7200]);
        }
        $container->parameters()->set('env(LEGAL_ENFORCE)', '1')->set('env(LEGAL_OPERATOR)', '');
        $container->extension('stijnhau_legal', [
            'text_class' => LegalText::class,
            'acceptance_class' => LegalAcceptance::class,
            'app_name' => 'Test Game',
            'contact_email' => 'privacy@example.com',
            'operator' => '%env(LEGAL_OPERATOR)%',
            'pages' => ['terms', 'privacy', 'cookies'],
            'allowed_routes' => ['open_*'],
            'enforce' => '%env(bool:LEGAL_ENFORCE)%',
            'facts' => array_diff_key($this->facts, ['detect' => true]),
        ]);
        $services = $container->services();
        foreach ([LegalTexts::class, LegalAcceptances::class] as $id) {
            $services->alias('test.'.$id, $id)->public();
        }
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
        $services->set(HomeController::class)->autowire()->autoconfigure()->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@StijnhauLegalBundle/config/routes.php')->prefix('/legal');
        $routes->import('@StijnhauLegalBundle/config/routes_accept.php')->prefix('/legal');
        $routes->import('@StijnhauLegalBundle/config/routes_admin.php')->prefix('/admin/legal', false);
        foreach (['home' => '/', 'open_page' => '/open'] as $name => $path) {
            $routes->add($name, $path)->controller([HomeController::class, 'home']);
        }
        $routes->add('register', '/register')->controller([HomeController::class, 'register']);
    }
}
