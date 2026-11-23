<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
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
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Infrastructure\Payment\Attribute\AsPaymentProvider;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Symfony\DependencyInjection\Compiler\RegisterIntlExtensionPass;

final class YiggleFormWizardBundle extends AbstractBundle
{
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        // Run after autoconfiguration and before Twig collects extension services.
        $container->addCompilerPass(new RegisterIntlExtensionPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
    }

    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->addDefaultsIfNotSet()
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
                ->arrayNode('retention')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('months')
                            ->info('Default retention for yiggle:form-wizard:purge-submissions; null keeps submissions until you pass --older-than.')
                            ->defaultNull()
                            ->min(1)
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
                    ->end()
                ->end()
                ->arrayNode('payment')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('mollie')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultTrue()->end()
                                ->scalarNode('api_key')->defaultNull()->end()
                                ->scalarNode('webhook_url_base')->defaultNull()->end()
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
        $builder->setParameter('yiggle_form_wizard.retention.months', $config['retention']['months']);
        $builder->setParameter('yiggle_form_wizard.processing.queue_transport', $config['processing']['queue_transport']);
        $builder->setParameter('yiggle_form_wizard.processing.failure_transport', $config['processing']['failure_transport']);
        $builder->setParameter('yiggle_form_wizard.theme.classes', array_map(strval(...), $config['theme']['classes']));
        $builder->setParameter('yiggle_form_wizard.theme.heading_level', $config['theme']['heading_level']);
        $builder->setParameter('yiggle_form_wizard.theme.page_template', $config['theme']['page_template']);
        foreach (['honeypot', 'min_seconds', 'max_completions', 'interval'] as $option) {
            $builder->setParameter('yiggle_form_wizard.spam_protection.' . $option, $config['spam_protection'][$option]);
        }
        $builder->setParameter('yiggle_form_wizard.payment.mollie.enabled', $config['payment']['mollie']['enabled']);
        $builder->setParameter('yiggle_form_wizard.payment.mollie.api_key', $config['payment']['mollie']['api_key']);
        $builder->setParameter(
            'yiggle_form_wizard.payment.mollie.webhook_url_base',
            $config['payment']['mollie']['webhook_url_base']
        );

        $builder->registerAttributeForAutoconfiguration(
            AsPaymentProvider::class,
            static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
                $definition->addTag('yiggle_form_wizard.payment_provider', [
                    'alias' => $attribute->alias,
                ]);
            }
        );

        $builder->registerAttributeForAutoconfiguration(
            AsWizardFieldType::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag('yiggle_form_wizard.field_type_handler');
            }
        );

        $container->import('../config/services_core.php');

        if (($config['enable_sulu'] ?? true) === true) {
            $container->import('../config/services_sulu.php');
        }

        if (class_exists(\Mollie\Api\MollieApiClient::class)) {
            $container->import('../config/services_mollie.php');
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
                FormWizardKeys::RESOURCE_KEY_SUBMISSIONS => [
                    'routes' => [
                        'list' => 'fw_submissions_list',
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
}
