<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Domain\Model\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Domain\Model\Form\AvailabilitySettings;

final class AvailabilitySettingsTest extends TestCase
{
    public function testDefaultsToAlwaysOpenWithoutLimit(): void
    {
        $settings = new AvailabilitySettings();

        self::assertNull($settings->getMaxRegistrations());
        self::assertNull($settings->getOpenUntil());
        self::assertNull($settings->getClosedMessage());
    }

    public function testWithersReturnANewInstanceAndLeaveTheOriginalUntouched(): void
    {
        $original = new AvailabilitySettings();
        $until = new \DateTimeImmutable('2026-06-01 12:00:00');

        $changed = $original
            ->withMaxRegistrations(25)
            ->withOpenUntil($until)
            ->withClosedMessage('<p>Full</p>');

        self::assertNotSame($original, $changed);
        self::assertEquals(new AvailabilitySettings(), $original);
        self::assertSame(25, $changed->getMaxRegistrations());
        self::assertSame($until, $changed->getOpenUntil());
        self::assertSame('<p>Full</p>', $changed->getClosedMessage());
        self::assertNull($changed->withMaxRegistrations(null)->getMaxRegistrations());
    }

    #[DataProvider('invalidCapacities')]
    public function testRejectsACapacityBelowOne(int $capacity): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AvailabilitySettings($capacity);
    }

    #[DataProvider('invalidCapacities')]
    public function testWithMaxRegistrationsRejectsACapacityBelowOne(int $capacity): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AvailabilitySettings()->withMaxRegistrations($capacity);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidCapacities(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }
}
