<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Payment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

final class PaymentConfigurationTest extends TestCase
{
    public function testMollieEnabledWithoutApiKeyIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"yiggle_form_wizard.commerce.payment.mollie.api_key" is empty');

        $this->load(true, [
            'mollie' => [
                'enabled' => true,
                'api_key' => ' ',
            ],
        ]);
    }

    #[DataProvider('fakeProviderCases')]
    public function testFakeProviderRegistration(bool $debug, ?bool $enabled, bool $expected): void
    {
        $payment = $enabled === null ? [] : [
            'fake' => [
                'enabled' => $enabled,
            ],
        ];

        self::assertSame($expected, $this->load($debug, $payment)->hasDefinition(FakePaymentProvider::class));
    }

    #[IgnoreDeprecations]
    public function testLegacyPaymentKeyStillConfiguresPayments(): void
    {
        $builder = $this->loadConfig(false, [
            'payment' => [
                'mollie' => [
                    'api_key' => 'test_key',
                ],
            ],
        ]);

        self::assertTrue($builder->getParameter('yiggle_form_wizard.payment.mollie.enabled'));
        self::assertSame('test_key', $builder->getParameter('yiggle_form_wizard.payment.mollie.api_key'));
    }

    public function testCommerceIsEnabledByDefaultAndHoldsForPayment(): void
    {
        $builder = $this->load(false, []);

        self::assertTrue($builder->getParameter('yiggle_form_wizard.commerce.enabled'));
        self::assertSame(PaymentCompletionGate::class, (string) $builder->getAlias(CompletionGateInterface::class));
    }

    public function testDisabledCommerceCompletesDirectly(): void
    {
        $builder = $this->loadConfig(false, [
            'commerce' => [
                'enabled' => false,
            ],
        ]);

        self::assertFalse($builder->getParameter('yiggle_form_wizard.commerce.enabled'));
        self::assertSame(DirectCompletionGate::class, (string) $builder->getAlias(CompletionGateInterface::class));
    }

    /**
     * @return iterable<string, array{bool, ?bool, bool}>
     */
    public static function fakeProviderCases(): iterable
    {
        yield 'debug by default' => [true, null, true];
        yield 'not in production by default' => [false, null, false];
        yield 'explicitly enabled in production' => [false, true, true];
        yield 'explicitly disabled in debug' => [true, false, false];
    }

    /**
     * @param array<string, mixed> $payment
     */
    private function load(bool $debug, array $payment): ContainerBuilder
    {
        return $this->loadConfig($debug, [
            'commerce' => [
                'payment' => $payment,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loadConfig(bool $debug, array $config): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', $debug);
        $builder->setParameter('kernel.environment', $debug ? 'dev' : 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 5));
        $builder->setParameter('kernel.bundles', []);
        $builder->setParameter('kernel.bundles_metadata', []);

        $extension = new YiggleFormWizardBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([[
            'enable_sulu' => false,
        ] + $config], $builder);

        return $builder;
    }
}
