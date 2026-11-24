<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Yiggle\FormWizardBundle\Application\Contract\CaptchaVerifierInterface;
use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Application\Service\DirectCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker\MakeWizardPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Infrastructure\Captcha\TurnstileCaptchaVerifier;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Infrastructure\Maker\MakeWizardFieldType;
use Yiggle\FormWizardBundle\Infrastructure\Scheduler\PurgeExpiredSubmissionsHandler;
use Yiggle\FormWizardBundle\Infrastructure\Scheduler\RetentionScheduleProvider;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Symfony\DependencyInjection\Compiler\RegisterIntlExtensionPass;
use Yiggle\FormWizardBundle\Infrastructure\Symfony\DependencyInjection\Compiler\UniqueTaggedKeysPass;
use Yiggle\FormWizardBundle\Presentation\Web\Twig\Component\FormWizard;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class YiggleFormWizardBundle extends AbstractBundle
{
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        // Run after autoconfiguration and before Twig collects extension services.
        $container->addCompilerPass(new RegisterIntlExtensionPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        $container->addCompilerPass(new UniqueTaggedKeysPass([
            AsWizardFieldType::TAG => 'key',
            AsPaymentProvider::TAG => 'alias',
        ]));
    }

    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->addDefaultsIfNotSet()
            ->beforeNormalization()
                ->ifTrue(static fn (mixed $config): bool => \is_array($config) && \array_key_exists('payment', $config))
                ->then(static function (array $config): array {
                    trigger_deprecation('yiggle/form-wizard-bundle', '0.7', 'The "yiggle_form_wizard.payment" option is deprecated, use "yiggle_form_wizard.commerce.payment" instead.');
                    $commerce = \is_array($config['commerce'] ?? null) ? $config['commerce'] : [];
                    $commerce['payment'] ??= $config['payment'];
                    $config['commerce'] = $commerce;
                    unset($config['payment']);

                    return $config;
                })
            ->end()
            ->children()
                ->booleanNode('enable_sulu')->defaultTrue()->end()
                ->arrayNode('notifiers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('email')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('default_from_email')
                                    ->defaultValue('noreply@domain.tld')
                                    ->cannotBeEmpty()
                                ->end()
                                ->scalarNode('default_from_name')
                                    ->defaultValue('Yiggle Form Wizard')
                                    ->cannotBeEmpty()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('mail')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('brand_color')
                            ->defaultValue('#0f172a')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => ! \is_string($value) || preg_match('/^#[0-9a-fA-F]{6}$/D', $value) !== 1)
                                ->thenInvalid('The brand color must be a hex color like "#0f172a".')
                            ->end()
                        ->end()
                        ->scalarNode('logo_url')->defaultNull()->end()
                        ->arrayNode('theme')
                            ->info('Design tokens of the mail: text, body, muted, subtle, border, border_strong, background, surface, on_brand (hex colors), font_family, radius_lg, radius_md, radius_sm (px).')
                            ->useAttributeAsKey('token')
                            ->variablePrototype()->end()
                        ->end()
                        ->scalarNode('footer_text')->defaultNull()->end()
                        ->arrayNode('templates')
                            ->info('Extra mail templates editors can choose per form, keyed by name.')
                            ->useAttributeAsKey('name')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->beforeNormalization()
                                    ->ifString()
                                    ->then(static fn (string $html): array => [
                                        'html' => $html,
                                    ])
                                ->end()
                                ->children()
                                    ->scalarNode('label')->defaultNull()->end()
                                    ->scalarNode('html')->isRequired()->cannotBeEmpty()->end()
                                    ->scalarNode('text')->defaultNull()->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('uploads')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('filesystem')
                            ->info('Service id of a League\\Flysystem\\FilesystemOperator; defaults to a local directory.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('directory')
                            ->info('Local directory for uploads when no filesystem service is set; keep it outside the webroot.')
                            ->defaultValue('%kernel.project_dir%/var/form_wizard_uploads')
                        ->end()
                        ->integerNode('max_file_size_mb')
                            ->info('Upper limit per file; editors can only choose a lower limit.')
                            ->defaultValue(10)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('limits')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_repeatable_rows')
                            ->defaultValue(50)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('theme')
                    ->info('Framework-agnostic styling of the wizard templates; see docs/extension-points.md.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('classes')
                            ->info('Extra CSS classes per element (yw_class keys, plus width_1 … width_12), e.g. button_primary: "btn btn-primary".')
                            ->useAttributeAsKey('element')
                            ->scalarPrototype()->end()
                        ->end()
                        ->integerNode('heading_level')
                            ->info('Heading level of the step title; lower levels follow it.')
                            ->defaultValue(2)
                            ->min(1)
                            ->max(5)
                        ->end()
                        ->scalarNode('page_template')
                            ->info('Twig template the stand-alone pages (payment retry) extend; it must define a "body" block. Null renders a minimal page.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('processing')
                    ->info('Messenger transports shown on the processing dashboard.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('queue_transport')->defaultValue('async')->cannotBeEmpty()->end()
                        ->scalarNode('failure_transport')->defaultValue('failed')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('capacity')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('reservation_minutes')
                            ->info('How long an open payment holds a place on a form with a maximum.')
                            ->defaultValue(30)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('retention')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('months')
                            ->info('Retention for forms set to "default"; null keeps their submissions until you pass --older-than.')
                            ->defaultNull()
                            ->min(1)
                        ->end()
                        ->booleanNode('anonymize_paid')
                            ->info('Keep paid and refunded submissions without answers and files instead of deleting them.')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('spam_protection')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('honeypot')->defaultTrue()->end()
                        ->integerNode('min_seconds')
                            ->info('Minimum seconds between opening and finishing a wizard; 0 disables the check.')
                            ->defaultValue(3)
                            ->min(0)
                        ->end()
                        ->integerNode('max_completions')
                            ->info('Finished wizards per IP address per interval; 0 disables the limit.')
                            ->defaultValue(20)
                            ->min(0)
                        ->end()
                        ->integerNode('interval')
                            ->info('Length of the rate limit window in seconds.')
                            ->defaultValue(3600)
                            ->min(60)
                        ->end()
                        ->integerNode('max_previews')
                            ->info('Receipt previews and live validations per IP address per interval; 0 disables the limit.')
                            ->defaultValue(600)
                            ->min(0)
                        ->end()
                        ->integerNode('max_discount_attempts')
                            ->info('Wrong discount codes per IP address per interval; 0 disables the limit.')
                            ->defaultValue(10)
                            ->min(0)
                        ->end()
                        ->integerNode('max_customer_mails')
                            ->info('Customer mails to one e-mail address per interval; 0 disables the limit.')
                            ->defaultValue(5)
                            ->min(0)
                        ->end()
                        ->arrayNode('captcha')
                            ->addDefaultsIfNotSet()
                            ->validate()
                                ->ifTrue(static fn (array $captcha): bool => $captcha['provider'] !== null && (trim((string) $captcha['site_key']) === '' || trim((string) $captcha['secret_key']) === ''))
                                ->thenInvalid('The captcha needs "site_key" and "secret_key".')
                            ->end()
                            ->children()
                                ->enumNode('provider')
                                    ->info('Captcha for forms with "Ask for a captcha". Null: register your own CaptchaVerifierInterface service, or none.')
                                    ->values([null, 'turnstile'])
                                    ->defaultNull()
                                ->end()
                                ->scalarNode('site_key')->defaultNull()->end()
                                ->scalarNode('secret_key')->defaultNull()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('commerce')
                    ->info('Prices, payments, discount codes and VAT. Disable to use the bundle for forms only.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->arrayNode('payment')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->arrayNode('mollie')
                                    ->addDefaultsIfNotSet()
                                    ->validate()
                                        ->ifTrue(static fn (array $mollie): bool => $mollie['enabled'] === true && trim((string) $mollie['api_key']) === '')
                                        ->thenInvalid('Mollie is enabled but "yiggle_form_wizard.commerce.payment.mollie.api_key" is empty. Set the API key, or set "enabled: false".')
                                    ->end()
                                    ->children()
                                        ->booleanNode('enabled')
                                            ->info('Null enables Mollie when an API key is set.')
                                            ->defaultNull()
                                        ->end()
                                        ->scalarNode('api_key')->defaultNull()->end()
                                        ->scalarNode('webhook_url_base')
                                            ->info('Public base URL Mollie calls the webhook on, for example a tunnel to localhost.')
                                            ->defaultNull()
                                        ->end()
                                    ->end()
                                ->end()
                                ->arrayNode('fake')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->booleanNode('enabled')
                                            ->info('Test provider with "Paid", "Cancelled" and "Failed" buttons. Null enables it in debug mode only.')
                                            ->defaultNull()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('yiggle_form_wizard.config', $config);
        $builder->setParameter(
            'yiggle_form_wizard.notifiers.email.default_from_email',
            $config['notifiers']['email']['default_from_email']
        );
        $builder->setParameter(
            'yiggle_form_wizard.notifiers.email.default_from_name',
            $config['notifiers']['email']['default_from_name']
        );
        $builder->setParameter('yiggle_form_wizard.uploads.max_file_size_mb', $config['uploads']['max_file_size_mb']);
        if (\is_string($config['uploads']['filesystem']) && $config['uploads']['filesystem'] !== '') {
            $builder->setAlias('yiggle_form_wizard.uploads.filesystem', $config['uploads']['filesystem']);
        } else {
            $builder->register('yiggle_form_wizard.uploads.filesystem.adapter', \League\Flysystem\Local\LocalFilesystemAdapter::class)
                ->setArguments([$config['uploads']['directory']]);
            $builder->register('yiggle_form_wizard.uploads.filesystem', \League\Flysystem\Filesystem::class)
                ->setArguments([new \Symfony\Component\DependencyInjection\Reference('yiggle_form_wizard.uploads.filesystem.adapter')]);
        }
        $builder->setParameter('yiggle_form_wizard.mail.brand_color', $config['mail']['brand_color']);
        $builder->setParameter('yiggle_form_wizard.mail.logo_url', $config['mail']['logo_url']);
        $builder->setParameter('yiggle_form_wizard.mail.footer_text', $config['mail']['footer_text']);
        $builder->setParameter('yiggle_form_wizard.mail.theme', $config['mail']['theme']);
        $templates = [];
        foreach ($config['mail']['templates'] as $name => $template) {
            $templates[(string) $name] = [
                'label' => $template['label'] ?? (string) $name,
                'html' => $template['html'],
                'text' => $template['text'],
            ];
        }
        $builder->setParameter('yiggle_form_wizard.mail.templates', $templates);
        $builder->setParameter(
            'yiggle_form_wizard.limits.max_repeatable_rows',
            $config['limits']['max_repeatable_rows']
        );
        $builder->setParameter('yiggle_form_wizard.capacity.reservation_minutes', $config['capacity']['reservation_minutes']);
        $builder->setParameter('yiggle_form_wizard.retention.months', $config['retention']['months']);
        $builder->setParameter('yiggle_form_wizard.retention.anonymize_paid', $config['retention']['anonymize_paid']);
        $builder->setParameter('yiggle_form_wizard.processing.queue_transport', $config['processing']['queue_transport']);
        $builder->setParameter('yiggle_form_wizard.processing.failure_transport', $config['processing']['failure_transport']);
        $builder->setParameter('yiggle_form_wizard.theme.classes', array_map(strval(...), $config['theme']['classes']));
        $builder->setParameter('yiggle_form_wizard.theme.heading_level', $config['theme']['heading_level']);
        $builder->setParameter('yiggle_form_wizard.theme.page_template', $config['theme']['page_template']);
        foreach (['honeypot', 'min_seconds', 'max_completions', 'interval', 'max_previews', 'max_customer_mails', 'max_discount_attempts'] as $option) {
            $builder->setParameter('yiggle_form_wizard.spam_protection.' . $option, $config['spam_protection'][$option]);
        }
        $commerce = $config['commerce'];
        $builder->setParameter('yiggle_form_wizard.commerce.enabled', $commerce['enabled']);
        $builder->setParameter(
            'yiggle_form_wizard.payment.mollie.enabled',
            $commerce['payment']['mollie']['enabled'] ?? trim((string) $commerce['payment']['mollie']['api_key']) !== '',
        );
        $builder->setParameter('yiggle_form_wizard.payment.mollie.api_key', $commerce['payment']['mollie']['api_key']);
        $builder->setParameter(
            'yiggle_form_wizard.payment.mollie.webhook_url_base',
            $commerce['payment']['mollie']['webhook_url_base']
        );

        $builder->registerAttributeForAutoconfiguration(
            AsWizardFieldType::class,
            static function (ChildDefinition $definition, AsWizardFieldType $attribute): void {
                $definition->addTag(AsWizardFieldType::TAG, [
                    'key' => $attribute->key,
                ]);
            }
        );

        $container->import('../config/services_core.php');

        $container->services()->alias(CompletionGateInterface::class, DirectCompletionGate::class);

        $sulu = ($config['enable_sulu'] ?? true) === true;
        if ($sulu) {
            $container->import('../config/services_sulu.php');
        }

        if ($commerce['enabled']) {
            $this->loadCommerce($commerce, $sulu, $container, $builder);
        }

        if (class_exists(\Symfony\UX\TwigComponent\Attribute\AsTwigComponent::class)) {
            $container->services()->set(FormWizard::class)->autoconfigure();
        }

        if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
            $container->services()->set(RetentionScheduleProvider::class)->autoconfigure();
            $container->services()->set(PurgeExpiredSubmissionsHandler::class)->autowire()->autoconfigure();
        }

        $captcha = $config['spam_protection']['captcha'];
        if ($captcha['provider'] === 'turnstile') {
            $container->services()
                ->set(TurnstileCaptchaVerifier::class)
                ->autowire()
                ->arg('$siteKey', (string) $captcha['site_key'])
                ->arg('$secretKey', (string) $captcha['secret_key']);
            $container->services()->alias(CaptchaVerifierInterface::class, TurnstileCaptchaVerifier::class);
        }

        if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
            $makers = $commerce['enabled'] ? [MakeWizardFieldType::class, MakeWizardPaymentProvider::class] : [MakeWizardFieldType::class];
            foreach ($makers as $maker) {
                $container->services()->set($maker)->tag('maker.command');
            }
        }
    }

    #[\Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('framework', [
            'html_sanitizer' => [
                'sanitizers' => [
                    'yiggle_form_wizard.admin_html' => [
                        'allow_safe_elements' => true,
                        'allowed_link_schemes' => ['http', 'https', 'mailto', 'tel'],
                        'drop_elements' => ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'],
                    ],
                ],
            ],
        ]);

        $builder->prependExtensionConfig('framework', [
            'translator' => [
                'paths' => [\dirname(__DIR__) . '/translations'],
            ],
        ]);

        if (class_exists(\Symfony\Component\AssetMapper\AssetMapper::class)) {
            $builder->prependExtensionConfig('framework', [
                'asset_mapper' => [
                    'paths' => [
                        \dirname(__DIR__) . '/assets/styles' => 'yiggle/form-wizard-bundle',
                        // Same logical path a host used to map by hand, so both setups keep working.
                        \dirname(__DIR__) . '/assets/controllers' => 'yiggle/form-wizard-bundle/controllers',
                    ],
                ],
            ]);
        }

        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'YiggleFormWizardBundle' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => $this->getPath() . '/src/Domain/Entity',
                        'prefix' => 'Yiggle\FormWizardBundle\Domain\Entity',
                        'alias' => 'YiggleFormWizard',
                    ],
                    // Commerce entities are mapped even when the module is off: core entities still relate to
                    // them until FW-703b2.
                    'YiggleFormWizardBundleCommerce' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => $this->getPath() . '/src/Commerce/Domain/Model',
                        'prefix' => 'Yiggle\FormWizardBundle\Commerce\Domain\Model',
                    ],
                    'YiggleFormWizardBundleForm' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => $this->getPath() . '/src/Domain/Model/Form',
                        'prefix' => 'Yiggle\FormWizardBundle\Domain\Model\Form',
                    ],
                ],
                'resolve_target_entities' => [
                    WizardFormInterface::class => WizardForm::class,
                    WizardStepInterface::class => WizardStep::class,
                    WizardFieldInterface::class => WizardField::class,
                    WizardStepFieldInterface::class => WizardStepField::class,
                    WizardSubmissionInterface::class => WizardSubmission::class,
                ],
            ],
        ]);

        if (! $builder->hasExtension('sulu_admin')) {
            return;
        }

        $builder->prependExtensionConfig('sulu_admin', [
            'field_type_options' => [
                'selection' => [
                    'wizard_selection' => [
                        'default_type' => 'list_overlay',
                        'resource_key' => FormWizardKeys::RESOURCE_KEY_FORMS,
                        'types' => [
                            'list_overlay' => [
                                'adapter' => 'table',
                                'list_key' => FormWizardKeys::LIST_KEY_FORMS,
                                'display_properties' => ['title'],
                                'icon' => 'su-forms',
                                'label' => 'yiggle_form_wizard.discount_codes.forms_label',
                                'overlay_title' => 'yiggle_form_wizard.select_form',
                            ],
                        ],
                    ],
                ],
                'single_selection' => [
                    'single_wizard_selection' => [
                        'default_type' => 'list_overlay',
                        'resource_key' => FormWizardKeys::RESOURCE_KEY_FORMS,
                        'view' => [
                            'name' => 'fw_forms_list',
                            'result_to_view' => [
                                'id' => 'id',
                                'title' => 'title',
                            ],
                        ],
                        'types' => [
                            'list_overlay' => [
                                'adapter' => 'table',
                                'list_key' => 'fw_forms_list',
                                'display_properties' => ['title'],
                                'icon' => 'su-forms',
                                'overlay_title' => 'yiggle_form_wizard.select_form',
                                'empty_text' => 'yiggle_form_wizard.no_form_selected',
                            ],
                        ],
                    ],
                ],
            ],
            'resources' => [
                FormWizardKeys::RESOURCE_KEY_FORMS => [
                    'routes' => [
                        'list' => 'fw_forms_list',
                        'detail' => 'fw_forms_detail',
                    ],
                ],
                FormWizardKeys::RESOURCE_KEY_FAILED_MESSAGES => [
                    'routes' => [
                        'list' => 'fw_processing_failed_messages',
                        'detail' => 'fw_processing_failed_message',
                    ],
                ],
                FormWizardKeys::RESOURCE_KEY_UNCONFIRMED => [
                    'routes' => [
                        'list' => 'fw_processing_unconfirmed',
                    ],
                ],
                FormWizardKeys::RESOURCE_KEY_WEBHOOK_ATTEMPTS => [
                    'routes' => [
                        'list' => 'fw_webhook_attempts_list',
                    ],
                ],
                FormWizardKeys::RESOURCE_KEY_DISCOUNT_CODES => [
                    'routes' => [
                        'list' => 'fw_discount_codes_list',
                        'detail' => 'fw_discount_codes_detail',
                    ],
                ],
                FormWizardKeys::RESOURCE_KEY_SUBMISSIONS => [
                    'routes' => [
                        'list' => 'fw_submissions_list',
                        'detail' => 'fw_submissions_detail',
                    ],
                ],
            ],
            'lists' => [
                'directories' => [\dirname(__DIR__) . '/config/lists'],
            ],
            'forms' => [
                'directories' => [\dirname(__DIR__) . '/config/forms'],
            ],
        ]);
    }

    #[\Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * @param array<string, mixed> $commerce
     */
    private function loadCommerce(array $commerce, bool $sulu, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerAttributeForAutoconfiguration(
            AsPaymentProvider::class,
            static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
                $definition->addTag(AsPaymentProvider::TAG, [
                    'alias' => $attribute->alias,
                ]);
            }
        );

        $container->import('../config/services_commerce.php');
        $container->services()->alias(CompletionGateInterface::class, PaymentCompletionGate::class);

        if ($sulu) {
            $container->import('../config/services_commerce_sulu.php');
        }

        if ($commerce['payment']['fake']['enabled'] ?? (bool) $builder->getParameter('kernel.debug')) {
            $container->services()
                ->set(FakePaymentProvider::class)
                ->autowire()
                ->arg('$uriSigner', service('yiggle_form_wizard.uri_signer'))
                ->tag(AsPaymentProvider::TAG, [
                    'alias' => FakePaymentProvider::ALIAS,
                ]);
        }

        if (class_exists(\Mollie\Api\MollieApiClient::class)) {
            $container->import('../config/services_mollie.php');
        }
    }
}
