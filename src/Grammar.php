<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

use InvalidArgumentException;

/**
 * Representação formal de uma Gramática Livre de Contexto G = (N, T, P, S)
 * com cálculo algorítmico (ponto fixo) de FIRST, FOLLOW, tabela preditiva M[A, a],
 * verificação formal da propriedade LL(1) e reconstrução de derivação mais à esquerda.
 */
final class Grammar
{
    public const EPSILON = Production::EPSILON;
    public const EOF = '$';

    /** @var array<string, true> */
    private readonly array $nonTerminalMap;

    /** @var array<string, true> */
    private readonly array $terminalMap;

    /** @var array<string, string[]>|null */
    private ?array $firstCache = null;

    /** @var array<string, string[]>|null */
    private ?array $followCache = null;

    /** @var array<string, array<string, Production[]>>|null */
    private ?array $tableCache = null;

    /**
     * @param string[]     $nonTerminals Conjunto N de não-terminais (em ordem de apresentação).
     * @param string[]     $terminals    Conjunto T de terminais (sem $).
     * @param string       $startSymbol  Símbolo inicial S ∈ N.
     * @param Production[] $productions  Conjunto P de produções.
     */
    public function __construct(
        public readonly array $nonTerminals,
        public readonly array $terminals,
        public readonly string $startSymbol,
        public readonly array $productions
    ) {
        $ntMap = [];
        foreach ($nonTerminals as $nt) {
            $ntMap[$nt] = true;
        }
        $tMap = [];
        foreach ($terminals as $t) {
            $tMap[$t] = true;
        }

        if (!isset($ntMap[$startSymbol])) {
            throw new InvalidArgumentException("Símbolo inicial '{$startSymbol}' não pertence a N.");
        }

        $this->nonTerminalMap = $ntMap;
        $this->terminalMap = $tMap;
    }

    /**
     * Fabrica a gramática LL(1) da disciplina (após eliminação de recursão à esquerda
     * em S e fatoração à esquerda em B).
     */
    public static function arraySlicingLL1(): self
    {
        return new self(
            nonTerminals: ['S', "S'", 'A', 'B', "B'", 'C'],
            terminals: ['a', '[', ']', ':', 'c'],
            startSymbol: 'S',
            productions: [
                new Production('S', ['a', '[', 'A', ']', "S'"]),
                new Production("S'", ['[', 'A', ']', "S'"]),
                new Production("S'", []),
                new Production('A', ['B']),
                new Production('A', ['S']),
                new Production('B', ['C', "B'"]),
                new Production("B'", [':', 'C']),
                new Production("B'", []),
                new Production('C', ['c']),
                new Production('C', []),
            ]
        );
    }

    public function isNonTerminal(string $symbol): bool
    {
        return isset($this->nonTerminalMap[$symbol]);
    }

    public function isTerminal(string $symbol): bool
    {
        return isset($this->terminalMap[$symbol]);
    }

    /**
     * Calcula os conjuntos FIRST(X) para todos os não-terminais X ∈ N via ponto fixo.
     *
     * @return array<string, string[]>
     */
    public function computeFirstSets(): array
    {
        if ($this->firstCache !== null) {
            return $this->firstCache;
        }

        /** @var array<string, array<string, true>> $first */
        $first = [];
        foreach ($this->nonTerminals as $nt) {
            $first[$nt] = [];
        }

        $changed = true;
        while ($changed) {
            $changed = false;

            foreach ($this->productions as $production) {
                $lhs = $production->lhs;

                if ($production->isEpsilon()) {
                    if (!isset($first[$lhs][self::EPSILON])) {
                        $first[$lhs][self::EPSILON] = true;
                        $changed = true;
                    }
                    continue;
                }

                $allNullable = true;
                foreach ($production->rhs as $symbol) {
                    if ($this->isTerminal($symbol)) {
                        if (!isset($first[$lhs][$symbol])) {
                            $first[$lhs][$symbol] = true;
                            $changed = true;
                        }
                        $allNullable = false;
                        break;
                    }

                    foreach (array_keys($first[$symbol] ?? []) as $terminal) {
                        if ($terminal === self::EPSILON) {
                            continue;
                        }
                        if (!isset($first[$lhs][$terminal])) {
                            $first[$lhs][$terminal] = true;
                            $changed = true;
                        }
                    }

                    if (!isset($first[$symbol][self::EPSILON])) {
                        $allNullable = false;
                        break;
                    }
                }

                if ($allNullable && !isset($first[$lhs][self::EPSILON])) {
                    $first[$lhs][self::EPSILON] = true;
                    $changed = true;
                }
            }
        }

        $result = [];
        foreach ($this->nonTerminals as $nt) {
            $result[$nt] = $this->orderSymbols(array_keys($first[$nt]));
        }

        $this->firstCache = $result;
        return $result;
    }

