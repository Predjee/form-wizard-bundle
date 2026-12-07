<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Admin\FormStatusListColumn;
use Yiggle\Hive\Form\Domain\Model\WizardForm;

final class FormStatusListColumnTest extends TestCase
{
    public function testTheStatusFollowsPublished(): void
    {
        $column = new FormStatusListColumn(new IdentityTranslator());
        $form = new WizardForm('wizard');

        self::assertSame([
            'status' => 'yiggle_form_wizard.form.status_online',
        ], $column->columns($form));
        self::assertSame([
            'status' => 'yiggle_form_wizard.form.status_draft',
        ], $column->columns($form->setPublished(false)));
    }
}
