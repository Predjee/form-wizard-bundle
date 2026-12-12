<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;

/**
 * @phpstan-require-extends \Yiggle\Hive\Tests\Functional\FunctionalTestCase
 */
trait OpensFormPreview
{
    private const string PATH = '/_hive/form-preview/preview-form';

    private function openPreview(): void
    {
        $this->client->request('GET', $this->signer()->sign('http://localhost' . self::PATH, time() + 300));
        self::assertResponseRedirects(self::PATH, 303);
    }

    private function signer(): UriSigner
    {
        $signer = static::getContainer()->get('yiggle_hive.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);

        return $signer;
    }

    private function createWizard(?string $locale = null): void
    {
        $this->client->disableReboot();
        $form = new Form('preview-form');
        $form->rename('Preview wizard');
        $form->changeLocale($locale);
        $form->unpublish();
        $form->changeMailSettings($form->getMailSettings()->withFromEmail('office@example.test'));
        $step = new Step('contact');
        $step->retitle('Contact');
        $form->addStep($step);

        $field = new Field('email-field');
        $field->rename('email');
        $field->relabel('Email');
        $field->changeType('email');
        $field->configure([
            'required' => true,
        ]);
        $step->addStepField(new StepField($step, $field, 'contact-email'));
        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->flush();
    }
}
