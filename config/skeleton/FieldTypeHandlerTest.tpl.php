<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotBlank;
use <?= $handler_class ?>;

final class <?= $class_name ?> extends TestCase
{
    public function testKey(): void
    {
        self::assertSame('<?= $key ?>', (new <?= $handler_short ?>())->getKey());
    }

    public function testRequiredFieldIsNotBlank(): void
    {
        $constraints = (new <?= $handler_short ?>())->getConstraints(['required' => true]);

        self::assertNotEmpty(array_filter($constraints, static fn (object $constraint): bool => $constraint instanceof NotBlank));
    }

    public function testBuildsFormOptionsFromConfig(): void
    {
        $options = (new <?= $handler_short ?>())->buildSymfonyOptions(['required' => true, 'placeholder' => 'Example']);

        self::assertTrue($options['required']);
        self::assertSame('Example', $options['attr']['placeholder']);
    }
}
