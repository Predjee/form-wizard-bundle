<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * A page with a two-step wizard behind Symfony's session listener.
 */
abstract class FormPageHttpCacheTestCase extends FunctionalTestCase
{
    protected const string PAGE = '/test-cached-page/wizard-cache';

    protected function postFirstStep(): Response
    {
        $crawler = $this->client->request('GET', self::PAGE);
        $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'hive_flow[step-contact][name]' => 'Ada',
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
        $hiveForm = new Form('wizard-cache');
        $hiveForm->rename('Cached wizard');
        foreach ([
            'contact' => 'name',
            'extra' => 'note',
        ] as $stepKey => $name) {
            $step = new Step('step-' . $stepKey);
            $step->retitle(ucfirst($stepKey));
            $hiveForm->addStep($step);
            $field = new Field('field-' . $name);
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType('text');
            $step->addStepField(new StepField($step, $field, 'step-field-' . $name));
            $this->em->persist($field);
        }
        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
