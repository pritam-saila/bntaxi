<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A payment link could not be created or changed. The message is written for
 * the admin and is safe to show on screen.
 */
class PaymentLinkException extends RuntimeException
{
}
