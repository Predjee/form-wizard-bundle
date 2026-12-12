<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Application\Mail;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailContextProvider;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\Submissions;

final class PaymentMailContextProviderTest extends TestCase
{
    public function testThePaymentStatusVariableReadsAsTheEditorWroteItInTheMailLanguage(): void
    {
        $form = new Form('form');
        $settings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00'));
        $submission = Submissions::make($form, 'ref-1', status: SubmissionStatus::Completed, totalMinor: 1000);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);

        $translator = new Translator('nl');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', \dirname(__DIR__, 5) . '/translations/yiggle_hive.nl.yaml', 'nl', 'yiggle_hive');
        $provider = new PaymentMailContextProvider(InMemorySubmissionPayments::with($payment), PaymentProfiles::charges($settings), $translator);

        self::assertSame([
            'payment_status' => 'Betaald',
            'betaalstatus' => 'Betaald',
        ], $provider->variables($form, $submission, new Receipt([], 1000)));
    }
}
