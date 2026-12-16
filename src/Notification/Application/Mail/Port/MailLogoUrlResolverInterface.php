<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Form\Application\Media\MediaUrlResolverInterface;

/**
 * The caller makes a relative URL absolute.
 *
 * @internal
 */
interface MailLogoUrlResolverInterface extends MediaUrlResolverInterface
{
}
