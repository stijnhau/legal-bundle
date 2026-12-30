<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle;

use Psr\Container\ContainerInterface as PsrContainerInterface;
use Stijnhau\LegalBundle\Command\PublishDefaultsCommand;
use Stijnhau\LegalBundle\Controller\AcceptController;
use Stijnhau\LegalBundle\Controller\AdminLegalController;
use Stijnhau\LegalBundle\Controller\LegalPageController;
use Stijnhau\LegalBundle\EventListener\RequireAcceptanceListener;
use Stijnhau\LegalBundle\Form\AcceptTermsType;
use Stijnhau\LegalBundle\Model\AbstractLegalAcceptance;
use Stijnhau\LegalBundle\Model\AbstractLegalText;
use Stijnhau\LegalBundle\Twig\LegalExtension;
use Stijnhau\ModerationBundle\Service\AuditLog;
use Stijnhau\ModerationBundle\StijnhauModerationBundle;
use Stijnhau\RichTextBundle\RichTextSanitizer;
use Stijnhau\RichTextBundle\StijnhauRichTextBundle;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Needs stijnhau/moderation-bundle (who is an admin, the audit log) and
 * stijnhau/rich-text-bundle (which HTML a page may hold).
 *
 * stijnhau_legal:
 *     text_class: App\Entity\LegalText               # extends AbstractLegalText
 *     acceptance_class: App\Entity\LegalAcceptance   # extends AbstractLegalAcceptance
 *     app_name: My Game
 *     contact_email: '%env(PRIVACY_CONTACT_EMAIL)%'
 *     operator: ~                   # who runs the app; null: "its administrators"
 *     country: BE                   # whose law applies
 *     locales: [en, nl, fr]         # the first is what other languages read
 *     pages: [terms, privacy, cookies]
 *     accept: [terms]               # what users have to accept
 *     enforce: true                 # stop who hasn't accepted yet
 *     allowed_routes: []            # stay open to who hasn't accepted yet; * is a wildcard
 *     audit_action: legal.published # what the audit log calls a new version
 *     admin_role: ROLE_ADMIN
 *     facts: {}                     # what the default texts say the app does, see FACTS
 */
final class StijnhauLegalBundle extends AbstractBundle
{
    /**
     * What the default texts depend on. Found in the other stijnhau bundles'
     * own configuration, so that a policy can't say something else than what
     * the app does; `facts` adds to it or overrides it.
     */
    private const array FACTS = [
        'avatar' => false,
        'google' => false,
        'two_factor' => false,
        'recaptcha' => false,
        'push' => false,
        'purchases' => false, // paid with real money, through Stripe
        'sign_in_days' => null, // how long sign-in records are kept
        'inactive_warn_days' => null, // when who stays away gets an email
        'inactive_grace_days' => null, // how long after it the account is closed
        'deletion_grace_days' => 0, // how long after asking for it an account is erased
        'live_cookie' => null, // the live updates' cookie
        'live_cookie_hours' => null,
    ];

    private const string DETECTED = 'stijnhau_legal.detected_facts';

    protected string $extensionAlias = 'stijnhau_legal';

