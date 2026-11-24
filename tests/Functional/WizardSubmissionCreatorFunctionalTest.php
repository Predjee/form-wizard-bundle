<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Service\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

final class WizardSubmissionCreatorFunctionalTest extends FunctionalTestCase
{
    public function testItCreatesAndPersistsSubmission(): void
    {
        $wizard = new WizardForm('wizard-1');
        $wizard->setTitle('Test');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));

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
        self::assertArrayHasKey('noPaymentRequired', $result);

        $uuid = $result['submission']->getUuid();

        $this->em->clear();
        $saved = $this->em->find(WizardSubmission::class, $uuid);

        self::assertNotNull($saved);
        self::assertSame('EUR', $saved->getCurrency());
        // A free form completes straight away, without any payment attempt.
        self::assertSame(SubmissionStatus::Completed, $saved->getStatus());
        self::assertNotNull($saved->getCompletedAt());
        self::assertSame([], $saved->getPayments());
    }

    public function testItDoesNotUseAnExternalReturnUrlFromTheSession(): void
    {
        $wizard = new WizardForm('wizard-external-return');
        $wizard->setTitle('Test');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));
        $this->em->persist($wizard);
        $this->em->flush();

        $session = new Session(new MockArraySessionStorage());
        $session->set('fw_return_to_wizard-external-return', 'https://evil.tld/phishing');
        $request = Request::create('https://example.com/_wizard/wizard-external-return', 'POST');
        $request->setSession($session);

        /** @var RequestStack $requestStack */
        $requestStack = static::getContainer()->get(RequestStack::class);
        $requestStack->push($request);

        try {
            /** @var WizardSubmissionCreator $creator */
            $creator = static::getContainer()->get(WizardSubmissionCreator::class);
            $result = $creator->create($wizard, new WizardFlowData(), 'EUR');
        } finally {
            $requestStack->pop();
        }

        self::assertNull($result['submission']->getReturnUrl());
    }
}
