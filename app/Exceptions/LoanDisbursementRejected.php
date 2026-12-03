<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

/**
 * A loan disbursement that breaks a business rule. The message is written to
 * be safe to show to the user; never put internal detail in it.
 */
final class LoanDisbursementRejected extends DomainException {}
