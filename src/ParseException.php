<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

use RuntimeException;

/**
 * Classe base para erros detectados durante a análise léxica ou sintática.
 */
abstract class ParseException extends RuntimeException
{
    /**
     * @param string   $phase    Fase do compilador onde o erro ocorreu ('LÉXICO' ou 'SINTÁTICO').
     * @param string   $found    Símbolo/caractere encontrado na entrada.
     * @param int      $position Posição 1-based do caractere na cadeia original.
     * @param string[] $expected Símbolos aceitos naquela posição.
     * @param string   $message  Mensagem formatada do diagnóstico.
     */
    public function __construct(
        private readonly string $phase,
        private readonly string $found,
        private readonly int $position,
        private readonly array $expected,
        string $message
    ) {
        parent::__construct($message);
    }

    public function getPhase(): string
    {
        return $this->phase;
    }

    public function getFound(): string
    {
        return $this->found;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * @return string[]
     */
    public function getExpected(): array
    {
        return $this->expected;
    }

    /**
     * Contexto textual (não-terminal, terminal esperado ou fase léxica).
     */
    abstract public function getContext(): string;

    /**
     * Formata caracteres de controle para exibição segura em diagnósticos.
     */
    protected static function formatSymbol(string $symbol): string
    {
        if ($symbol === "\0") {
            return '\\0';
        }
        if ($symbol === "\n") {
            return '\\n';
        }
        if ($symbol === "\r") {
            return '\\r';
        }
        if ($symbol === "\t") {
            return '\\t';
        }

        return $symbol;
    }
}
