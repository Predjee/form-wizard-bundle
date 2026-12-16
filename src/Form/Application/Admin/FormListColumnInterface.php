<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface FormListColumnInterface
{
    public const string TAG = 'yiggle_hive.form_list_column';

    /**
     * @return array<string, scalar|null> list fields by name, as declared in the `hive_forms` list metadata
     */
    public function columns(FormInterface $form): array;
}
