<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Representa um token imutável produzido pelo analisador léxico.
 */
final class Token
{
    /**
     * @param TokenType $type       Categoria léxica do token.
     * @param string    $lexeme     Lexema original (ou '$' para EOF).
     * @param int       $position   Posição 1-based do caractere na cadeia original.
     * @param int       $tokenIndex Posição 1-based na sequência de tokens.
     */
    public function __construct(
        public readonly TokenType $type,
        public readonly string $lexeme,
        public readonly int $position,
        public readonly int $tokenIndex
    ) {
    }

    public function symbol(): string
    {
        return $this->type->symbol();
    }

    public function isEof(): bool
    {
        return $this->type === TokenType::EOF;
    }
}
