<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\UserInterface\OrderSummary;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Yiggle\FormWizardBundle\Commerce\Application\OrderSummary\OrderSummaryNoticeKind;
use Yiggle\FormWizardBundle\Commerce\UserInterface\OrderSummary\PriceChangeWatch;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;

final class PriceChangeWatchTest extends TestCase
{
    public function testTellsOnceThatAPriceChangedSinceTheLastPage(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $wizard = new WizardForm('meals');
        $watch = static fn (int $cents): array => new PriceChangeWatch(self::requests($session))->notices($wizard, self::receipt($cents));

        self::assertSame([], $watch(1800));
        $notices = $watch(2000);
        self::assertCount(1, $notices);
        self::assertSame(OrderSummaryNoticeKind::PriceChanged, $notices[0]->kind);
        self::assertSame([], $watch(2000));
    }

    public function testEveryRenderInOneRequestShowsTheSameNotices(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $wizard = new WizardForm('meals');
        new PriceChangeWatch(self::requests($session))->notices($wizard, self::receipt(1800));

        $watch = new PriceChangeWatch(self::requests($session));
        self::assertCount(1, $watch->notices($wizard, self::receipt(2000)));
        self::assertCount(1, $watch->notices($wizard, self::receipt(2000)));
    }

    public function testAVisitorWithoutASessionGetsNoneStarted(): void
    {
        $request = new Request();
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $requests = new RequestStack();
        $requests->push($request);

        self::assertSame([], new PriceChangeWatch($requests)->notices(new WizardForm('meals'), self::receipt(1800)));
        self::assertFalse($session->isStarted());
    }

    private static function requests(Session $session): RequestStack
    {
        $request = new Request(cookies: [
            $session->getName() => 'visitor',
        ]);
        $request->setSession($session);
        $requests = new RequestStack();
        $requests->push($request);

        return $requests;
    }

    private static function receipt(int $unitCents): WizardReceipt
    {
        return new WizardReceipt([new ReceiptLine('Meal', $unitCents, unitCents: $unitCents, sourceField: 'meal', sourceOption: 'fish')], $unitCents);
    }
}
