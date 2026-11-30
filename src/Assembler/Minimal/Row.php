<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;

use function array_slice;

/**
 * One variant: selector choices (dimension => option) and its text as tokens.
 *
 * @internal
 */
final readonly class Row
{
    /**
     * @var array<string, string>
     */
    public array $assignment;

    /**
     * @param array<string, string> $assignment
     * @param list<ICUTypeInterface> $tokens
     */
    public function __construct(array $assignment, public array $tokens)
    {
        ksort($assignment);
        $this->assignment = $assignment;
    }

    public function has(string $dimension): bool
    {
        return isset($this->assignment[$dimension]);
    }

    public function choice(string $dimension): string|null
    {
        return $this->assignment[$dimension] ?? null;
    }

    public function without(string $dimension): self
    {
        $assignment = $this->assignment;
        unset($assignment[$dimension]);

        return new self($assignment, $this->tokens);
    }

    /**
     * @param list<ICUTypeInterface> $tokens
     */
    public function withTokens(array $tokens): self
    {
        return new self($this->assignment, $tokens);
    }

    public function slice(int $offset, int|null $length = null): self
    {
        return $this->withTokens(array_slice($this->tokens, $offset, $length));
    }

    /**
     * Identifies the choices of all dimensions except $dimension.
     */
    public function restKey(string $dimension): string
    {
        $assignment = $this->assignment;
        unset($assignment[$dimension]);

        return serialize($assignment);
    }

    public function textKey(): string
    {
        return Tokenizer::signature($this->tokens);
    }

    public function key(): string
    {
        return serialize($this->assignment) . "\0" . $this->textKey();
    }
}
