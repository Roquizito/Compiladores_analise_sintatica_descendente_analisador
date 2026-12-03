<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Representa o resultado imutável de uma execução do analisador sintático.
 */
final class ParseResult
{
    /**
     * @param string              $input       Cadeia original analisada (sem mutação silenciosa).
     * @param bool                $accepted    Indica se a cadeia pertence à linguagem L(G).
     * @param string[]            $trace       Histórico textual das derivações e casamentos efetuados.
     * @param ParseException|null $error       Detalhes do erro (léxico ou sintático), caso rejeitada.
     * @param Token[]             $tokens      Sequência de tokens produzidos pelo analisador léxico.
     * @param Production[]        $productions Sequência exata de produções da derivação mais à esquerda.
     * @param ParseTreeNode|null  $parseTree   Raiz da Árvore de Derivação (CST), quando aceita.
     */
    public function __construct(
        public readonly string $input,
        public readonly bool $accepted,
        public readonly array $trace,
        public readonly ?ParseException $error = null,
        public readonly array $tokens = [],
        public readonly array $productions = [],
        public readonly ?ParseTreeNode $parseTree = null
    ) {
    }

    /**
     * Retorna a cadeia de terminais efetivamente tokenizados (sem espaços nem EOF).
     */
    public function normalizedInput(): string
    {
        $parts = [];
        foreach ($this->tokens as $token) {
            if (!$token->isEof()) {
                $parts[] = $token->lexeme;
            }
        }
        return implode('', $parts);
    }
}
