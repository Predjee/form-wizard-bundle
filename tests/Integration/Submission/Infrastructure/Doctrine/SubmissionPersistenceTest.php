<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;

final class SubmissionPersistenceTest extends IntegrationTestCase
{
    public function testItPersistsSubmissionAndLinksToForm(): void
    {
        $form = new Form('f1');
        $form->rename('Form');

        $sub = new Submission($form, 's1');
        $sub->recordAnswers([
            'step-1' => [
                'email' => 'x@y.com',
            ],
        ], SearchText::none(), AnswerKeys::none());

        $this->em->persist($form);
        $this->em->persist($sub);
        $this->em->flush();
        $this->em->clear();

        $found = $this->em->find(Submission::class, 's1');
        self::assertNotNull($found);
        self::assertSame('f1', $found->getForm()->getUuid());
    }
}
