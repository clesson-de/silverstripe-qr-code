<?php

declare(strict_types=1);

namespace Clesson\QrCode\Exception;

use InvalidArgumentException;

/**
 * A user-correctable request failure, identified without including input values.
 *
 * @package Clesson\QrCode
 * @subpackage Exception
 */
final class QrInputException extends InvalidArgumentException
{
    /** Records the affected field and translation key, without sensitive payloads. */
    public function __construct(
        public readonly string $field,
        public readonly string $translationKey,
    ) {
        parent::__construct($translationKey);
    }
}
