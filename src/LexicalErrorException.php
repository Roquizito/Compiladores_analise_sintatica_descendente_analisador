<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Exceção lançada quando o analisador léxico encontra um caractere fora do
 * alfabeto terminal Σ = {a, [, ], :, c}.
 */
final class LexicalErrorException extends ParseException
{
    /**
     * @param string   $found    Caractere inválido encontrado.
     * @param int      $position Posição 1-based do caractere na cadeia original.
     * @param string[] $expected Alfabeto terminal aceito.
     */
    public function __construct(
        string $found,
        int $position,
        array $expected = ['a', '[', ']', ':', 'c']
    ) {
        $displayFound = self::formatSymbol($found);
        $expectedList = implode(', ', array_map(
            static fn(string $symbol): string => "'{$symbol}'",
            $expected
        ));

        $message = sprintf(
            "Erro léxico na posição %d: símbolo inválido '%s' fora do alfabeto Σ = {%s}.",
            $position,
            $displayFound,
            $expectedList
        );

        parent::__construct(
            phase: 'LÉXICO',
            found: $displayFound,
            position: $position,
            expected: $expected,
            message: $message
        );
    }

    public function getContext(): string
    {
        return 'Análise Léxica (alfabeto Σ)';
    }
}
