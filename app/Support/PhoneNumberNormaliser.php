<?php

declare(strict_types=1);

namespace App\Support;

use libphonenumber\NumberParseException as LibNumberParseException;
use Propaganistas\LaravelPhone\Exceptions\NumberParseException as WrapperNumberParseException;
use Propaganistas\LaravelPhone\PhoneNumber;

final class PhoneNumberNormaliser
{
    public const DEFAULT_REGION = 'KE';

    /**
     * Returns the number in E.164 form, or null when it is blank or invalid.
     */
    public function normalise(string $input): ?string
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        try {
            $number = new PhoneNumber($input, self::DEFAULT_REGION);

            return $number->isValid() ? $number->formatE164() : null;
        } catch (LibNumberParseException|WrapperNumberParseException) {
            return null;
        }
    }
}