    /**
     * Calcula FIRST(α) para uma sequência arbitrária de símbolos α ∈ (N ∪ T)*.
     *
     * @param string[] $sequence
     * @return string[]
     */
    public function computeFirstOfSequence(array $sequence): array
    {
        if ($sequence === []) {
            return [self::EPSILON];
        }

        $firstSets = $this->computeFirstSets();
        $result = [];
        $allNullable = true;

        foreach ($sequence as $symbol) {
            if ($this->isTerminal($symbol)) {
                $result[$symbol] = true;
                $allNullable = false;
                break;
            }

            $symbolFirst = $firstSets[$symbol] ?? [];
            $hasEpsilon = false;
            foreach ($symbolFirst as $sym) {
                if ($sym === self::EPSILON) {
                    $hasEpsilon = true;
                } else {
                    $result[$sym] = true;
                }
            }

            if (!$hasEpsilon) {
                $allNullable = false;
                break;
            }
        }

        if ($allNullable) {
            $result[self::EPSILON] = true;
        }

        return $this->orderSymbols(array_keys($result));
    }

    /**
     * Calcula os conjuntos FOLLOW(X) para todos os não-terminais X ∈ N via ponto fixo.
     *
     * @return array<string, string[]>
     */
    public function computeFollowSets(): array
    {
        if ($this->followCache !== null) {
            return $this->followCache;
        }

        /** @var array<string, array<string, true>> $follow */
        $follow = [];
        foreach ($this->nonTerminals as $nt) {
            $follow[$nt] = [];
        }
        $follow[$this->startSymbol][self::EOF] = true;

        $changed = true;
        while ($changed) {
            $changed = false;

            foreach ($this->productions as $production) {
                $rhs = $production->rhs;
                $count = count($rhs);

                for ($i = 0; $i < $count; $i++) {
                    $symbol = $rhs[$i];
                    if (!$this->isNonTerminal($symbol)) {
                        continue;
                    }

                    $beta = array_slice($rhs, $i + 1);
                    $firstBeta = $this->computeFirstOfSequence($beta);
                    $betaNullable = false;

                    foreach ($firstBeta as $sym) {
                        if ($sym === self::EPSILON) {
                            $betaNullable = true;
                            continue;
                        }
                        if (!isset($follow[$symbol][$sym])) {
                            $follow[$symbol][$sym] = true;
                            $changed = true;
                        }
                    }

                    if ($betaNullable) {
                        foreach (array_keys($follow[$production->lhs]) as $lhsFollowSym) {
                            if (!isset($follow[$symbol][$lhsFollowSym])) {
                                $follow[$symbol][$lhsFollowSym] = true;
                                $changed = true;
                            }
                        }
                    }
                }
            }
        }

        $result = [];
        foreach ($this->nonTerminals as $nt) {
            $result[$nt] = $this->orderSymbols(array_keys($follow[$nt]));
        }

        $this->followCache = $result;
        return $result;
    }

    /**
     * Constrói a tabela preditiva M[A, a] armazenando listas de produções por célula
     * para possibilitar a detecção explícita de conflitos LL(1).
     *
     * @return array<string, array<string, Production[]>>
     */
    public function buildLL1Table(): array
    {
        if ($this->tableCache !== null) {
            return $this->tableCache;
        }

        $columns = array_merge($this->terminals, [self::EOF]);
        $followSets = $this->computeFollowSets();

        /** @var array<string, array<string, Production[]>> $table */
        $table = [];
        foreach ($this->nonTerminals as $nt) {
            $table[$nt] = [];
            foreach ($columns as $col) {
                $table[$nt][$col] = [];
            }
        }

        foreach ($this->productions as $production) {
            $firstAlpha = $this->computeFirstOfSequence($production->rhs);
            $hasEpsilon = false;

            foreach ($firstAlpha as $sym) {
                if ($sym === self::EPSILON) {
                    $hasEpsilon = true;
                    continue;
                }
                $this->addTableEntry($table[$production->lhs][$sym], $production);
            }

            if ($hasEpsilon) {
                foreach ($followSets[$production->lhs] as $followSym) {
                    $this->addTableEntry($table[$production->lhs][$followSym], $production);
                }
            }
        }

        $this->tableCache = $table;
        return $table;
    }

    /**
     * Retorna a lista de conflitos detectados na tabela M[A, a].
     * A gramática é LL(1) se e somente se a lista for vazia.
     *
     * @return string[]
     */
    public function getLL1Conflicts(): array
    {
        $table = $this->buildLL1Table();
        $conflicts = [];

        foreach ($table as $nt => $row) {
            foreach ($row as $terminal => $entries) {
                if (count($entries) > 1) {
                    $prods = implode(' | ', array_map(
                        static fn(Production $p): string => $p->toString(),
                        $entries
                    ));
                    $conflicts[] = sprintf("Conflito em M[%s, %s]: %s", $nt, $terminal, $prods);
                }
            }
        }

        return $conflicts;
    }

    public function isLL1(): bool
    {
        return $this->getLL1Conflicts() === [];
    }

