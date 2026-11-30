<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Verification;

use const JSON_UNESCAPED_UNICODE;

/**
 * Argument values for which two messages are formatted differently.
 */
final readonly class Difference
{
    /**
     * @param array<string, float|int|string> $values
     * @param string|null $expected null when the message could not be formatted
     * @param string|null $actual null when the message could not be formatted
     */
    public function __construct(
        public array $values,
        public string|null $expected,
        public string|null $actual,
        public string $reason = '',
    ) {
    }

    public function describe(): string
    {
        return json_encode($this->values, JSON_UNESCAPED_UNICODE)
            . ': expected ' . var_export($this->expected, true)
            . ', got ' . var_export($this->actual, true)
            . ($this->reason === '' ? '' : ' (' . $this->reason . ')');
    }
}
