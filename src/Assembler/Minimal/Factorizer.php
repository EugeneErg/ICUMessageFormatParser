<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;

use function array_slice;
use function count;

use const PHP_INT_MAX;

/**
 * Factors a table "selector choices → token sequence" into a short ICU tree,
 * the same way a polynomial is factored:
 *
 *  1. the prefix / suffix shared by all rows is taken out of every selector;
 *  2. if only a leading (or trailing) piece depends on a selector and the rest does
 *     not, a small selector is emitted for that piece and the rest is solved
 *     without it — A×B full sentences become A + B fragments;
 *  3. otherwise the rows are split by the selector that gives the shortest result;
 *  4. options equal to `other` are dropped.
 *
 * Finding the absolute minimum is NP-hard; this is a memoised greedy search that
 * returns the original message for typical inputs. Selectors are tried
 * exhaustively up to $exhaustiveLimit dimensions, greedily above that.
 *
 * One instance serves one assembly (it memoises sub-results).
 *
 * @internal
 */
final class Factorizer
{
    /**
     * @var array<string, list<Node>>
     */
    private array $memo = [];

    /**
     * @var array<string, string> dimension => variable of plural/selectordinal dimensions
     */
    private readonly array $pluralDimensions;

    /**
     * @var array<string, true> variables of plural/selectordinal dimensions
     */
    private readonly array $pluralVariables;

    /**
     * @param array<string, AbstractSelect> $selectors
     */
    public function __construct(
        array $selectors,
        private readonly Renderer $renderer,
        private readonly int $exhaustiveLimit = 4,
    ) {
        $dimensions = [];

        foreach ($selectors as $dimension => $selector) {
            if ($selector instanceof AbstractPluralSelect) {
                $dimensions[$dimension] = $selector->value;
            }
        }

        $this->pluralDimensions = $dimensions;
        $this->pluralVariables = array_fill_keys($dimensions, true);
    }

    /**
     * Variable shown by `#` of a plural: the variable itself, or the
     * `{n, plural, offset:N other {#}}` stand-in used when the plural has an offset.
     */
    private static function pluralNumberOf(ICUTypeInterface $token): string|null
    {
        if ($token instanceof Variable || ($token instanceof Number && $token->isPlain())) {
            return $token->value;
        }

        return $token instanceof AbstractPluralSelect && $token->isOffsetNumberOf($token) ? $token->value : null;
    }

    /**
     * @param list<Row> $rows
     * @param list<string> $dimensions
     *
     * @return list<Node>
     */
    public function factorize(array $rows, array $dimensions): array
    {
        $rows = $this->dedupe($rows);

        if ($rows === []) {
            return [];
        }

        $memoKey = md5(serialize([array_map(static fn (Row $row): string => $row->key(), $rows), $dimensions]));

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        $tokens = array_map(static fn (Row $row): array => $row->tokens, $rows);
        $prefix = $this->commonPrefix($tokens);
        $suffix = $this->commonSuffix(array_map(static fn (array $t): array => array_slice($t, $prefix), $tokens));
        $first = $rows[0]->tokens;
        $head = array_slice($first, 0, $prefix);
        $tail = array_slice($first, count($first) - $suffix);
        $rows = array_map(static fn (Row $row): Row => $row->slice($prefix, count($row->tokens) - $prefix - $suffix), $rows);

        $relevant = [];

        foreach ($dimensions as $dimension) {
            if ($this->dependsOn($rows, $dimension)) {
                $relevant[] = $dimension;
            } else {
                $rows = array_map(static fn (Row $row): Row => $row->without($dimension), $rows);
            }
        }

        $rows = $this->dedupe($rows);
        $middle = $relevant === [] ? Node::tokens($rows[0]->tokens) : $this->factor($rows, $relevant);

        return $this->memo[$memoKey] = [...Node::tokens($head), ...$middle, ...Node::tokens($tail)];
    }

