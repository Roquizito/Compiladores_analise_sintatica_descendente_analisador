<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

use InvalidArgumentException;

/**
 * Analisador Sintático Descendente Recursivo baseado na tabela preditiva LL(1).
 *
 * Gramática transformada (sem recursão à esquerda e fatorada à esquerda):
 *   S  -> a [ A ] S'
 *   S' -> [ A ] S' | λ
 *   A  -> B | S
 *   B  -> C B'
 *   B' -> : C | λ
 *   C  -> c | λ
 *
 * Complexidade:
 *   - Tempo: O(n), onde n é o número de tokens (cada produção e terminal é processado em O(1)).
 *   - Espaço: O(n) para a pilha de recursão, lista de tokens e Árvore de Derivação (CST).
 *
 * Disciplina: Compiladores e Paradigmas de Programação (UERN - DI / FANAT)
 */
final class RecursiveDescentParser
{
    private readonly Lexer $lexer;
    private readonly int $maxDepth;

    /** @var Token[] */
    private array $tokens = [];
    private int $cursor = 0;
    private int $depth = 0;

    /** @var string[] */
    private array $trace = [];

    /** @var Production[] */
    private array $productions = [];

    public function __construct(
        int $maxDepth = 512,
        bool $ignoreWhitespace = true,
        ?Lexer $lexer = null
    ) {
        if ($maxDepth < 1) {
            throw new InvalidArgumentException('maxDepth deve ser um inteiro positivo.');
        }

        $this->maxDepth = $maxDepth;
        $this->lexer = $lexer ?? new Lexer($ignoreWhitespace);
    }

    /**
     * Analisa uma cadeia de entrada segundo a gramática LL(1), produzindo o
     * rastreamento completo, a lista de produções e a Árvore de Derivação (CST).
     */
    public function parse(string $input): ParseResult
    {
        $this->tokens = [];
        $this->cursor = 0;
        $this->depth = 0;
        $this->trace = [];
        $this->productions = [];

        try {
            $this->tokens = $this->lexer->tokenize($input);

            $root = $this->parseS();
            $this->match(TokenType::EOF);

            return new ParseResult(
                input: $input,
                accepted: true,
                trace: $this->trace,
                error: null,
                tokens: $this->tokens,
                productions: $this->productions,
                parseTree: $root
            );
        } catch (ParseException $exception) {
            $this->trace[] = sprintf('ERRO [%s] -> %s', $exception->getPhase(), $exception->getMessage());

            return new ParseResult(
                input: $input,
                accepted: false,
                trace: $this->trace,
                error: $exception,
                tokens: $this->tokens,
                productions: $this->productions,
                parseTree: null
            );
        } finally {
            // Garante ausência de estado residual entre chamadas consecutivas
            $this->tokens = [];
            $this->cursor = 0;
            $this->depth = 0;
            $this->trace = [];
            $this->productions = [];
        }
    }

    /**
     * Retorna o token atual sob o cabeçote de leitura (lookahead = 1).
     */
    private function lookahead(): Token
    {
        return $this->tokens[$this->cursor]
            ?? $this->tokens[count($this->tokens) - 1];
    }

    /**
     * Retorna a representação dos tokens restantes a partir do cursor (incluindo $).
     */
    private function remainingInput(): string
    {
        $slice = array_slice($this->tokens, $this->cursor);
        return implode('', array_map(
            static fn(Token $t): string => $t->symbol(),
            $slice
        ));
    }

    /**
     * Registra a produção aplicada na derivação mais à esquerda e no histórico textual.
     */
    private function recordProduction(Production $production): void
    {
        $this->productions[] = $production;

        $text = $production->toString();
        $charLength = function_exists('mb_strlen')
            ? mb_strlen($text, 'UTF-8')
            : strlen(preg_replace('/[\x80-\xBF]/', '', $text) ?? $text);
        $padded = $text . str_repeat(' ', max(0, 16 - $charLength));

        $this->trace[] = sprintf(
            'Derivação: %s | Entrada restante: %s',
            $padded,
            $this->remainingInput()
        );
    }

    /**
     * Protege o analisador contra estouro de pilha em entradas patologicamente profundas.
     */
    private function enterRule(string $nonTerminal): void
    {
        $this->depth++;
        if ($this->depth > $this->maxDepth) {
            $current = $this->lookahead();
            throw new SyntaxErrorException(
                nonTerminal: $nonTerminal,
                found: $current->lexeme,
                position: $current->position,
                expected: [],
                customMsg: sprintf(
                    'Limite máximo de profundidade recursiva (%d) excedido na posição %d durante a análise de %s.',
                    $this->maxDepth,
                    $current->position,
                    $nonTerminal
                )
            );
        }
    }

    /**
     * Consome o terminal esperado ou lança SyntaxErrorException caso não coincida.
     */
    private function match(TokenType $expected): ParseTreeNode
    {
        $current = $this->lookahead();

        if ($current->type !== $expected) {
            throw new SyntaxErrorException(
                nonTerminal: "terminal '{$expected->symbol()}'",
                found: $current->lexeme,
                position: $current->position,
                expected: [$expected->symbol()]
            );
        }

        if ($expected === TokenType::EOF) {
            $this->trace[] = 'Aceitação: fim de cadeia ($) alcançado com sucesso.';
        } else {
            $this->trace[] = sprintf(
                "Casamento: '%s' na posição %d",
                $current->lexeme,
                $current->position
            );
        }

        $this->cursor++;
        return ParseTreeNode::terminal($current);
    }

