<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Maker;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotBlank;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Infrastructure\Commerce\Payment\Attribute\AsPaymentProvider;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

/**
 * The makers only pass variables to these templates; what can break is the generated code drifting away
 * from the contracts it implements. Render each skeleton, parse it and load the generated class.
 */
final class SkeletonTemplateTest extends TestCase
{
    private const string SKELETON = __DIR__ . '/../../../config/skeleton/';

    private const string NAMESPACE = 'Yiggle\\FormWizardBundle\\Tests\\Generated';

    public function testFieldTypeHandlerSkeletonImplementsTheContract(): void
    {
        $class = $this->load('FieldTypeHandler.tpl.php', 'RatingFieldTypeHandler', [
            'key' => 'rating',
        ]);

        self::assertNotEmpty(new \ReflectionClass($class)->getAttributes(AsWizardFieldType::class));

        $handler = new $class();
        self::assertInstanceOf(WizardFieldTypeHandlerInterface::class, $handler);
        self::assertSame('rating', $handler->getKey());
        self::assertNotEmpty(array_filter(
            $handler->getConstraints([
                'required' => true,
            ]),
            static fn (object $constraint): bool => $constraint instanceof NotBlank,
        ));
        self::assertSame('Example', $handler->buildSymfonyOptions([
            'placeholder' => 'Example',
        ])['attr']['placeholder']);
    }

    public function testFieldTypeHandlerTestSkeletonIsValidPhpForTheHandler(): void
    {
        $code = $this->render('FieldTypeHandlerTest.tpl.php', [
            'namespace' => 'App\\Tests\\FormWizard\\FieldType',
            'class_name' => 'RatingFieldTypeHandlerTest',
            'handler_class' => 'App\\FormWizard\\FieldType\\RatingFieldTypeHandler',
            'handler_short' => 'RatingFieldTypeHandler',
            'key' => 'rating',
        ]);

        self::assertNotEmpty(token_get_all($code, \TOKEN_PARSE));
        self::assertStringContainsString('namespace App\\Tests\\FormWizard\\FieldType;', $code);
        self::assertStringContainsString('use App\\FormWizard\\FieldType\\RatingFieldTypeHandler;', $code);
        self::assertStringContainsString("self::assertSame('rating', (new RatingFieldTypeHandler())->getKey());", $code);
    }

    public function testPaymentProviderSkeletonImplementsTheContract(): void
    {
        $class = $this->load('PaymentProvider.tpl.php', 'StripePaymentProvider', [
            'alias' => 'stripe',
        ]);

        $attributes = new \ReflectionClass($class)->getAttributes(AsPaymentProvider::class);
        self::assertCount(1, $attributes);
        self::assertSame([
            'alias' => 'stripe',
        ], $attributes[0]->getArguments());

        $provider = new $class();
        self::assertInstanceOf(PaymentProviderInterface::class, $provider);
        self::assertSame('stripe', $provider->getAlias());
    }

    /**
     * @param array<string, string> $variables
     * @return class-string
     */
    private function load(string $template, string $shortName, array $variables): string
    {
        $class = self::NAMESPACE . '\\' . $shortName;
        if (! class_exists($class, false)) {
            $code = $this->render($template, [
                ...$variables,
                'namespace' => self::NAMESPACE,
                'class_name' => $shortName,
            ]);
            self::assertNotEmpty(token_get_all($code, \TOKEN_PARSE));

            $file = tempnam(sys_get_temp_dir(), 'fw_skeleton_');
            self::assertIsString($file);
            file_put_contents($file, $code);
            try {
                require $file;
            } finally {
                unlink($file);
            }
        }
        self::assertTrue(class_exists($class, false));

        return $class;
    }

    /**
     * @param array<string, string> $variables
     */
    private function render(string $template, array $variables): string
    {
        ob_start();
        (static function (string $__template, array $__variables): void {
            extract($__variables);
            require $__template;
        })(self::SKELETON . $template, $variables);

        return (string) ob_get_clean();
    }
}
