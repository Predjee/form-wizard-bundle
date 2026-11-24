<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker\MakeWizardPaymentProvider;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * @internal Wires the commerce module into the container, Doctrine and routing. Only the bundle class calls it, so
 * the core never has to know the module exists.
 */
final readonly class CommerceConfigurator
{
    /**
     * Tag => attribute whose value must be unique among the tagged services.
     */
    public const array UNIQUE_TAGGED_KEYS = [
        AsPaymentProvider::TAG => 'alias',
    ];

    private string $bundlePath;

    public function __construct()
    {
        $this->bundlePath = \dirname(__DIR__, 4);
    }

    /**
     * Mapped even while the module is off, so switching it does not make schema tools drop the commerce tables
     * that the bundle migrations create.
     *
     * @return array<string, array<string, bool|string>>
     */
    public function doctrineMappings(): array
    {
        return [
            'YiggleFormWizardBundleCommerce' => [
                'is_bundle' => false,
                'type' => 'attribute',
                'dir' => $this->bundlePath . '/src/Commerce/Domain/Model',
                'prefix' => 'Yiggle\FormWizardBundle\Commerce\Domain\Model',
            ],
        ];
    }

    /**
     * Controller directories per route set of FormWizardRouteLoader.
     *
     * @return array<string, list<string>>
     */
    public function routeDirectories(): array
    {
        return [
            'website' => ['@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Website/'],
            'admin' => ['@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Admin/'],
        ];
    }

    /**
     * @param array<string, mixed> $commerce the processed `yiggle_form_wizard.commerce` config
     */
    public function load(array $commerce, bool $sulu, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{mollie: array{enabled: ?bool, api_key: ?string, webhook_url_base: ?string}, fake: array{enabled: ?bool}} $payment */
        $payment = $commerce['payment'];
        $builder->setParameter(
            'yiggle_form_wizard.payment.mollie.enabled',
            $payment['mollie']['enabled'] ?? trim((string) $payment['mollie']['api_key']) !== '',
        );
        $builder->setParameter('yiggle_form_wizard.payment.mollie.api_key', $payment['mollie']['api_key']);
        $builder->setParameter('yiggle_form_wizard.payment.mollie.webhook_url_base', $payment['mollie']['webhook_url_base']);

        $builder->registerAttributeForAutoconfiguration(
            AsPaymentProvider::class,
            static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
                $definition->addTag(AsPaymentProvider::TAG, [
                    'alias' => $attribute->alias,
                ]);
            }
        );

        $container->import($this->bundlePath . '/config/services_commerce.php');
        $container->services()->alias(CompletionGateInterface::class, PaymentCompletionGate::class);

        if ($sulu) {
            $container->import($this->bundlePath . '/config/services_commerce_sulu.php');
        }

        if ($payment['fake']['enabled'] ?? (bool) $builder->getParameter('kernel.debug')) {
            $container->services()
                ->set(FakePaymentProvider::class)
                ->autowire()
                ->arg('$uriSigner', service('yiggle_form_wizard.uri_signer'))
                ->tag(AsPaymentProvider::TAG, [
                    'alias' => FakePaymentProvider::ALIAS,
                ]);
        }

        if (class_exists(\Mollie\Api\MollieApiClient::class)) {
            $container->import($this->bundlePath . '/config/services_mollie.php');
        }

        if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
            $container->services()->set(MakeWizardPaymentProvider::class)->tag('maker.command');
        }
    }
}
