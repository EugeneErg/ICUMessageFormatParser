<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Verification;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeVariableInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Date;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Duration;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Ordinal;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SpellOut;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Time;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * Picks argument values that reach every branch of a message: every explicit
 * select option plus an unknown one, numbers that hit each plural category in
 * common locales, every exact `=N` match (with and without offset).
 */
final readonly class SampleValues
{
    /**
     * Numbers covering zero/one/two/few/many/other in most CLDR locales.
     */
    public const PLURAL_NUMBERS = [0, 1, 2, 3, 4, 5, 7, 11, 12, 14, 21, 22, 25, 100, 101, 102, 111, 1000000, 1.5];

    public const UNKNOWN_OPTION = 'unlisted_option_value';

    public const TEXT = 'Text';

    /**
     * 2023-11-14 22:13:20 UTC.
     */
    public const TIMESTAMP = 1700000000;

    /**
     * @return array<string, list<float|int|string>> argument => values
     */
    public function forTypes(Types ...$messages): array
    {
        $values = [];

        foreach ($messages as $types) {
            $this->collect($types->types, $values);
        }

        return array_map(
            static fn (array $set): array => array_values($set),
            $values,
        );
    }

    /**
     * @param array<ICUTypeInterface> $types
     * @param array<string, array<string, float|int|string>> $values
     */
    private function collect(array $types, array &$values): void
    {
        foreach ($types as $type) {
            if ($type instanceof AbstractPluralSelect) {
                $this->add($values, $type->value, self::PLURAL_NUMBERS);

                foreach (array_keys($type->numbers) as $number) {
                    $this->add($values, $type->value, [(int) $number, (int) $number + $type->offset]);
                }
            } elseif ($type instanceof AbstractSelect) {
                $options = array_map('strval', array_keys($type->getOptions()));
                $this->add($values, $type->value, [...array_diff($options, [AbstractSelect::OTHER]), self::UNKNOWN_OPTION]);
            } elseif ($type instanceof Number || $type instanceof SpellOut || $type instanceof Ordinal || $type instanceof Duration) {
                $this->add($values, $type->getValue(), [0, 1, 2, 5, 21, 1234.5]);
            } elseif ($type instanceof Date || $type instanceof Time) {
                $this->add($values, $type->getValue(), [self::TIMESTAMP]);
            } elseif ($type instanceof ICUTypeVariableInterface && $type->getValue() !== '#') {
                $this->add($values, $type->getValue(), [self::TEXT]);
            }

            if ($type instanceof AbstractSelect) {
                foreach ($type->getOptions() as $option) {
                    $this->collect($option->types, $values);
                }
            }
        }
    }

    /**
     * @param array<string, array<string, float|int|string>> $values
     * @param array<float|int|string> $samples
     */
    private function add(array &$values, string $name, array $samples): void
    {
        foreach ($samples as $sample) {
            $values[$name][get_debug_type($sample) . ':' . $sample] = $sample;
        }
    }
}
