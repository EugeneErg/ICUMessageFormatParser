<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use Stringable;

use function count;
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
     * The style from the parsed parts: the spaces around the whole style are dropped, the spaces
     * between the parts are kept ("prefix 'quoted'").
     *
     * @param array<Pattern|string|Text> $parts
     */
    public static function fromParts(array $parts): self
    {
        $values = array_values(array_map(
            static fn (Pattern|string|Text $part): Pattern|Text => is_string($part) ? new Pattern($part) : $part,
            $parts,
        ));

        while ($values !== [] && $values[0] instanceof Pattern && ltrim($values[0]->value) === '') {
            array_shift($values);
        }

        while ($values !== [] && $values[count($values) - 1] instanceof Pattern && rtrim($values[count($values) - 1]->value) === '') {
            array_pop($values);
        }

        if ($values !== [] && $values[0] instanceof Pattern) {
            $values[0] = new Pattern(ltrim($values[0]->value));
        }

        $last = count($values) - 1;

        if ($last >= 0 && $values[$last] instanceof Pattern) {
            $values[$last] = new Pattern(rtrim($values[$last]->value));
        }

        return new self(...$values);
    }
}
