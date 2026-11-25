<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Infrastructure\Sulu\Metadata;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Metadata\CommerceSubmissionListMetadataVisitor;

final class CommerceSubmissionListMetadataVisitorTest extends TestCase
{
    public function testRemovesTotalColumnAndAwaitingPaymentFilter(): void
    {
        $status = new FieldMetadata('status');
        $status->setFilterTypeParameters([
            'options' => [
                'completed' => 'Completed',
                'awaiting_payment' => 'Awaiting payment',
            ],
        ]);
        $list = new ListMetadata();
        $list->addField(new FieldMetadata('total'));
        $list->addField($status);

        new CommerceSubmissionListMetadataVisitor(new CommerceFeature(false))->visitListMetadata($list, SubmissionAdminKeys::LIST_KEY, 'en');

        self::assertSame(['status'], array_keys($list->getFields()));
        self::assertSame([
            'options' => [
                'completed' => 'Completed',
            ],
        ], $status->getFilterTypeParameters());
    }
}
