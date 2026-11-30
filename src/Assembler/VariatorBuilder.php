<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

use function array_key_exists;
use function is_string;

/**
 * Builds the variator: a selector tree whose leaves are variant keys.
 * Formatting the variator with real values yields the key of the matching variant.
 */
final readonly class VariatorBuilder
{
    /**
     * @param array<string, class-string<AbstractSelect>> $classes selector type name => class, used when no prototype is known
     */
    public function __construct(private array $classes = [])
    {
    }

    /**
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases variant key => selector choices
     * @param array<string, AbstractSelect> $prototypes dimension => original selector (keeps offset)
     */
    public function build(array $cases, array $prototypes = []): Types
    {
        return new Types([$this->node($cases, $prototypes)]);
    }

    /**
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases
     * @param array<string, AbstractSelect> $prototypes
     */
    private function node(array $cases, array $prototypes): AbstractSelect|Pattern
    {
        foreach ($cases as $classes) {
            foreach ($classes as $class => $names) {
                foreach (array_keys($names) as $name) {
                    $choices = [];

                    foreach ($cases as $key => $allClasses) {
                        if (isset($allClasses[$class]) && array_key_exists($name, $allClasses[$class])) {
                            $choices[$key] = $allClasses[$class][$name];
                            unset($cases[$key][$class][$name]);
                        }
                    }

                    return $this->select($class, $name, $choices, $cases, $prototypes);
                }
            }
        }

        return new Pattern((string) array_key_first($cases));
    }

    /**
     * @param array<string, string|string[]|null> $choices
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases
     * @param array<string, AbstractSelect> $prototypes
     */
    private function select(string $class, string $name, array $choices, array $cases, array $prototypes): AbstractSelect
    {
        $grouped = [];

        foreach ($choices as $key => $choice) {
            $grouped[is_string($choice) ? $choice : AbstractSelect::OTHER][$key] = $cases[$key];
        }

        if (!isset($grouped[AbstractSelect::OTHER])) {
            // `other` was pruned as contradictory: any branch can serve as fallback
            $grouped[AbstractSelect::OTHER] = array_pop($grouped) ?? [];
        }

        $options = [];

        foreach ($grouped as $option => $subCases) {
            $options[$option] = new Types([$this->node($subCases, $prototypes)]);
        }

        $prototype = $prototypes[$class . '|' . $name] ?? null;

        if ($prototype !== null) {
            return $prototype->withOptions($options);
        }

        $selectClass = $this->classes[$class] ?? throw InvalidMessageException::unknownType($class);

        return $selectClass::create($name, array_map(static fn (Types $types): array => $types->types, $options));
    }
}
