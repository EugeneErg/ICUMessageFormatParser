<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use Stringable;

use function is_string;

/**
 * The style of a number, date or time argument: a pattern of the formatter, such as "#,##0.00"
 * or "dd/MM/yyyy 'at' HH:mm". Pattern parts are the formatter's letters, Text parts are quoted
 * literals.
 */
final readonly class Message implements Stringable
{
    /**
     * @var array<Pattern|Text>
     */
    public array $values;

    public function __construct(Pattern|Text ...$values)
    {
        $this->values = $values;
    }

    /**
     * In a formatter pattern every apostrophe quotes, so the apostrophes of a Pattern part are
     * doubled and a Text part is quoted.
     */
    public function __toString(): string
    {
        return implode('', array_map(
            static fn (Pattern|Text $value): string => $value instanceof Text
                ? (string) $value
                : str_replace('\'', '\'\'', $value->value),
            $this->values,
        ));
    }

    /**
     * The style from the parsed parts, exactly as written: intl keeps the spaces of a formatter
     * pattern, also the one after the comma ("{n, number, #,##0.00}" formats " 3.00").
     *
     * @param array<Pattern|string|Text> $parts
     */
    public static function fromParts(array $parts): self
    {
        return new self(...array_values(array_map(
            static fn (Pattern|string|Text $part): Pattern|Text => is_string($part) ? new Pattern($part) : $part,
            $parts,
        )));
    }
}
