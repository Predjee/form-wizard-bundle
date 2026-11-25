<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;

final class WizardSubmissionCreatorFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testItCreatesAndPersistsSubmission(): void
    {
        $wizard = new WizardForm('wizard-1');
        $wizard->setTitle('Test');

        $this->em->persist($wizard);
        $this->em->flush();

        $data = new WizardFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        /** @var WizardSubmissionCreator $creator */
        $creator = static::getContainer()->get(WizardSubmissionCreator::class);

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertArrayHasKey('submission', $result);
        self::assertArrayHasKey('held', $result);

        $uuid = $result['submission']->getUuid();

        $this->em->clear();
        $saved = $this->em->find(WizardSubmission::class, $uuid);

        self::assertNotNull($saved);
        self::assertSame('EUR', $saved->getCurrency());
        // A free form completes straight away, without any payment attempt.
        self::assertSame(SubmissionStatus::Completed, $saved->getStatus());
        self::assertNotNull($saved->getCompletedAt());
        self::assertSame([], $this->payments()->paymentsOf($saved));
    }

    public function testItStoresTheGivenReturnUrl(): void
    {
        $wizard = new WizardForm('wizard-return');
        $wizard->setTitle('Test');
        $this->em->persist($wizard);
        $this->em->flush();

        /** @var WizardSubmissionCreator $creator */
        $creator = static::getContainer()->get(WizardSubmissionCreator::class);
        $result = $creator->create($wizard, new WizardFlowData(), 'EUR', 'https://example.com/pagina');

        self::assertSame('https://example.com/pagina', $result['submission']->getReturnUrl());
    }
}