    /**
     * Retorna os terminais esperados (células não vazias) para um não-terminal A na tabela M.
     *
     * @return string[]
     */
    public function expectedLookaheads(string $nonTerminal): array
    {
        $table = $this->buildLL1Table();
        $expected = [];

        foreach ($table[$nonTerminal] ?? [] as $terminal => $entries) {
            if ($entries !== []) {
                $expected[] = $terminal;
            }
        }

        return $expected;
    }

    /**
     * Reconstrói todas as formas sentenciais da derivação mais à esquerda (S =>*_lm w)
     * a partir da sequência de produções aplicadas pelo analisador.
     *
     * @param Production[] $productions
     * @return string[]
     */
    public function reconstructLeftmostDerivation(array $productions): array
    {
        $sentential = [$this->startSymbol];
        $steps = [implode(' ', $sentential)];

        foreach ($productions as $production) {
            $replaced = false;

            foreach ($sentential as $index => $symbol) {
                if (!$this->isNonTerminal($symbol)) {
                    continue;
                }

                if ($symbol !== $production->lhs) {
                    throw new InvalidArgumentException(sprintf(
                        "Derivação mais à esquerda inconsistente: esperado expandir '%s', recebido '%s'.",
                        $symbol,
                        $production->toString()
                    ));
                }

                array_splice($sentential, $index, 1, $production->rhs);
                $replaced = true;
                break;
            }

            if (!$replaced) {
                throw new InvalidArgumentException(sprintf(
                    "Produção '%s' não pode ser aplicada: não há mais não-terminais na forma sentencial.",
                    $production->toString()
                ));
            }

            $steps[] = $sentential === [] ? self::EPSILON : implode(' ', $sentential);
        }

        return $steps;
    }

    /**
     * Gera um relatório tabular com FIRST, FOLLOW, Tabela Preditiva M e status LL(1).
     */
    public function renderAnalysisReport(): string
    {
        $firstSets = $this->computeFirstSets();
        $followSets = $this->computeFollowSets();
        $table = $this->buildLL1Table();
        $columns = array_merge($this->terminals, [self::EOF]);

        $lines = [];
        $lines[] = '=== Conjuntos FIRST e FOLLOW ===';
        foreach ($this->nonTerminals as $nt) {
            $firstStr = '{ ' . implode(', ', $firstSets[$nt]) . ' }';
            $followStr = '{ ' . implode(', ', $followSets[$nt]) . ' }';
            $lines[] = sprintf(
                "  %-3s | FIRST = %s | FOLLOW = %s",
                $nt,
                $this->padUtf8($firstStr, 20),
                $followStr
            );
        }

        $lines[] = '';
        $lines[] = '=== Tabela Preditiva LL(1) M[N, T ∪ {$}] ===';

        $colWidth = 17;
        $header = sprintf('  %-4s', 'N\\T');
        foreach ($columns as $col) {
            $header .= ' | ' . $this->padUtf8($col, $colWidth);
        }
        $lines[] = $header;
        $lines[] = '  ' . str_repeat('-', strlen($header) - 2);

        foreach ($this->nonTerminals as $nt) {
            $rowStr = sprintf('  %-4s', $nt);
            foreach ($columns as $col) {
                $entries = $table[$nt][$col];
                $cell = $entries === []
                    ? '-'
                    : implode(' / ', array_map(static fn(Production $p): string => $p->toString(), $entries));
                $rowStr .= ' | ' . $this->padUtf8($cell, $colWidth);
            }
            $lines[] = $rowStr;
        }

        $conflicts = $this->getLL1Conflicts();
        $lines[] = '';
        $lines[] = sprintf(
            'Verificação formal LL(1): %s (%d conflitos encontrados).',
            $conflicts === [] ? 'VÁLIDA — gramática é estritamente LL(1)' : 'INVÁLIDA',
            count($conflicts)
        );

        return implode("\n", $lines);
    }

    /**
     * @param Production[] $bucket
     */
    private function addTableEntry(array &$bucket, Production $production): void
    {
        foreach ($bucket as $existing) {
            if ($existing->equals($production)) {
                return;
            }
        }
        $bucket[] = $production;
    }

    /**
     * Ordena símbolos de forma determinística seguindo a ordem de T, seguido por $ e λ.
     *
     * @param string[] $symbols
     * @return string[]
     */
    private function orderSymbols(array $symbols): array
    {
        $rank = [];
        foreach ($this->terminals as $index => $terminal) {
            $rank[$terminal] = $index;
        }
        $rank[self::EOF] = count($this->terminals) + 1;
        $rank[self::EPSILON] = count($this->terminals) + 2;

        usort($symbols, static function (string $a, string $b) use ($rank): int {
            return ($rank[$a] ?? 999) <=> ($rank[$b] ?? 999);
        });

        return $symbols;
    }

    private function padUtf8(string $text, int $width): string
    {
        $len = function_exists('mb_strlen')
            ? mb_strlen($text, 'UTF-8')
            : strlen(preg_replace('/[\x80-\xBF]/', '', $text) ?? $text);

        return $text . str_repeat(' ', max(0, $width - $len));
    }
}
