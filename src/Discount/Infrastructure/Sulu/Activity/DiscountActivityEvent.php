<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;

/**
 * Not a bundle domain event: Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
abstract class DiscountActivityEvent extends DomainEvent
{
    public function __construct(
        private readonly string $uuid,
        private readonly string $title,
    ) {
        parent::__construct();
    }

    public function getResourceId(): string
    {
        return $this->uuid;
    }

    public function getResourceTitle(): ?string
    {
        return $this->title;
    }

    public function getResourceSecurityContext(): ?string
    {
        return PaymentAdminKeys::SECURITY_CONTEXT;
    }
}
