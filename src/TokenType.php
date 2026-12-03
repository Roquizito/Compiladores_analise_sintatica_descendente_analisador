<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Conjunto de tokens (terminais da gramática + marcador de fim de entrada).
 *
 * Usar um enum distinto para EOF elimina a ambiguidade com o caractere literal '$'
 * presente na cadeia de entrada.
 */
enum TokenType: string
{
    case A = 'a';
    case LBRACKET = '[';
    case RBRACKET = ']';
    case COLON = ':';
    case C = 'c';
    case EOF = '$';

    /**
     * Mapeia um símbolo do alfabeto terminal Σ = {a, [, ], :, c} para seu TokenType.
     */
    public static function fromTerminalChar(string $char): ?self
    {
        return match ($char) {
            'a' => self::A,
            '[' => self::LBRACKET,
            ']' => self::RBRACKET,
            ':' => self::COLON,
            'c' => self::C,
            default => null,
        };
    }

    /**
     * Retorna a representação textual do terminal na gramática.
     */
    public function symbol(): string
    {
        return $this->value;
    }
}
