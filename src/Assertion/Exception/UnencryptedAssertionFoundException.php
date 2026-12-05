<?php

declare(strict_types=1);

namespace SimpleSAML\SAML2\Assertion\Exception;

use RuntimeException;
use Throwable;

class UnencryptedAssertionFoundException extends RuntimeException implements Throwable
{
}
