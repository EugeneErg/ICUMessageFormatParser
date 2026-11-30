<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Exceptions;

use InvalidArgumentException;
use Throwable;

/**
 * The ICU message (or a programmatically built element) is not valid.
 *
 * Extends InvalidArgumentException (and therefore LogicException) to stay
 * backward compatible with code that caught LogicException before.
 */
final class InvalidMessageException extends InvalidArgumentException implements ExceptionInterface
{
    public static function syntax(string $message, Throwable $previous): self
    {
        return new self('Invalid ICU message "' . $message . '": ' . $previous->getMessage(), 0, $previous);
    }

    public static function unexpectedStructure(): self
    {
        return new self('Unexpected structure.');
    }

    public static function unexpectedOptionType(string $type): self
    {
        return new self('Unexpected option type "' . $type . '".');
    }

    public static function duplicateOption(string $key): self
    {
        return new self('Duplicate option key "' . $key . '".');
    }

    public static function invalidOption(string $key): self
    {
        return new self('Invalid option "' . $key . '".');
    }

    public static function missingOther(string $type, string $variable): self
    {
        return new self('The "' . $type . '" argument "' . $variable . '" requires an "other" option.');
    }

    public static function unknownType(string $type): self
    {
        return new self('Unknown argument type "' . $type . '".');
    }

    public static function missingCase(string $key): self
    {
        return new self('No variant for case "' . $key . '".');
    }
}
