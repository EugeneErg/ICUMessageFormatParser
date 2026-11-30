<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * Puts every variant, as a whole sentence, into the leaf of the selector tree.
 * Fast and predictable, but the result grows as the product of all options.
 */
final readonly class TreeCasesAssembler implements CasesAssemblerInterface
{
    public function __construct(private VariatorLeaves $leaves = new VariatorLeaves())
    {
    }

    public function assemble(Cases $cases): Types
    {
        $this->leaves->assertComplete($cases);

        return $cases->variator->replaceRecursive($cases->types)->withNumericPluralArguments();
    }
}
