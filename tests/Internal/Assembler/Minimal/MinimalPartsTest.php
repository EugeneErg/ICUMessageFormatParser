<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Tests\Assembler\Minimal;

use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Factorizer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Node;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Renderer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Row;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Tokenizer;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Select;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function strlen;

/**
 * @internal
 */
final class MinimalPartsTest extends TestCase
{
    #[Test]
    public function tokenizerSplitsWordsSpacesAndPunctuation(): void
    {
        $tokens = (new Tokenizer())->tokenize(new Types([
            new Pattern('Привет,  мир! '),
            new Variable('name'),
            new Text('{x}'),
        ]));

        $this->assertSame(
            ['Привет', ',', '  ', 'мир', '!', ' ', '{name}', "'{x}'"],
            array_map('strval', $tokens),
        );
    }

    #[Test]
    public function tokenSignatureDistinguishesKinds(): void
    {
        $this->assertNotSame(
            Tokenizer::signature([new Pattern('a')]),
            Tokenizer::signature([new Text('a')]),
        );
    }

    #[Test]
    public function rowKeepsAssignmentSorted(): void
    {
        $row = new Row(['b' => '1', 'a' => '2'], [new Pattern('x')]);

        $this->assertSame(['a' => '2', 'b' => '1'], $row->assignment);
        $this->assertTrue($row->has('a'));
        $this->assertNull($row->without('a')->choice('a'));
        $this->assertSame(serialize(['b' => '1']), $row->restKey('a'));
        $this->assertSame([], $row->slice(1)->tokens);
        $this->assertNotSame($row->key(), $row->withTokens([])->key());
    }

    #[Test]
    public function nodeSignatureDependsOnStructure(): void
    {
        $a = Node::select('d', ['x' => Node::tokens([new Pattern('A')]), 'other' => []]);
        $b = Node::select('d', ['y' => Node::tokens([new Pattern('A')]), 'other' => []]);

        $this->assertNotSame(Node::signature([$a]), Node::signature([$b]));
        $this->assertSame(Node::signature([$a]), Node::signature([$a]));
    }

    #[Test]
    public function rendererKeepsPrototypeOptionOrder(): void
    {
        $select = Select::create('g', ['b' => [], 'a' => [], 'other' => []]);
        $renderer = new Renderer(['select|g' => $select]);
        $nodes = [Node::select('select|g', [
            'other' => Node::tokens([new Pattern('O')]),
            'a' => Node::tokens([new Pattern('A')]),
            'b' => Node::tokens([new Pattern('B')]),
        ])];

        $this->assertSame('{g, select, b {B} a {A} other {O}}', (string) $renderer->render($nodes));
        $this->assertSame(strlen('{g, select, b {B} a {A} other {O}}'), $renderer->length($nodes));
    }

    #[Test]
    public function factorizerSplitsWhenNothingCanBeSeparated(): void
    {
        $select = Select::create('g', ['m' => [], 'other' => []]);
        $renderer = new Renderer(['select|g' => $select]);
        $rows = [
            new Row(['select|g' => 'm'], (new Tokenizer())->tokenize(new Types([new Pattern('a b c')]))),
            new Row(['select|g' => 'other'], (new Tokenizer())->tokenize(new Types([new Pattern('x y z')]))),
        ];

        $nodes = (new Factorizer(['select|g' => $select], $renderer))->factorize($rows, ['select|g']);

        $this->assertSame('{g, select, m {a b c} other {x y z}}', (string) $renderer->render($nodes));
    }

    #[Test]
    public function factorizerFallsBackWhenOtherWasPruned(): void
    {
        $select = Select::create('g', ['m' => [], 'f' => [], 'other' => []]);
        $renderer = new Renderer(['select|g' => $select]);
        $rows = [
            new Row(['select|g' => 'm'], [new Pattern('He')]),
            new Row(['select|g' => 'f'], [new Pattern('She')]),
        ];

        $nodes = (new Factorizer(['select|g' => $select], $renderer))->factorize($rows, ['select|g']);

        $this->assertSame('{g, select, m {He} other {She}}', (string) $renderer->render($nodes));
    }

    #[Test]
    public function factorizerHandlesNoRows(): void
    {
        $this->assertSame([], (new Factorizer([], new Renderer([])))->factorize([], []));
    }
}
