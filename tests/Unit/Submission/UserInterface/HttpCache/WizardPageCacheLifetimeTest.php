<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\HttpCache;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityCounterInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\WizardPageCacheLifetime;

final class WizardPageCacheLifetimeTest extends TestCase
{
    private const string NOW = '2026-12-03 12:00:00';

    private const int TEMPLATE_LIFETIME = 86400;

    public function testAFormWithoutLimitsKeepsTheTemplateLifetime(): void
    {
        self::assertSame(self::TEMPLATE_LIFETIME, $this->limitedLifetime(new WizardForm('form')));
    }

    public function testTheLifetimeEndsWhenTheFormCloses(): void
    {
        self::assertSame(3600, $this->limitedLifetime($this->form(openUntil: '2026-12-03 13:00:00')));
    }

    public function testAClosedFormKeepsTheTemplateLifetime(): void
    {
        self::assertSame(self::TEMPLATE_LIFETIME, $this->limitedLifetime($this->form(openUntil: '2026-12-01 00:00:00')));
    }

    public function testALimitedNumberOfPlacesCapsTheLifetimeToTheReservationTime(): void
    {
        self::assertSame(1800, $this->limitedLifetime($this->form(maxRegistrations: 10, openUntil: '2026-12-10 00:00:00')));
    }

    public function testTheEarlierBoundaryWins(): void
    {
        self::assertSame(600, $this->limitedLifetime($this->form(maxRegistrations: 10, openUntil: '2026-12-03 12:10:00')));
    }

    private function limitedLifetime(WizardForm $form): ?int
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/contact'));
        $lifetimes = new CacheLifetimeRequestStore($requests);
        $lifetimes->setCacheLifetime(self::TEMPLATE_LIFETIME);
        $clock = new MockClock(self::NOW);

        (new WizardPageCacheLifetime(
            $lifetimes,
            new CapacityService($this->createStub(CapacityCounterInterface::class), 30, $clock),
            30,
            $clock,
        ))->limitTo($form);

        return $lifetimes->getCacheLifetime();
    }

    private function form(?int $maxRegistrations = null, ?string $openUntil = null): WizardForm
    {
        $form = new WizardForm('form');
        $form->setAvailabilitySettings(new AvailabilitySettings(
            $maxRegistrations,
            $openUntil !== null ? new \DateTimeImmutable($openUntil) : null,
        ));

        return $form;
    }
}
