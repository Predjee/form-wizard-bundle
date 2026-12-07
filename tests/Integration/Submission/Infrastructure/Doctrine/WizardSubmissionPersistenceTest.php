<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;

final class WizardSubmissionPersistenceTest extends IntegrationTestCase
{
    public function testItPersistsSubmissionAndLinksToForm(): void
    {
        $form = new WizardForm('f1');
        $form->setTitle('Form');

        $sub = new WizardSubmission('s1');
        $sub->setForm($form);
        $sub->setData([
            'step-1' => [
                'email' => 'x@y.com',
            ],
        ]);

        $this->em->persist($form);
        $this->em->persist($sub);
        $this->em->flush();
        $this->em->clear();

        $found = $this->em->find(WizardSubmission::class, 's1');
        self::assertNotNull($found);
        self::assertSame('f1', $found->getForm()->getUuid());
    }
}
