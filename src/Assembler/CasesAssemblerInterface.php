<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

/**
 * Builds one ICU message back from flat variants (strategy for Parser::casesToTypes()).
 */
interface CasesAssemblerInterface
{
    /**
     * @throws InvalidMessageException when a variant referenced by the variator is missing
     */
    public function assemble(Cases $cases): Types;
}
