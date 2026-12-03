<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

use InvalidArgumentException;

/**
 * Analisador Sintático Preditivo Não-Recursivo (guiado por pilha explícita e
 * pela tabela M[A, a] calculada algoritmicamente por Grammar).
 *
 * Implementa o Algoritmo 4.19 (Aho, Lam, Sethi, Ullman — Dragon Book) e serve
 * tanto como alternativa imune a estouro da pilha de chamadas quanto como
 * referência para validação cruzada rigorosa do RecursiveDescentParser.
 */
final class TableDrivenParser
{
    private readonly Grammar $grammar;
    private readonly Lexer $lexer;

    /** @var array<string, array<string, Production[]>> */
    private readonly array $table;

    public function __construct(
        ?Grammar $grammar = null,
        bool $ignoreWhitespace = true,
        ?Lexer $lexer = null
    ) {
        $this->grammar = $grammar ?? Grammar::arraySlicingLL1();
        if (!$this->grammar->isLL1()) {
            throw new InvalidArgumentException(
                'A gramática fornecida não é LL(1): ' . implode('; ', $this->grammar->getLL1Conflicts())
            );
        }

        $this->table = $this->grammar->buildLL1Table();
        $this->lexer = $lexer ?? new Lexer($ignoreWhitespace);
    }

    public function parse(string $input): ParseResult
    {
        $tokens = [];
        $trace = [];
        $productions = [];

        try {
            $tokens = $this->lexer->tokenize($input);
            $cursor = 0;

            /** @var string[] $stack */
            $stack = [Grammar::EOF, $this->grammar->startSymbol];

            while ($stack !== []) {
                $top = array_pop($stack);
                $current = $tokens[$cursor];
                $lookaheadSymbol = $current->symbol();

                if ($top === Grammar::EOF) {
                    if ($current->isEof()) {
                        $trace[] = 'Aceitação: pilha vazia e fim de cadeia ($) alcançado.';
                        break;
                    }

                    throw new SyntaxErrorException(
                        nonTerminal: "terminal '$'",
                        found: $current->lexeme,
                        position: $current->position,
                        expected: [Grammar::EOF]
                    );
                }

                if ($this->grammar->isTerminal($top)) {
                    if ($lookaheadSymbol === $top && !$current->isEof()) {
                        $trace[] = sprintf("Casamento: '%s' na posição %d", $current->lexeme, $current->position);
                        $cursor++;
                        continue;
                    }

                    throw new SyntaxErrorException(
                        nonTerminal: "terminal '{$top}'",
                        found: $current->lexeme,
                        position: $current->position,
                        expected: [$top]
                    );
                }

                $entries = $this->table[$top][$lookaheadSymbol] ?? [];
                if ($entries === []) {
                    throw new SyntaxErrorException(
                        nonTerminal: $top,
                        found: $current->lexeme,
                        position: $current->position,
                        expected: $this->grammar->expectedLookaheads($top)
                    );
                }

                $production = $entries[0];
                $productions[] = $production;
                $trace[] = sprintf('Derivação: %s', $production->toString());

                for ($i = count($production->rhs) - 1; $i >= 0; $i--) {
                    $stack[] = $production->rhs[$i];
                }
            }

            return new ParseResult(
                input: $input,
                accepted: true,
                trace: $trace,
                error: null,
                tokens: $tokens,
                productions: $productions,
                parseTree: null
            );
        } catch (ParseException $exception) {
            $trace[] = sprintf('ERRO [%s] -> %s', $exception->getPhase(), $exception->getMessage());

            return new ParseResult(
                input: $input,
                accepted: false,
                trace: $trace,
                error: $exception,
                tokens: $tokens,
                productions: $productions,
                parseTree: null
            );
        }
    }
}
