<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Verification;

use EugeneErg\ICUMessageFormatParser\Parser;
use LogicException;
use MessageFormatter;
use Throwable;

use function count;

/**
 * Checks with php-intl that two ICU messages produce the same text for every
 * combination of sample argument values. Use it to validate a rebuilt or
 * edited message against the original one.
 *
 * Requires ext-intl.
 */
final readonly class EquivalenceChecker
{
    /**
     * @param int<1, max> $maxCombinations upper bound of checked combinations (evenly sampled above it)
     */
    public function __construct(
        private Parser $parser = new Parser(),
        private SampleValues $samples = new SampleValues(),
        private int $maxCombinations = 20000,
    ) {
        if (!class_exists(MessageFormatter::class)) {
            throw new LogicException('EquivalenceChecker requires the intl extension.');
        }
    }

    /**
     * @param array<string, list<float|int|string>>|null $values argument => values to try (empty lists are skipped);
     *                                                           derived from both messages when null
     */
    public function firstDifference(string $expected, string $actual, string $locale = 'en', array|null $values = null): Difference|null
    {
        $expectedFormatter = $this->formatter($locale, $expected);
        $actualFormatter = $this->formatter($locale, $actual);

        if ($expectedFormatter === null || $actualFormatter === null) {
            return new Difference(
                [],
                $expectedFormatter === null ? null : $expected,
                $actualFormatter === null ? null : $actual,
                'invalid message',
            );
        }

        $values ??= $this->samples->forTypes($this->parser->parse($expected), $this->parser->parse($actual));

        foreach ($this->combinations(array_filter($values, static fn (array $list): bool => $list !== [])) as $combination) {
            $left = $this->format($expectedFormatter, $combination);
            $right = $this->format($actualFormatter, $combination);

            if ($left !== $right) {
                return new Difference($combination, $left, $right);
            }
        }

        return null;
    }

    public function areEquivalent(string $expected, string $actual, string $locale = 'en'): bool
    {
        return $this->firstDifference($expected, $actual, $locale) === null;
    }

    private function formatter(string $locale, string $pattern): MessageFormatter|null
    {
        try {
            return new MessageFormatter($locale, $pattern);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, float|int|string> $values
     */
    private function format(MessageFormatter $formatter, array $values): string|null
    {
        $result = $formatter->format($values);

        return $result === false ? null : $result;
    }

    /**
     * @param array<string, non-empty-list<float|int|string>> $values
     *
     * @return iterable<array<string, float|int|string>>
     */
    private function combinations(array $values): iterable
    {
        $names = array_keys($values);
        $sizes = array_map(count(...), array_values($values));
        $total = (int) array_product($sizes);
        $step = max(1, intdiv($total, $this->maxCombinations));

        for ($index = 0; $index < $total; $index += $step) {
            $combination = [];
            $rest = $index;

            foreach ($names as $position => $name) {
                $combination[$name] = $values[$name][$rest % $sizes[$position]];
                $rest = intdiv($rest, $sizes[$position]);
            }

            yield $combination;
        }
    }
}
