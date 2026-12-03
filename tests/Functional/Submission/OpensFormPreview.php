<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

/**
 * @phpstan-require-extends \Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase
 */
trait OpensFormPreview
{
    private const string PATH = '/_wizard/form-preview/preview-form';

    private function openPreview(): void
    {
        $this->client->request('GET', $this->signer()->sign('http://localhost' . self::PATH, time() + 300));
        self::assertResponseRedirects(self::PATH, 303);
    }

    private function signer(): UriSigner
    {
        $signer = static::getContainer()->get('yiggle_form_wizard.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);

        return $signer;
    }

    private function createWizard(?string $locale = null): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('preview-form');
        $wizard->setTitle('Preview wizard');
        $wizard->setLocale($locale);
        $wizard->setPublished(false);
        $wizard->setMailSettings($wizard->getMailSettings()->withFromEmail('office@example.test'));
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('Email');
        $field->setType('email');
        $field->setConfig([
            'required' => true,
        ]);
        $step->addStepField(new WizardStepField($step, $field, 'contact-email'));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
