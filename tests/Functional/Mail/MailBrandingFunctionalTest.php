<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Mail;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Mail\Application\Branding\ResolvedMailBranding;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Mail\TestAdminMailRecipient;

final class MailBrandingFunctionalTest extends FunctionalTestCase
{
    public function testHtmlMailUsesTheBranding(): void
    {
        $html = $this->render('html', new ResolvedMailBranding('#ff6600', 'https://example.test/logo.png', "Walking club\nUtrecht", '', ''));

        self::assertStringContainsString('background-color:#ff6600', $html);
        self::assertStringContainsString('<img src="https://example.test/logo.png"', $html);
        self::assertStringContainsString("Walking club<br />\nUtrecht", $html);
        self::assertStringNotContainsString('#a3c644', $html);
        self::assertStringNotContainsString('Yiggle', $html);
    }

    public function testWithoutFooterTextTheSenderIsShown(): void
    {
        $html = $this->render('html', new ResolvedMailBranding('#0f172a', null, null, '', ''));

        self::assertStringContainsString('&copy; ' . date('Y') . ' Walking club', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testPlainTextVersion(): void
    {
        $text = $this->render('txt', new ResolvedMailBranding('#0f172a', null, 'Footer & more', '', ''));

        self::assertStringContainsString("Registration\n\nHello Ann & Bob", $text);
        self::assertStringContainsString('Name: Ann', $text);
        self::assertStringContainsString('Reference: ref-1', $text);
        self::assertStringContainsString('Footer & more', $text);
        self::assertStringNotContainsString('<', $text);
    }

    public function testTestMailSendsBothMailsToTheEditor(): void
    {
        $this->client->disableReboot();
        $form = new WizardForm('test-mail-form');
        $form->setTitle('Walk');
        $form->setMailSettings($form->getMailSettings()->withFromEmail('office@example.test'));
        $form->setMailSettings($form->getMailSettings()->withSubject('Registration of {{name}}'));
        $form->setMailSettings($form->getMailSettings()->withMailBranding(new MailBranding('#ff6600')));
        $step = new WizardStep('contact');
        $form->addStep($step);
        $field = new WizardField('name-field');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->flush();

        $this->client->request('POST', '/admin/api/fw/forms/test-mail-form/test-mail');

        self::assertResponseIsSuccessful();
        self::assertEmailCount(2);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertSame('editor@example.test', $mail->getTo()[0]->getAddress());
        self::assertSame('[Test] Registration of Example Name', $mail->getSubject());
        self::assertStringContainsString('#ff6600', (string) $mail->getHtmlBody());
        self::assertNotEmpty($mail->getTextBody());
    }

    public function testTestMailNeedsAnAddress(): void
    {
        $this->client->disableReboot();
        $form = new WizardForm('test-mail-form');
        $form->setTitle('Walk');
        $this->em->persist($form);
        $this->em->flush();
        $recipient = self::getContainer()->get(TestAdminMailRecipient::class);
        self::assertInstanceOf(TestAdminMailRecipient::class, $recipient);
        $recipient->email = null;

        $this->client->request('POST', '/admin/api/fw/forms/test-mail-form/test-mail');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEmailCount(0);
    }

    private function render(string $format, ResolvedMailBranding $branding): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $wizard = new WizardForm('branded');
        $wizard->setTitle('Registration');

        return $twig->render('@YiggleFormWizard/mail/emails/wizard_mail.' . $format . '.twig', [
            'wizard' => $wizard,
            'branding' => $branding,
            'senderName' => 'Walking club',
            'fields' => [[
                'label' => 'Name',
                'value' => 'Ann',
                'width' => 12,
            ]],
            'introText' => '<p>Hello Ann &amp; Bob</p>',
            'introPlain' => 'Hello Ann & Bob',
            'showData' => true,
            'receipt' => null,
            'currency' => 'EUR',
            'reference' => 'ref-1',
            'paymentStatus' => 'completed',
        ]);
    }
}