    /**
     * Linha S da tabela LL(1):
     *   M[S, a] = S -> a [ A ] S'
     */
    private function parseS(): ParseTreeNode
    {
        $this->enterRule('S');
        try {
            $la = $this->lookahead();

            if ($la->type === TokenType::A) {
                $production = new Production('S', ['a', '[', 'A', ']', "S'"]);
                $this->recordProduction($production);

                $children = [
                    $this->match(TokenType::A),
                    $this->match(TokenType::LBRACKET),
                    $this->parseA(),
                    $this->match(TokenType::RBRACKET),
                    $this->parseSPrime(),
                ];

                return ParseTreeNode::nonTerminal('S', $production, $children);
            }

            throw new SyntaxErrorException('S', $la->lexeme, $la->position, ['a']);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Linha S' da tabela LL(1):
     *   M[S', [] = S' -> [ A ] S'
     *   M[S', ]] = S' -> λ
     *   M[S', $] = S' -> λ
     */
    private function parseSPrime(): ParseTreeNode
    {
        $this->enterRule("S'");
        try {
            $la = $this->lookahead();

            if ($la->type === TokenType::LBRACKET) {
                $production = new Production("S'", ['[', 'A', ']', "S'"]);
                $this->recordProduction($production);

                $children = [
                    $this->match(TokenType::LBRACKET),
                    $this->parseA(),
                    $this->match(TokenType::RBRACKET),
                    $this->parseSPrime(),
                ];

                return ParseTreeNode::nonTerminal("S'", $production, $children);
            }

            if ($la->type === TokenType::RBRACKET || $la->type === TokenType::EOF) {
                $production = new Production("S'", []);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal("S'", $production, [ParseTreeNode::epsilon()]);
            }

            throw new SyntaxErrorException("S'", $la->lexeme, $la->position, ['[', ']', TokenType::EOF->symbol()]);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Linha A da tabela LL(1):
     *   M[A, a] = A -> S
     *   M[A, c] = A -> B
     *   M[A, :] = A -> B
     *   M[A, ]] = A -> B
     */
    private function parseA(): ParseTreeNode
    {
        $this->enterRule('A');
        try {
            $la = $this->lookahead();

            if ($la->type === TokenType::A) {
                $production = new Production('A', ['S']);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal('A', $production, [$this->parseS()]);
            }

            if (
                $la->type === TokenType::C
                || $la->type === TokenType::COLON
                || $la->type === TokenType::RBRACKET
            ) {
                $production = new Production('A', ['B']);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal('A', $production, [$this->parseB()]);
            }

            throw new SyntaxErrorException('A', $la->lexeme, $la->position, ['a', 'c', ':', ']']);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Linha B da tabela LL(1):
     *   M[B, c] = B -> C B'
     *   M[B, :] = B -> C B'
     *   M[B, ]] = B -> C B'
     */
    private function parseB(): ParseTreeNode
    {
        $this->enterRule('B');
        try {
            $la = $this->lookahead();

            if (
                $la->type === TokenType::C
                || $la->type === TokenType::COLON
                || $la->type === TokenType::RBRACKET
            ) {
                $production = new Production('B', ['C', "B'"]);
                $this->recordProduction($production);

                $children = [
                    $this->parseC(),
                    $this->parseBPrime(),
                ];

                return ParseTreeNode::nonTerminal('B', $production, $children);
            }

            throw new SyntaxErrorException('B', $la->lexeme, $la->position, ['c', ':', ']']);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Linha B' da tabela LL(1):
     *   M[B', :] = B' -> : C
     *   M[B', ]] = B' -> λ
     */
    private function parseBPrime(): ParseTreeNode
    {
        $this->enterRule("B'");
        try {
            $la = $this->lookahead();

            if ($la->type === TokenType::COLON) {
                $production = new Production("B'", [':', 'C']);
                $this->recordProduction($production);

                $children = [
                    $this->match(TokenType::COLON),
                    $this->parseC(),
                ];

                return ParseTreeNode::nonTerminal("B'", $production, $children);
            }

            if ($la->type === TokenType::RBRACKET) {
                $production = new Production("B'", []);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal("B'", $production, [ParseTreeNode::epsilon()]);
            }

            throw new SyntaxErrorException("B'", $la->lexeme, $la->position, [':', ']']);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Linha C da tabela LL(1):
     *   M[C, c] = C -> c
     *   M[C, :] = C -> λ
     *   M[C, ]] = C -> λ
     */
    private function parseC(): ParseTreeNode
    {
        $this->enterRule('C');
        try {
            $la = $this->lookahead();

            if ($la->type === TokenType::C) {
                $production = new Production('C', ['c']);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal('C', $production, [$this->match(TokenType::C)]);
            }

            if ($la->type === TokenType::COLON || $la->type === TokenType::RBRACKET) {
                $production = new Production('C', []);
                $this->recordProduction($production);

                return ParseTreeNode::nonTerminal('C', $production, [ParseTreeNode::epsilon()]);
            }

            throw new SyntaxErrorException('C', $la->lexeme, $la->position, ['c', ':', ']']);
        } finally {
            $this->depth--;
        }
    }
}
