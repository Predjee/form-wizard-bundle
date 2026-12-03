<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * A page with a two-step wizard behind Symfony's session listener (ADR 018).
 */
abstract class FormPageHttpCacheTestCase extends FunctionalTestCase
{
    protected const string PAGE = '/test-cached-page/wizard-cache';

    protected function postFirstStep(): Response
    {
        $crawler = $this->client->request('GET', self::PAGE);
        $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'wizard_flow[step-contact][name]' => 'Ada',
        ]));

        return $this->client->getResponse();
    }

    protected function assertShared(Response $response): void
    {
        self::assertSame([], $response->headers->getCookies(), 'The first view starts a session.');
        self::assertTrue($response->headers->hasCacheControlDirective('public'), (string) $response->headers->get('Cache-Control'));
        self::assertSame('3600', $response->headers->getCacheControlDirective('s-maxage'));
    }

    protected function assertPrivate(Response $response): void
    {
        self::assertTrue($response->headers->hasCacheControlDirective('private'), (string) $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    protected function createWizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('wizard-cache');
        $wizard->setTitle('Cached wizard');
        foreach ([
            'contact' => 'name',
            'extra' => 'note',
        ] as $stepKey => $name) {
            $step = new WizardStep('step-' . $stepKey);
            $step->setTitle(ucfirst($stepKey));
            $wizard->addStep($step);
            $field = new WizardField('field-' . $name);
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType('text');
            $step->addStepField(new WizardStepField($step, $field, 'step-field-' . $name));
            $this->em->persist($field);
        }
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
