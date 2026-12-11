<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Maker;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotBlank;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * The makers only pass variables to these templates; what can break is the generated code drifting away
 * from the contracts it implements. Render each skeleton, parse it and load the generated class.
 */
final class SkeletonTemplateTest extends TestCase
{
    private const string SKELETON = __DIR__ . '/../../../../../config/skeleton/';

    private const string NAMESPACE = 'Yiggle\\Hive\\Tests\\Generated';

    public function testFieldTypeHandlerSkeletonImplementsTheContract(): void
    {
        $class = $this->load('FieldTypeHandler.tpl.php', 'RatingFieldTypeHandler', [
            'key' => 'rating',
        ]);

        $attributes = new \ReflectionClass($class)->getAttributes(AsFieldType::class);
        self::assertCount(1, $attributes);
        self::assertSame('rating', $attributes[0]->newInstance()->key);

        $handler = new $class();
        self::assertInstanceOf(FieldTypeHandlerInterface::class, $handler);
        self::assertInstanceOf(WebsiteFieldTypeInterface::class, $handler);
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
            'namespace' => 'App\\Tests\\HiveForm\\FieldType',
            'class_name' => 'RatingFieldTypeHandlerTest',
            'handler_class' => 'App\\HiveForm\\FieldType\\RatingFieldTypeHandler',
            'handler_short' => 'RatingFieldTypeHandler',
            'key' => 'rating',
        ]);

        self::assertNotEmpty(token_get_all($code, \TOKEN_PARSE));
        self::assertStringContainsString('namespace App\\Tests\\HiveForm\\FieldType;', $code);
        self::assertStringContainsString('use App\\HiveForm\\FieldType\\RatingFieldTypeHandler;', $code);
        self::assertStringContainsString("self::assertSame('rating', RatingFieldTypeHandler::KEY);", $code);
    }

    public function testPaymentProviderSkeletonImplementsTheContract(): void
    {
        $class = $this->load('PaymentProvider.tpl.php', 'StripePaymentProvider', [
            'alias' => 'stripe',
        ]);

        $attributes = new \ReflectionClass($class)->getAttributes(AsPaymentProvider::class);
        self::assertCount(1, $attributes);
        self::assertSame('stripe', $attributes[0]->newInstance()->alias);

        $provider = new $class();
        self::assertInstanceOf(PaymentProviderInterface::class, $provider);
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

            $file = tempnam(sys_get_temp_dir(), 'hive_skeleton_');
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
