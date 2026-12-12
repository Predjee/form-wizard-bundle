<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Form\Application\Media\MediaUrlResolverInterface;

/**
 * Turns the logo an editor picked (a media id) into a URL; relative URLs are made absolute by the caller.
 *
 * @internal
 */
interface MailLogoUrlResolverInterface extends MediaUrlResolverInterface
{
}
