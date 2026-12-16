<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Admin;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final class PaymentAdminKeys
{
    /**
     * Also guards the discount codes.
     */
    public const string SECURITY_CONTEXT = 'yiggle.hive.payment';

    public const string PAYMENT_VIEW = FormAdminKeys::EDIT_VIEW . '.payment';

    private function __construct()
    {
    }
}
