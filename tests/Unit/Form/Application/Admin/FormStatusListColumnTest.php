<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Admin\FormStatusListColumn;
use Yiggle\Hive\Form\Domain\Model\Form;

final class FormStatusListColumnTest extends TestCase
{
    public function testTheStatusFollowsPublished(): void
    {
        $column = new FormStatusListColumn(new IdentityTranslator());
        $form = new Form('wizard');

        self::assertSame([
            'status' => 'yiggle_hive.form.status_online',
        ], $column->columns($form));
        $form->unpublish();
        self::assertSame([
            'status' => 'yiggle_hive.form.status_draft',
        ], $column->columns($form));
    }
}