    public function configure(DefinitionConfigurator $definition): void
    {
        $pages = array_column(Page::cases(), 'value');

        $definition->rootNode()
            ->children()
                ->scalarNode('text_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('acceptance_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('app_name')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('contact_email')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('operator')->defaultNull()->end()
                ->scalarNode('country')->defaultValue('BE')->cannotBeEmpty()->end()
                ->arrayNode('locales')
                    ->defaultValue(['en', 'nl', 'fr'])
                    ->requiresAtLeastOneElement()
                    ->enumPrototype()->values(['en', 'nl', 'fr'])->end()
                ->end()
                ->arrayNode('pages')
                    ->defaultValue([Page::Terms->value, Page::Privacy->value, Page::Cookies->value])
                    ->enumPrototype()->values($pages)->end()
                ->end()
                ->arrayNode('accept')
                    ->defaultValue([Page::Terms->value])
                    ->enumPrototype()->values($pages)->end()
                ->end()
                ->booleanNode('enforce')->defaultTrue()->end()
                ->arrayNode('allowed_routes')->scalarPrototype()->end()->end()
                ->scalarNode('audit_action')->defaultValue('legal.published')->cannotBeEmpty()->end()
                ->scalarNode('admin_role')->defaultValue('ROLE_ADMIN')->cannotBeEmpty()->end()
                ->arrayNode('facts')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $facts): bool => [] !== array_diff_key($facts, self::FACTS))
                        ->thenInvalid('The facts are '.implode(', ', array_keys(self::FACTS)).': %s')
                    ->end()
                    ->variablePrototype()->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => [] !== array_diff($config['accept'], $config['pages']))
                ->thenInvalid('Users can only accept pages that are in "pages".')
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [
            'StijnhauLegalBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Model',
                'prefix' => 'Stijnhau\LegalBundle\Model',
            ],
        ]]]);

        if (interface_exists(AssetMapperInterface::class)) {
            $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => [__DIR__.'/../assets' => '@stijnhau/legal-bundle']]]);
        }

        // Here, because loadExtension() can't see the other bundles' configuration.
        $builder->setParameter(self::DETECTED, self::detectFacts($builder));
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $bundles = $builder->getParameter('kernel.bundles');
        foreach ([StijnhauModerationBundle::class, StijnhauRichTextBundle::class] as $needed) {
            if (!\in_array($needed, $bundles, true)) {
                throw new \LogicException(\sprintf('StijnhauLegalBundle needs %s registered.', $needed));
            }
        }
        foreach (['text_class' => AbstractLegalText::class, 'acceptance_class' => AbstractLegalAcceptance::class] as $key => $parent) {
            if (class_exists($config[$key]) && !is_subclass_of($config[$key], $parent)) {
                throw new \InvalidArgumentException(\sprintf('stijnhau_legal.%s (%s) must extend %s.', $key, $config[$key], $parent));
            }
        }

        $services = $container->services()->defaults()->private();
        $entityManager = service('doctrine.orm.entity_manager');

        $services->set(DefaultTexts::class)
            ->args([
                service('twig'),
                service(RichTextSanitizer::class),
                $config['locales'],
                $config['app_name'],
                $config['contact_email'],
                $config['operator'],
                $config['country'],
                [...$builder->getParameter(self::DETECTED), ...$config['facts']],
            ]);
        $services->set(LegalTexts::class)
            ->args([
                $entityManager,
                service('clock'),
                service(DefaultTexts::class),
                service(RichTextSanitizer::class),
                service(AuditLog::class),
                $config['text_class'],
                $config['pages'],
                $config['locales'],
                $config['audit_action'],
            ]);
        $services->set(LegalAcceptances::class)
            ->args([$entityManager, service('clock'), service(LegalTexts::class), $config['acceptance_class'], $config['accept']]);

        $services->set(PublishDefaultsCommand::class)
            ->args([service(LegalTexts::class)])
            ->tag('console.command');

        // After the firewall (8), and after the listeners that keep banned or unconfirmed users on a page of their own (-10).
        $services->set(RequireAcceptanceListener::class)
            ->args([service(LegalAcceptances::class), service('security.helper'), service('router'), $config['allowed_routes'], $config['enforce']])
            ->tag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'priority' => -16]);

        $services->set(AcceptTermsType::class)
            ->args([service('translator'), service('router'), $config['accept'], $config['pages']])
            ->tag('form.type');
        $services->set(LegalExtension::class)
            ->args([service(LegalTexts::class)])
            ->tag('twig.extension');

        // Not autoconfigured: that would put them on an app's `routing.controllers` import.
        foreach ([
            LegalPageController::class => [service(LegalTexts::class)],
            AcceptController::class => [service(LegalTexts::class), service(LegalAcceptances::class)],
            AdminLegalController::class => [service(LegalTexts::class), service('translator'), $config['admin_role']],
        ] as $class => $arguments) {
            $services->set($class)
                ->args($arguments)
                ->tag('controller.service_arguments')
                ->tag('container.service_subscriber')
                ->call('setContainer', [service(PsrContainerInterface::class)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function detectFacts(ContainerBuilder $builder): array
    {
        $bundles = $builder->getParameter('kernel.bundles');
        $has = static fn (string $name): bool => isset($bundles['Stijnhau'.$name.'Bundle']);
        // The last file to set an option wins, as it does for the bundle itself.
        $config = static function (string $bundle, string $option, mixed $default) use ($builder): mixed {
            foreach ($builder->getExtensionConfig($bundle) as $config) {
                $default = $config[$option] ?? $default;
            }

            return $default;
        };

        $facts = self::FACTS;
        $facts['avatar'] = $has('Avatar');
        $facts['google'] = $has('GoogleAuth');
        $facts['two_factor'] = $has('TwoFactor');
        $facts['recaptcha'] = $has('Recaptcha');
        $facts['push'] = $has('Push');
        if ($has('SignInHistory')) {
            $facts['sign_in_days'] = self::days($config('stijnhau_sign_in_history', 'retention', '90 days'));
        }
        if ($has('InactiveAccount')) {
            $facts['inactive_warn_days'] = self::days($config('stijnhau_inactive_account', 'warn_after', '180 days'));
            $facts['inactive_grace_days'] = self::days($config('stijnhau_inactive_account', 'grace_period', '30 days'));
        }
        if ($has('AccountData')) {
            $facts['deletion_grace_days'] = self::days($config('stijnhau_account_data', 'grace_period', null));
        }
        if ($has('LiveUpdate')) {
            $facts['live_cookie'] = $config('stijnhau_live_update', 'cookie_name', null)
                // The bundle's own defaults, for a protocol 1.0 hub and an older one.
                ?? (null !== $config('stijnhau_live_update', 'issuer', null) ? '__Secure-mercure_access_token' : 'mercureAuthorization');
            $facts['live_cookie_hours'] = (int) round($config('stijnhau_live_update', 'cookie_lifetime', 43200) / 3600);
        }

        return $facts;
    }

    /** "3 months" => 90 */
    private static function days(?string $period): int
    {
        $start = new \DateTimeImmutable('2026-01-01 UTC');

        return null === $period ? 0 : (int) $start->diff($start->modify('+'.$period))->days;
    }
}
