<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Notification;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Notification\Application\Mail\Port\CustomerMailerInterface;
use Yiggle\Hive\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * A mail sent outside the frontend request uses the form's locale, not the default one.
 */
final class FormLocaleMailFunctionalTest extends FunctionalTestCase
{
    public function testConfirmationMailUsesTheFormLocale(): void
    {
        $container = self::getContainer();
        $locales = $container->get(LocaleSwitcher::class);
        self::assertInstanceOf(LocaleSwitcher::class, $locales);
        self::assertSame('en', $locales->getLocale());

        $samples = $container->get(SampleSubmissionFactory::class);
        self::assertInstanceOf(SampleSubmissionFactory::class, $samples);
        $mailer = $container->get(CustomerMailerInterface::class);
        self::assertInstanceOf(CustomerMailerInterface::class, $mailer);

        self::assertTrue($mailer->sendCustomerMail($samples->create($this->form('nl'), 'ann@example.test', null)));

        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertStringContainsString('Ingevulde gegevens', (string) $mail->getHtmlBody());
        self::assertStringNotContainsString('Submitted data', (string) $mail->getHtmlBody());
        self::assertStringContainsString('Ingevulde gegevens', (string) $mail->getTextBody());
        self::assertSame('en', $locales->getLocale());
    }

    public function testFormWithoutLocaleUsesTheDefaultLocale(): void
    {
        $container = self::getContainer();
        $samples = $container->get(SampleSubmissionFactory::class);
        self::assertInstanceOf(SampleSubmissionFactory::class, $samples);
        $mailer = $container->get(CustomerMailerInterface::class);
        self::assertInstanceOf(CustomerMailerInterface::class, $mailer);

        self::assertTrue($mailer->sendCustomerMail($samples->create($this->form(null), 'ann@example.test', null)));

        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertStringContainsString('Submitted data', (string) $mail->getHtmlBody());
    }

    private function form(?string $locale): Form
    {
        $form = new Form('locale-form');
        $form->rename('Inschrijving');
        $form->changeLocale($locale);
        $form->changeMailSettings($form->getMailSettings()
            ->withFromEmail('office@example.test')
            ->withCustomerEmailToField('email')
            ->withIncludeFormCopyInCustomerMail(true));
        $step = new Step('contact');
        $form->addStep($step);
        $field = new Field('email-field');
        $field->rename('email');
        $field->relabel('E-mail');
        $field->changeType('email');
        $step->addStepField(new StepField($step, $field));

        return $form;
    }
}
