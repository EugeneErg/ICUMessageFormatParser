<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function strlen;

/**
 * Turns factored nodes back into ICU types, reusing the original selectors so that
 * option order, offsets and argument kinds are preserved.
 *
 * @internal
 */
final readonly class Renderer
{
    /**
     * @param array<string, AbstractSelect> $selectors dimension => selector
     */
    public function __construct(private array $selectors)
    {
    }

    /**
     * @param array<Node> $nodes
     */
    public function render(array $nodes): Types
    {
        $result = [];

        foreach ($nodes as $node) {
            if ($node->token !== null) {
                $result[] = $node->token;

                continue;
            }

            $selector = $this->selectors[(string) $node->dimension];
            $options = [];

            foreach (array_keys($selector->getOptions()) as $key) {
                if (isset($node->options[$key])) {
                    $options[$key] = $this->render($node->options[$key]);
                }
            }

            $result[] = $selector->withOptions($options);
        }

        return (new Types($result))->normalize();
    }

    /**
     * @param array<Node> $nodes
     */
    public function length(array $nodes): int
    {
        return strlen((string) $this->render($nodes));
    }
}
