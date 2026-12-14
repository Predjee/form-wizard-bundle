<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;

/**
 * An admin change to the shop settings, a refund or a payment received by hand, written to Sulu's activity log. Not a bundle domain event:
 * it is collected by the admin message handlers and dispatched by Sulu after the flush.
 *
 * @internal
 */
abstract class OrderingActivityEvent extends DomainEvent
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
