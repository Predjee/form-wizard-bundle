<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Form\Application\Media\MediaUrlResolverInterface;

/**
 * Turns the logo an editor picked (a media id) into a URL; relative URLs are made absolute by the caller.
 *
 * @internal
 */
interface MailLogoUrlResolverInterface extends MediaUrlResolverInterface
{
}
