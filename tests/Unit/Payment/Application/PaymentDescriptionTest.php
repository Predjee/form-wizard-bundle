<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Application;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Application\PaymentDescription;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class PaymentDescriptionTest extends TestCase
{
    public function testTheDescriptionIsTheFormTitleAndTheReferenceInTheFormsLanguage(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'yiggle_hive.commerce.payment.description' => 'Order %reference%',
        ], 'en', 'yiggle_hive');
        $translator->addResource('array', [
            'yiggle_hive.commerce.payment.description' => '%form% %reference%',
        ], 'nl', 'yiggle_hive');
        $submission = new Submission(new Form()->rename('Avondvierdaagse 2027')->changeLocale('nl'));

        self::assertSame('Avondvierdaagse 2027 ' . $submission->getReference(), new PaymentDescription($translator)->for($submission));
    }
}
