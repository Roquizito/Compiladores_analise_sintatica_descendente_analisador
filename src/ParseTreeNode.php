<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Nó imutável da Árvore de Derivação (Concrete Syntax Tree — CST).
 */
final class ParseTreeNode
{
    /**
     * @param string          $symbol     Nome do não-terminal, terminal ou 'λ'.
     * @param bool            $isTerminal Indica se o nó é folha (terminal ou λ).
     * @param Token|null      $token      Token casado (apenas para folhas terminais).
     * @param Production|null $production Produção aplicada (apenas para nós internos).
     * @param ParseTreeNode[] $children   Filhos ordenados da esquerda para a direita.
     */
    public function __construct(
        public readonly string $symbol,
        public readonly bool $isTerminal,
        public readonly ?Token $token = null,
        public readonly ?Production $production = null,
        public readonly array $children = []
    ) {
    }

    public static function terminal(Token $token): self
    {
        return new self(
            symbol: $token->symbol(),
            isTerminal: true,
            token: $token
        );
    }

    public static function epsilon(): self
    {
        return new self(
            symbol: Production::EPSILON,
            isTerminal: true
        );
    }

    /**
     * @param ParseTreeNode[] $children
     */
    public static function nonTerminal(string $symbol, Production $production, array $children): self
    {
        return new self(
            symbol: $symbol,
            isTerminal: false,
            production: $production,
            children: $children
        );
    }

    /**
     * Retorna a sequência de símbolos terminais da fronteira (folhas, ignorando λ).
     * Propriedade formal: a fronteira da CST de uma cadeia aceita w deve ser exatamente w.
     *
     * @return string[]
     */
    public function yieldSymbols(): array
    {
        if ($this->isTerminal) {
            if ($this->symbol === Production::EPSILON) {
                return [];
            }
            return [$this->symbol];
        }

        $yield = [];
        foreach ($this->children as $child) {
            foreach ($child->yieldSymbols() as $sym) {
                $yield[] = $sym;
            }
        }

        return $yield;
    }

    /**
     * Retorna a cadeia gerada pela fronteira (folhas) da árvore.
     */
    public function yieldString(): string
    {
        return implode('', $this->yieldSymbols());
    }

    public function nodeCount(): int
    {
        $count = 1;
        foreach ($this->children as $child) {
            $count += $child->nodeCount();
        }
        return $count;
    }

    public function height(): int
    {
        if ($this->children === []) {
            return 1;
        }

        $maxChild = 0;
        foreach ($this->children as $child) {
            $maxChild = max($maxChild, $child->height());
        }
        return 1 + $maxChild;
    }

    /**
     * Renderiza a árvore de derivação em formato hierárquico ASCII/Unicode.
     */
    public function renderAscii(): string
    {
        $lines = [$this->formatLabel()];
        $this->appendChildrenAscii($lines, $this->children, '');
        return implode("\n", $lines);
    }

    /**
     * @param string[]        $lines
     * @param ParseTreeNode[] $children
     */
    private function appendChildrenAscii(array &$lines, array $children, string $prefix): void
    {
        $lastIndex = count($children) - 1;

        foreach ($children as $index => $child) {
            $isLast = ($index === $lastIndex);
            $connector = $isLast ? '└── ' : '├── ';
            $lines[] = $prefix . $connector . $child->formatLabel();

            if ($child->children !== []) {
                $nextPrefix = $prefix . ($isLast ? '    ' : '│   ');
                $this->appendChildrenAscii($lines, $child->children, $nextPrefix);
            }
        }
    }

    private function formatLabel(): string
    {
        if ($this->isTerminal) {
            if ($this->token !== null) {
                return sprintf("'%s' (pos %d)", $this->token->lexeme, $this->token->position);
            }
            return Production::EPSILON;
        }

        return $this->symbol;
    }
}
