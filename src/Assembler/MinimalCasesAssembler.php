<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Factorizer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Renderer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Row;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Tokenizer;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

/**
 * Builds a compact message: text shared by variants is written once and selectors
 * only wrap the words that actually differ.
 *
 *     He liked 1 post. / He liked {count} posts. / She liked 1 post. / …
 *     → {gender, select, male {He} female {She} other {They}} liked {count, plural, one {1 post} other {# posts}}.
 */
final readonly class MinimalCasesAssembler implements CasesAssemblerInterface
{
    /**
     * @param int<1, max> $exhaustiveLimit up to this number of selectors every split order is evaluated
     */
    public function __construct(
        private int $exhaustiveLimit = 4,
        private Tokenizer $tokenizer = new Tokenizer(),
        private VariatorLeaves $leaves = new VariatorLeaves(),
    ) {
    }

    public function assemble(Cases $cases): Types
    {
        $selectors = $this->leaves->selectors($cases);
        $rows = [];

        foreach ($this->leaves->collect($cases) as $leaf) {
            $variant = $cases->types[$leaf['key']] ?? throw InvalidMessageException::missingCase($leaf['key']);
            $rows[] = new Row($leaf['path'], $this->tokenizer->tokenize($variant));
        }

        $renderer = new Renderer($selectors);
        $nodes = (new Factorizer($selectors, $renderer, $this->exhaustiveLimit))
            ->factorize($rows, array_keys($selectors));

        return $renderer->render($nodes)->withNumericPluralArguments();
    }
}
