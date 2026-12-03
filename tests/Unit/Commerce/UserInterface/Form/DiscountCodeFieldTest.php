<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\UserInterface\Form;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Discount\DiscountCodeCheck;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Form\DiscountCodeField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryDiscountCodes;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;

final class DiscountCodeFieldTest extends TestCase
{
    private const string INVALID = 'yiggle_form_wizard.commerce.validation.discount_invalid';

    private const string RATE_LIMITED = 'yiggle_form_wizard.commerce.validation.discount_rate_limited';

    private AttemptLimiter $limiter;

    protected function setUp(): void
    {
        $this->limiter = new AttemptLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
    }

    public function testValidAndEmptyCodesPass(): void
    {
        self::assertSame([], $this->violations('spring'));
        self::assertSame([], $this->violations(''));
        self::assertSame([], $this->violations(null));
    }

    public function testUnknownExpiredAndUnavailableCodesShareOneMessage(): void
    {
        self::assertSame([self::INVALID], $this->violations('NOPE'));
        self::assertSame([self::INVALID], $this->violations('EXPIRED'));
        self::assertSame([self::INVALID], $this->violations('OTHERFORM'));
    }

    public function testTryingTooManyCodesIsRateLimited(): void
    {
        self::assertSame([self::INVALID], $this->violations('NOPE1', maxAttempts: 2));
        self::assertSame([self::INVALID], $this->violations('NOPE2', maxAttempts: 2));
        self::assertSame([self::RATE_LIMITED], $this->violations('NOPE3', maxAttempts: 2));
        // Once limited, even a valid code is refused until the window ends.
        self::assertSame([self::RATE_LIMITED], $this->violations('SPRING', maxAttempts: 2));
    }

    public function testValidCodesDoNotCountAsAttempts(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            self::assertSame([], $this->violations('SPRING', maxAttempts: 1));
        }
        self::assertSame([self::INVALID], $this->violations('NOPE', maxAttempts: 1));
    }

    public function testAttemptsAreCountedPerIp(): void
    {
        self::assertSame([self::INVALID], $this->violations('NOPE', maxAttempts: 1, ip: '10.0.0.1'));
        self::assertSame([self::RATE_LIMITED], $this->violations('NOPE', maxAttempts: 1, ip: '10.0.0.1'));
        self::assertSame([self::INVALID], $this->violations('NOPE', maxAttempts: 1, ip: '10.0.0.2'));
    }

    /**
     * @return list<string>
     */
    private function violations(mixed $code, int $maxAttempts = 10, string $ip = '10.0.0.1'): array
    {
        $form = new WizardForm('form');

        $resolver = new DiscountResolver(new InMemoryDiscountCodes(
            new DiscountCode()->setCode('SPRING')->setValue(10),
            new DiscountCode()->setCode('EXPIRED')->setValue(10)->setValidUntil(new \DateTimeImmutable('2026-05-31')),
            new DiscountCode()->setCode('OTHERFORM')->setValue(10)->setForms(['other']),
        ), new MockClock('2026-06-01 12:00:00'), InMemoryFormPaymentSettings::with($form, new PaymentSettings(discountCodesEnabled: true)));

        $requests = new RequestStack();
        $requests->push(Request::create('/', server: [
            'REMOTE_ADDR' => $ip,
        ]));

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $field = new DiscountCodeField($resolver, new DiscountCodeCheck($resolver, $this->limiter, $requests, $maxAttempts, 3600), $translator);
        $definition = $field->definition($form);
        self::assertNotNull($definition);
        $options = $definition[1];
        self::assertIsArray($options['constraints']);
        /** @var list<Constraint> $constraints */
        $constraints = $options['constraints'];

        $messages = [];
        foreach (Validation::createValidator()->validate($code, $constraints) as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
