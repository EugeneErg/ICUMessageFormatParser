<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeMergeInterface;

use function array_key_exists;
use function count;
use function in_array;
use function is_string;

final readonly class Variant
{
    public Types $types;

    /**
     * @param array<string, array<string, string|string[]|null>> $cases
     */
    public function __construct(
        Types|null $types = null,
        public array $cases = [],
    ) {
        $this->types = $types ?? new Types();
    }

    /**
     * @param string|string[]|null $left
     * @param string|string[]|null $right
     *
     * @return false|string|string[]
     */
    private static function mergeChoice(array|string|null $left, array|string|null $right): array|false|string
    {
        if (is_string($left) && is_string($right)) {
            return $left === $right ? $left : false;
        }

        if (is_string($left) || is_string($right)) {
            /** @var string $chosen */
            $chosen = is_string($left) ? $left : $right;
            $excluded = is_string($left) ? $right : $left;

            return in_array($chosen, $excluded ?? [], true) ? false : $chosen;
        }

        return array_values(array_unique([...$left ?? [], ...$right ?? []]));
    }

    public function merge(self $variant): self|null
    {
        $cases = $this->mergeCases($variant->cases);

        if ($cases === null) {
            return null;
        }

        $left = $this->types->types;
        $right = $variant->types->types;

        if (count($left) === 0 || count($right) === 0) {
            return new self(
                types: new Types(array_merge($left, $right)),
                cases: $cases,
            );
        }

        $last = array_pop($left);
        $first = array_shift($right);
        $merge = $last instanceof ICUTypeMergeInterface && $first instanceof $last
            ? $last->merge($first)
            : [$last, $first];

        return new self(
            types: new Types(array_merge($left, $merge, $right)),
            cases: $cases,
        );
    }

    /**
     * Combines the selector choices of two variants. A choice is either an explicit
     * option (string) or "none of these options" (string[], the `other` branch;
     * null is accepted as an empty list for backward compatibility).
     * Returns null when the choices contradict each other.
     *
     * @param array<string, array<string, string|string[]|null>> $cases
     *
     * @return array<string, array<string, string|string[]|null>>|null
     */
    private function mergeCases(array $cases): array|null
    {
        foreach ($this->cases as $class => $values) {
            foreach ($values as $name => $value) {
                if (!isset($cases[$class]) || !array_key_exists($name, $cases[$class])) {
                    $cases[$class][$name] = $value;

                    continue;
                }

                $merged = self::mergeChoice($value, $cases[$class][$name]);

                if ($merged === false) {
                    return null;
                }

                $cases[$class][$name] = $merged;
            }
        }

        return $cases;
    }
}
