<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

/**
 * Reads the variator tree: which variant key sits under which selector choices.
 */
final readonly class VariatorLeaves
{
    /**
     * @return list<array{key: string, path: array<string, string>}> path: dimension => option
     */
    public function collect(Cases $cases): array
    {
        return $this->walk($cases->variator->types, []);
    }

    /**
     * @return array<string, AbstractSelect> dimension => selector as it appears in the variator
     */
    public function selectors(Cases $cases): array
    {
        return $cases->variator->getSelectors();
    }

    /**
     * @throws InvalidMessageException
     */
    public function assertComplete(Cases $cases): void
    {
        foreach ($this->collect($cases) as $leaf) {
            if (!isset($cases->types[$leaf['key']])) {
                throw InvalidMessageException::missingCase($leaf['key']);
            }
        }
    }

    /**
     * @param array<ICUTypeInterface> $types
     * @param array<string, string> $path
     *
     * @return list<array{key: string, path: array<string, string>}>
     */
    private function walk(array $types, array $path): array
    {
        $result = [];

        foreach ($types as $type) {
            if ($type instanceof Pattern) {
                $result[] = ['key' => $type->value, 'path' => $path];
            } elseif ($type instanceof AbstractSelect) {
                foreach ($type->getOptions() as $option => $sub) {
                    array_push($result, ...$this->walk($sub->types, $path + [$type->getDimension() => $option]));
                }
            }
        }

        return $result;
    }
}
