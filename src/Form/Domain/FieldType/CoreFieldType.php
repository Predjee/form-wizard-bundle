<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

/**
 * Keys of the bundled field types. They are stored with the submitted answers, so they never change; code outside
 * the handlers recognises a field type by these keys instead of depending on its handler.
 *
 * @api
 */
final class CoreFieldType
{
    public const string CHECKBOX = 'checkbox';

    public const string CHECKBOX_WITH_PRICE = 'checkbox_with_price';

    public const string CHOICE_WITH_PRICE = 'choice_with_price';

    public const string CONSENT = 'consent';

    public const string CONTENT_BLOCK = 'content_block';

    public const string COUNTRY = 'country';

    public const string DATE = 'date';

    public const string EMAIL = 'email';

    public const string FILE_UPLOAD = 'file_upload';

    public const string HIDDEN = 'hidden';

    public const string INTEGER = 'integer';

    public const string NUMBER = 'number';

    public const string QUANTITY_WITH_PRICE = 'quantity_with_price';

    public const string RADIO_WITH_PRICE = 'radio_with_price';

    public const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    public const string TEL = 'tel';

    public const string TEXT = 'text';

    public const string TEXTAREA = 'textarea';

    private function __construct()
    {
    }
}