    /**
     * @param list<Row> $rows
     * @param non-empty-list<string> $dimensions
     *
     * @return list<Node>
     */
    private function factor(array $rows, array $dimensions): array
    {
        $exhaustive = count($dimensions) <= $this->exhaustiveLimit;
        $best = null;
        $bestLength = PHP_INT_MAX;

        foreach ($dimensions as $dimension) {
            foreach ([true, false] as $fromStart) {
                $candidate = $this->separate($rows, $dimensions, $dimension, $fromStart);

                if ($candidate === null) {
                    continue;
                }

                if (!$exhaustive) {
                    return $candidate;
                }

                $length = $this->renderer->length($candidate);

                if ($length < $bestLength) {
                    [$best, $bestLength] = [$candidate, $length];
                }
            }
        }

        if ($best !== null) {
            return $best;
        }

        foreach ($exhaustive ? $dimensions : [$dimensions[0]] as $dimension) {
            $candidate = $this->split($rows, $dimensions, $dimension);
            $length = $this->renderer->length($candidate);

            if ($length < $bestLength) {
                [$best, $bestLength] = [$candidate, $length];
            }
        }

        /** @var list<Node> $best at least one split candidate exists */
        return $best;
    }

    /**
     * text = piece(dimension) . rest(other dimensions)   (or rest . piece when !$fromStart).
     *
     * @param list<Row> $rows
     * @param list<string> $dimensions
     *
     * @return list<Node>|null
     */
    private function separate(array $rows, array $dimensions, string $dimension, bool $fromStart): array|null
    {
        $groups = $this->group($rows, $dimension);

        if ($groups === null || count($groups) < 2) {
            return null;
        }

        $lengths = [];
        $pieces = [];

        foreach ($groups as $option => $groupRows) {
            $tokens = array_map(static fn (Row $row): array => $row->tokens, $groupRows);
            $lengths[$option] = $fromStart ? $this->commonPrefix($tokens) : $this->commonSuffix($tokens);
            $pieces[$option] = $fromStart
                ? array_slice($tokens[0], 0, $lengths[$option])
                : array_slice($tokens[0], count($tokens[0]) - $lengths[$option]);
        }

        // text shared by all pieces (e.g. " liked ") belongs to the rest, not to the selector
        $shared = $fromStart ? $this->commonSuffix(array_values($pieces)) : $this->commonPrefix(array_values($pieces));
        $signatures = [];

        foreach ($pieces as $option => $piece) {
            $pieces[$option] = $fromStart
                ? array_slice($piece, 0, $lengths[$option] - $shared)
                : array_slice($piece, $shared);
            $signatures[Tokenizer::signature($pieces[$option])] = true;
        }

        if (count($signatures) < 2) {
            return null; // the selector does not influence this end
        }

        $rest = $this->restAfterSeparation($groups, $lengths, $shared, $dimension, $fromStart);

        if ($rest === null) {
            return null;
        }

        $remaining = array_values(array_diff($dimensions, [$dimension]));
        $restNodes = $this->factorize($rest, $remaining);
        $select = $this->selectNode($dimension, array_map(Node::tokens(...), $pieces));

        return $fromStart ? [$select, ...$restNodes] : [...$restNodes, $select];
    }

    /**
     * @param array<string, non-empty-list<Row>> $groups
     * @param array<string, int> $lengths
     *
     * @return list<Row>|null null when the rest still depends on $dimension
     */
    private function restAfterSeparation(array $groups, array $lengths, int $shared, string $dimension, bool $fromStart): array|null
    {
        $rest = [];
        $seen = [];
        $pluralVariable = $this->pluralDimensions[$dimension] ?? null;

        foreach ($groups as $option => $groupRows) {
            $cut = $lengths[$option] - $shared;

            foreach ($groupRows as $row) {
                $tokens = $fromStart
                    ? array_slice($row->tokens, $cut)
                    : array_slice($row->tokens, 0, count($row->tokens) - $cut);

                if ($pluralVariable !== null && $this->containsPluralNumber($tokens, $pluralVariable)) {
                    return null; // `#` would leave its plural
                }

                $restRow = (new Row($row->assignment, $tokens))->without($dimension);
                $key = serialize($restRow->assignment);

                if (isset($rest[$key]) && $rest[$key]->textKey() !== $restRow->textKey()) {
                    return null;
                }

                $rest[$key] = $restRow;
                $seen[$key] = ($seen[$key] ?? 0) + 1;
            }
        }

        foreach ($seen as $count) {
            if ($count !== count($groups)) {
                return null; // not a full product: separating would invent combinations
            }
        }

        return array_values($rest);
    }

