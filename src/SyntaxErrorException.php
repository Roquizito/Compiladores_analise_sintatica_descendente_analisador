<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Exceção lançada quando o analisador sintático encontra um token inesperado
 * em relação à tabela preditiva LL(1) ou excede o limite de profundidade.
 */
final class SyntaxErrorException extends ParseException
{
    /**
     * @param string      $nonTerminal Símbolo (não-terminal ou terminal esperado) em análise.
     * @param string      $found       Símbolo encontrado na entrada (lookahead).
     * @param int         $position    Posição 1-based do caractere na cadeia de entrada.
     * @param string[]    $expected    Lista de símbolos aceitos naquela posição.
     * @param string|null $customMsg   Mensagem customizada opcional (ex.: estouro de profundidade).
     */
    public function __construct(
        private readonly string $nonTerminal,
        string $found,
        int $position,
        array $expected,
        ?string $customMsg = null
    ) {
        $displayFound = self::formatSymbol($found);

        if ($customMsg !== null) {
            $message = $customMsg;
        } else {
            $expectedList = implode(', ', array_map(
                static fn(string $symbol): string => "'{$symbol}'",
                $expected
            ));

            $message = sprintf(
                "Erro sintático na posição %d (caractere '%s') durante a análise de %s. Esperado: %s.",
                $position,
                $displayFound,
                $nonTerminal,
                $expectedList
            );
        }

        parent::__construct(
            phase: 'SINTÁTICO',
            found: $displayFound,
            position: $position,
            expected: $expected,
            message: $message
        );
    }

    public function getNonTerminal(): string
    {
        return $this->nonTerminal;
    }

    public function getContext(): string
    {
        return $this->nonTerminal;
    }
}
