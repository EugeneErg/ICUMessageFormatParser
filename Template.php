<?php

declare(strict_types = 1);

/*
 * The grammar of an ICU MessageFormat message (PEG, see eugene-erg/peg-parser).
 *
 * message = (quota | quoted | object | text)*
 * object  = "{" name ("," type ("," options)?)? "}"
 * options = plural style | select style | skeleton | nested | style
 * nested  = ("offset:" number)? (key "{" message "}")+
 *
 * Apostrophes follow ICU's DOUBLE_OPTIONAL mode: '' is an apostrophe; a single apostrophe starts a
 * quoted literal only before a syntax character: { and }, and # inside plural and selectordinal
 * options. Anywhere else it is plain text. A quoted literal ends at the next single apostrophe or at
 * the end of the message. A closing brace outside of an argument is plain text.
 */

use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\PegParser\Expressions\Expression;
use EugeneErg\PegParser\Grammar;
use EugeneErg\PegParser\Peg;

$ws = Peg::pattern('\s*');
$quota = Peg::token(Parser::QUOTA, "''", "'");
$quoted = static fn (string $syntax): Expression => Peg::node(
    Parser::TEXT,
    "'",
    Peg::and(Peg::pattern('[' . $syntax . ']')),
    Peg::many(Peg::choice($quota, Peg::token(Parser::TEXT, Peg::pattern("[^']++")))),
    Peg::choice("'", Peg::end()),
);
// plain text: anything but the syntax characters; an apostrophe that does not start a quote is text
// (possessive, so a long text is one cheap match)
$text = static fn (string $quoting, string $syntax): Expression => Peg::token(
    Parser::PATTERN,
    Peg::pattern("(?=[^" . $syntax . "])(?!'[" . $quoting . "'])[^'" . $syntax . "]*+(?:'(?![" . $quoting . "'])[^'" . $syntax . "]*+)*+"),
);
$hash = Peg::token(Parser::VARIABLE, '#');
$type = static fn (string $pattern): Expression => Peg::token(Parser::TYPE, Peg::pattern('(?:' . $pattern . ')(?![a-zA-Z_])'));
$cases = static fn (string $message, bool $offset): Expression => Peg::node(
    Parser::NESTED,
    ...[
        ...($offset ? [Peg::optional(Peg::token(Parser::OFFSET, Peg::pattern('offset:\s*(?<value>\d+)')), $ws)] : []),
        Peg::some(
            Peg::node(
                Parser::OPTION,
                Peg::expected('an option key', Peg::token(Parser::KEY, Peg::pattern('[^\s{}]+'))),
                $ws,
                Peg::node(Parser::PATTERN, '{', Peg::ref($message), '}'),
            ),
            $ws,
        ),
    ],
);

return new Grammar(
    rules: [
        'message' => Peg::many(Peg::choice($quota, $quoted('{}'), Peg::ref('object'), $text('{}', '{'))),
        'object' => Peg::node(
            Parser::OBJECT,
            '{',
            $ws,
            Peg::expected('an argument name', Peg::token(Parser::VARIABLE, Peg::pattern('[\p{L}\p{M}\p{N}_]+'))),
            $ws,
            Peg::optional(
                ',',
                $ws,
                Peg::choice(
                    Peg::seq($type('plural|selectordinal'), $ws, ',', $ws, $cases('plural message', true)),
                    Peg::seq($type('select'), $ws, ',', $ws, $cases('select message', false)),
                    Peg::seq(
                        // plural, selectordinal and select are only read above
                        Peg::expected('an argument type', $type('(?!(?:plural|selectordinal|select)(?![a-zA-Z_]))[a-zA-Z_]+')),
                        $ws,
                        // the style may be empty: {d, date, }
                        Peg::optional(',', Peg::optional(Peg::ref('options'))),
                    ),
                ),
                $ws,
            ),
            '}',
        ),
        // options of the other types, the custom ones included
        'options' => Peg::choice(
            Peg::seq($ws, Peg::node(Parser::SKELETON, '::', Peg::many($ws, Peg::token(Parser::OPTION, Peg::pattern('[^\s{}]+'))))),
            Peg::seq($ws, $cases('plural message', true)),
            // a style such as "short", "#,##0.00" or "dd/MM/yyyy 'at' HH:mm": a pattern of the formatter,
            // where every apostrophe quotes ('' is an apostrophe); its spaces are kept, intl keeps them too
            Peg::node(Parser::PATTERN, Peg::some(Peg::choice(
                $quota,
                Peg::node(Parser::TEXT, "'", Peg::many(Peg::choice($quota, Peg::token(Parser::TEXT, Peg::pattern("[^']++")))), "'"),
                Peg::token(Parser::PATTERN, Peg::pattern("[^'{}]++")),
            ))),
        ),
        // a message inside plural and selectordinal: # is the number
        'plural message' => Peg::many(Peg::choice($quota, $quoted('{}#'), Peg::ref('object'), $hash, $text('{}#', '{}#'))),
        // a message inside select: # is plain text
        'select message' => Peg::many(Peg::choice($quota, $quoted('{}'), Peg::ref('object'), $text('{}', '{}'))),
    ],
    start: 'message',
);