    /**
     * @param list<Row> $rows
     * @param list<string> $dimensions
     *
     * @return list<Node>
     */
    private function split(array $rows, array $dimensions, string $dimension): array
    {
        $groups = [];
        $wildcard = [];

        foreach ($rows as $row) {
            $choice = $row->choice($dimension);

            if ($choice === null) {
                $wildcard[] = $row; // valid for any value of $dimension
            } else {
                $groups[$choice][] = $row;
            }
        }

        $remaining = array_values(array_diff($dimensions, [$dimension]));
        $options = [];

        foreach ($groups as $option => $groupRows) {
            $options[$option] = $this->factorize(
                array_map(static fn (Row $row): Row => $row->without($dimension), [...$groupRows, ...$wildcard]),
                $remaining,
            );
        }

        return [$this->selectNode($dimension, $options)];
    }

    /**
     * @param array<string, list<Node>> $options
     */
    private function selectNode(string $dimension, array $options): Node
    {
        if (!isset($options[AbstractSelect::OTHER]) && $options !== []) {
            // no row reaches `other` (pruned as contradictory): any branch can serve as fallback
            $options[AbstractSelect::OTHER] = array_pop($options);
        }

        $other = Node::signature($options[AbstractSelect::OTHER] ?? []);

        foreach ($options as $option => $nodes) {
            if ($option !== AbstractSelect::OTHER && Node::signature($nodes) === $other) {
                unset($options[$option]);
            }
        }

        $options[AbstractSelect::OTHER] ??= [];

        return Node::select($dimension, $options);
    }

    /**
     * @param list<Row> $rows
     *
     * @return array<string, non-empty-list<Row>>|null null when some row has no choice for $dimension
     */
    private function group(array $rows, string $dimension): array|null
    {
        $groups = [];

        foreach ($rows as $row) {
            $choice = $row->choice($dimension);

            if ($choice === null) {
                return null;
            }

            $groups[$choice][] = $row;
        }

        return $groups;
    }

    /**
     * @param list<Row> $rows
     */
    private function dependsOn(array $rows, string $dimension): bool
    {
        $texts = [];
        $shapes = [];
        $present = false;

        foreach ($rows as $row) {
            $shapes[implode("\0", array_keys($row->assignment))] = true;

            if ($row->has($dimension)) {
                $present = true;
                $texts[$row->restKey($dimension)][$row->textKey()] = true;
            }
        }

        if (!$present) {
            return false;
        }

        if (count($shapes) > 1) {
            // rows choose over different selectors (a selector nested in one branch only):
            // comparing them by the remaining choices is not reliable, so keep the selector
            return true;
        }

        foreach ($texts as $variants) {
            if (count($variants) > 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<Row> $rows
     *
     * @return list<Row>
     */
    private function dedupe(array $rows): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $unique[$row->key()] = $row;
        }

        return array_values($unique);
    }

    /**
     * @param non-empty-array<array<ICUTypeInterface>> $sequences
     */
    private function commonPrefix(array $sequences): int
    {
        $sequences = array_map(array_values(...), array_values($sequences));
        $length = min(array_map(count(...), $sequences));

        for ($i = 0; $i < $length; ++$i) {
            $token = $sequences[0][$i];

            $number = self::pluralNumberOf($token);

            if ($number !== null && isset($this->pluralVariables[$number])) {
                return $i; // keep `#` inside its plural
            }

            $key = Tokenizer::key($token);

            foreach ($sequences as $sequence) {
                if (Tokenizer::key($sequence[$i]) !== $key) {
                    return $i;
                }
            }
        }

        return $length;
    }

    /**
     * @param non-empty-array<array<ICUTypeInterface>> $sequences
     */
    private function commonSuffix(array $sequences): int
    {
        return $this->commonPrefix(array_map(array_reverse(...), $sequences));
    }

    /**
     * @param array<ICUTypeInterface> $tokens
     */
    private function containsPluralNumber(array $tokens, string $variable): bool
    {
        foreach ($tokens as $token) {
            if (self::pluralNumberOf($token) === $variable) {
                return true;
            }
        }

        return false;
    }
}
