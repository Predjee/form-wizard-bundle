<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Mail;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * ADR 001 enforcement: a mail sent outside the frontend request uses the form's locale, not the default one.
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

    private function form(?string $locale): WizardForm
    {
        $form = new WizardForm('locale-form');
        $form->setTitle('Inschrijving');
        $form->setLocale($locale);
        $form->setMailSettings($form->getMailSettings()
            ->withFromEmail('office@example.test')
            ->withCustomerEmailToField('email')
            ->withIncludeFormCopyInCustomerMail(true));
        $step = new WizardStep('contact');
        $form->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('E-mail');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));

        return $form;
    }
}
