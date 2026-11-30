<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;

/**
 * Element of a factored message: either a plain token or a selector over sub-sequences.
 *
 * @internal
 */
final readonly class Node
{
    /**
     * @param array<string, list<self>> $options
     */
    private function __construct(
        public ICUTypeInterface|null $token,
        public string|null $dimension,
        public array $options,
    ) {
    }

    public static function token(ICUTypeInterface $token): self
    {
        return new self($token, null, []);
    }

    /**
     * @param array<string, list<self>> $options
     */
    public static function select(string $dimension, array $options): self
    {
        return new self(null, $dimension, $options);
    }

    /**
     * @param array<ICUTypeInterface> $tokens
     *
     * @return list<self>
     */
    public static function tokens(array $tokens): array
    {
        return array_values(array_map(self::token(...), $tokens));
    }

    /**
     * @param array<self> $nodes
     */
    public static function signature(array $nodes): string
    {
        $parts = [];

        foreach ($nodes as $node) {
            if ($node->token !== null) {
                $parts[] = Tokenizer::key($node->token);

                continue;
            }

            $options = [];

            foreach ($node->options as $key => $children) {
                $options[] = $key . "\2" . self::signature($children);
            }

            $parts[] = "\3" . $node->dimension . "\4" . implode("\5", $options) . "\6";
        }

        return implode("\1", $parts);
    }
}
