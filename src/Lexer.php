<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Analisador Léxico (Scanner) UTF-8 seguro para o alfabeto Σ = {a, [, ], :, c}.
 *
 * Responsabilidades:
 *  - Separar a entrada em tokens tipados com posição 1-based preservada da entrada original.
 *  - Opcionalmente ignorar espaços em branco ASCII (padrão: true), mantendo as posições exatas.
 *  - Rejeitar símbolos fora de Σ (inclusive '$' literal ou caracteres multibyte UTF-8) com
 *    LexicalErrorException.
 *  - Anexar um token EOF (TokenType::EOF) distinto de qualquer caractere da entrada.
 */
final class Lexer
{
    public function __construct(
        private readonly bool $ignoreWhitespace = true
    ) {
    }

    /**
     * Converte a cadeia de entrada em uma lista de tokens terminada em TokenType::EOF.
     *
     * @return Token[]
     *
     * @throws LexicalErrorException Quando um caractere fora de Σ é encontrado.
     */
    public function tokenize(string $input): array
    {
        $chars = $this->splitUtf8($input);
        $tokens = [];
        $tokenIndex = 0;

        foreach ($chars as $zeroBasedIndex => $char) {
            $position = $zeroBasedIndex + 1;

            if ($this->ignoreWhitespace && $this->isAsciiWhitespace($char)) {
                continue;
            }

            $type = TokenType::fromTerminalChar($char);
            if ($type === null) {
                throw new LexicalErrorException($char, $position);
            }

            $tokenIndex++;
            $tokens[] = new Token(
                type: $type,
                lexeme: $char,
                position: $position,
                tokenIndex: $tokenIndex
            );
        }

        $eofPosition = count($chars) + 1;
        $tokens[] = new Token(
            type: TokenType::EOF,
            lexeme: TokenType::EOF->symbol(),
            position: $eofPosition,
            tokenIndex: $tokenIndex + 1
        );

        return $tokens;
    }

    /**
     * Divide uma string em caracteres UTF-8 preservando bytes inválidos caso ocorram.
     *
     * @return string[]
     */
    private function splitUtf8(string $input): array
    {
        if ($input === '') {
            return [];
        }

        $split = preg_split('//u', $input, -1, PREG_SPLIT_NO_EMPTY);
        if ($split !== false) {
            return $split;
        }

        // Fallback seguro caso a entrada contenha bytes fora de UTF-8 válido
        return str_split($input);
    }

    private function isAsciiWhitespace(string $char): bool
    {
        return $char === ' ' || $char === "\t" || $char === "\n" || $char === "\r";
    }
}
