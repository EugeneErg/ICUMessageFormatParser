<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use const PREG_SPLIT_DELIM_CAPTURE;
use const PREG_SPLIT_NO_EMPTY;

/**
 * Splits a variant into tokens: words, whitespace runs, single punctuation marks
 * and whole ICU arguments. Factoring never cuts inside a token, so a select never
 * splits a word ("{g, select, male {He} …}" and not "{…H} {…Sh}e").
 *
 * @internal
 */
final readonly class Tokenizer
{
    public static function key(ICUTypeInterface $token): string
    {
        return $token::class . "\0" . $token;
    }

    /**
     * @param array<ICUTypeInterface> $tokens
     */
    public static function signature(array $tokens): string
    {
        return implode("\1", array_map(self::key(...), $tokens));
    }

    /**
     * @return list<ICUTypeInterface>
     */
    public function tokenize(Types $types): array
    {
        $tokens = [];

        foreach ($types->types as $type) {
            if (!$type instanceof Pattern) {
                $tokens[] = $type;

                continue;
            }

            $pieces = preg_split('/(\\s+|[^\\w\\s])/u', $type->value, -1, PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);

            foreach ($pieces === false ? [$type->value] : $pieces as $piece) {
                $tokens[] = new Pattern($piece);
            }
        }

        return $tokens;
    }
}
