<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Admin;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;

/**
 * Sulu view keys and the security context of the payment tab of a form.
 *
 * @internal
 */
final class PaymentAdminKeys
{
    /**
     * The payment tab of a form and the discount codes.
     */
    public const string SECURITY_CONTEXT = 'yiggle.hive.payment';

    public const string PAYMENT_VIEW = FormAdminKeys::EDIT_VIEW . '.payment';

    private function __construct()
    {
    }
}
