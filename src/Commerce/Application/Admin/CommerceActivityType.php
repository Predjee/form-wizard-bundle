<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * @internal
 */
enum CommerceActivityType: string
{
    case DiscountCodeRemoved = 'discount_code_removed';
    case DiscountCodeSeriesRemoved = 'discount_code_series_removed';
    case ShopSettingsModified = 'shop_settings_modified';
    case SubmissionRefunded = 'submission_refunded';
}
