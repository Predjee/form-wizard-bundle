<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\UserInterface\Discount;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Discount\DiscountCodeCheck;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryDiscountCodes;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;

final class DiscountCodeCheckTest extends TestCase
{
    private WizardForm $form;

    private DiscountCodeCheck $check;

    protected function setUp(): void
    {
        $this->form = new WizardForm('form');
        $resolver = new DiscountResolver(
            new InMemoryDiscountCodes(new DiscountCode()->setCode('SPRING')->setValue(10)),
            new MockClock('2026-06-01 12:00:00'),
            InMemoryFormPaymentSettings::with($this->form, new PaymentSettings(discountCodesEnabled: true)),
        );

        $request = Request::create('/', server: [
            'REMOTE_ADDR' => '10.0.0.1',
        ]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = new RequestStack();
        $requests->push($request);

        $this->check = new DiscountCodeCheck($resolver, new AttemptLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore())), $requests, maxAttempts: 2, interval: 3600);
    }

    public function testCheckingTheSameUnknownCodeAgainCountsOnce(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertNull($this->check->usable($this->form, 'NOPE'));
        }
        self::assertFalse($this->check->isLimited());

        $this->check->usable($this->form, 'NOPE2');
        self::assertTrue($this->check->isLimited());
    }

    public function testAWorkingCodeDoesNotUseUpAnAttempt(): void
    {
        $this->check->usable($this->form, 'NOPE');
        for ($i = 0; $i < 3; ++$i) {
            self::assertNotNull($this->check->usable($this->form, 'SPRING'));
        }

        self::assertFalse($this->check->isLimited());
    }

    public function testNoCodeIsLookedUpOnceTheAttemptsAreUsedUp(): void
    {
        $this->check->usable($this->form, 'NOPE1');
        $this->check->usable($this->form, 'NOPE2');

        self::assertNull($this->check->usable($this->form, 'SPRING'));
    }

    public function testPreviewKeepsWorkingCodesAndDropsUnknownCodesAndPostedSnapshots(): void
    {
        $filtered = $this->check->withoutRejectedCodes($this->form, [
            'a' => [
                DiscountResolver::CODE_FIELD => 'SPRING',
            ],
            'b' => [
                DiscountResolver::CODE_FIELD => 'NOPE',
                'name' => 'Ada',
            ],
            'c' => [
                DiscountResolver::SNAPSHOT => [
                    'code' => 'FORGED',
                    'type' => 'percent',
                    'value' => 100,
                ],
            ],
        ]);

        self::assertSame([
            'a' => [
                DiscountResolver::CODE_FIELD => 'SPRING',
            ],
            'b' => [
                'name' => 'Ada',
            ],
            'c' => [],
        ], $filtered);
    }

    public function testPreviewDropsEvenAWorkingCodeOnceLimited(): void
    {
        $this->check->usable($this->form, 'NOPE1');
        $this->check->usable($this->form, 'NOPE2');

        self::assertSame([
            'a' => [],
        ], $this->check->withoutRejectedCodes($this->form, [
            'a' => [
                DiscountResolver::CODE_FIELD => 'SPRING',
            ],
        ]));
    }
}
