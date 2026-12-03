<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\Confirmation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationDelivery;
use Yiggle\FormWizardBundle\Mail\Application\Port\ConfirmationMailerInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\InMemorySentMailLog;

#[CoversClass(ConfirmationDelivery::class)]
final class ConfirmationDeliveryTest extends TestCase
{
    private InMemorySentMailLog $log;

    /**
     * @var list<string>
     */
    private array $sent = [];

    private ?string $failOn = null;

    protected function setUp(): void
    {
        $this->log = new InMemorySentMailLog();
    }

    public function testSendsBothMailsAndMarksThemSent(): void
    {
        self::assertTrue($this->delivery()->deliver($this->submission()));

        self::assertSame(['admin', 'customer'], $this->sent);
        self::assertTrue($this->log->isSent(ConfirmationDelivery::ADMIN_TYPE));
        self::assertTrue($this->log->isSent(ConfirmationDelivery::CUSTOMER_TYPE));
    }

    public function testSendsNothingTwice(): void
    {
        $this->delivery()->deliver($this->submission());

        self::assertFalse($this->delivery()->deliver($this->submission()));
        self::assertSame(['admin', 'customer'], $this->sent);
    }

    public function testARetryAfterTheCustomerMailFailedSendsOnlyTheCustomerMail(): void
    {
        $this->failOn = 'customer';
        try {
            $this->delivery()->deliver($this->submission());
            self::fail('The failure must reach the queue, so the message is retried.');
        } catch (\RuntimeException) {
        }
        self::assertFalse($this->log->isClaimed(ConfirmationDelivery::CUSTOMER_TYPE));

        $this->failOn = null;
        self::assertTrue($this->delivery()->deliver($this->submission()));

        self::assertSame(['admin', 'customer'], $this->sent);
    }

    public function testAClaimLeftByACrashedWorkerIsSentByARetryOnceItIsStale(): void
    {
        $this->log->claim($this->submission(), ConfirmationDelivery::ADMIN_TYPE);
        $this->log->claim($this->submission(), ConfirmationDelivery::CUSTOMER_TYPE);
        self::assertFalse($this->log->isSent(ConfirmationDelivery::CUSTOMER_TYPE));

        self::assertFalse($this->delivery()->deliver($this->submission()));
        self::assertSame([], $this->sent);

        $this->log->expireClaims();
        self::assertTrue($this->delivery()->deliver($this->submission()));

        self::assertSame(['admin', 'customer'], $this->sent);
        self::assertTrue($this->log->isSent(ConfirmationDelivery::CUSTOMER_TYPE));
    }

    private function delivery(): ConfirmationDelivery
    {
        $mailer = $this->createStub(ConfirmationMailerInterface::class);
        $mailer->method('sendAdminMail')->willReturnCallback(fn () => $this->send('admin'));
        $mailer->method('sendCustomerConfirmation')->willReturnCallback(fn () => $this->send('customer'));

        return new ConfirmationDelivery($this->log, $mailer);
    }

    private function send(string $mail): void
    {
        if ($this->failOn === $mail) {
            throw new \RuntimeException('SMTP down');
        }
        $this->sent[] = $mail;
    }

    private function submission(): WizardSubmissionInterface
    {
        return $this->createStub(WizardSubmissionInterface::class);
    }
}
