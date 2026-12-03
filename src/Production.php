<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Representa uma produção formal A -> α de uma Gramática Livre de Contexto.
 * Uma produção vazia (A -> λ) é representada por $rhs = [].
 */
final class Production
{
    public const EPSILON = 'λ';

    /**
     * @param string   $lhs Lado esquerdo (não-terminal).
     * @param string[] $rhs Lado direito (sequência de símbolos; vazio para λ).
     */
    public function __construct(
        public readonly string $lhs,
        public readonly array $rhs
    ) {
    }

    public function isEpsilon(): bool
    {
        return $this->rhs === [];
    }

    public function toString(): string
    {
        $rhsText = $this->isEpsilon()
            ? self::EPSILON
            : implode(' ', $this->rhs);

        return sprintf('%s -> %s', $this->lhs, $rhsText);
    }

    public function equals(self $other): bool
    {
        return $this->lhs === $other->lhs && $this->rhs === $other->rhs;
    }
}
