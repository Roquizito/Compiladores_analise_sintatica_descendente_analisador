<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Uern\Compiladores\Parser\Grammar;
use Uern\Compiladores\Parser\LexicalErrorException;
use Uern\Compiladores\Parser\Production;
use Uern\Compiladores\Parser\RecursiveDescentParser;
use Uern\Compiladores\Parser\SyntaxErrorException;
use Uern\Compiladores\Parser\TableDrivenParser;

/**
 * Bateria rigorosa de testes e verificação formal para o Analisador LL(1).
 *
 * Cobre:
 *  1. Verificação algorítmica de FIRST, FOLLOW, Tabela Preditiva M e propriedade LL(1).
 *  2. Casos unitários clássicos, Questão 4 e fronteiras sintáticas.
 *  3. Segurança léxica (sentinela '$', UTF-8 multibyte, caracteres de controle, espaços).
 *  4. Invariantes formais da Árvore de Derivação (CST) e da derivação mais à esquerda.
 *  5. Reentrância/reutilização, guarda de profundidade recursiva e estresse linear.
 *  6. Validação diferencial exaustiva em TODAS as 97.656 cadeias de Σ^<=7 comparando:
 *       Oráculo da Gramática Original G0 × RecursiveDescentParser × TableDrivenParser.
 */

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $description): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    echo "[FAIL] {$description}\n";
}

function assertEquals(mixed $expected, mixed $actual, string $description): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo sprintf(
        "[FAIL] %s\n       esperado: %s\n       obtido  : %s\n",
        $description,
        var_export($expected, true),
        var_export($actual, true)
    );
}

/**
 * @param string[] $a
 * @param string[] $b
 */
function assertSameSet(array $a, array $b, string $description): void
{
    sort($a);
    sort($b);
    assertEquals(array_values(array_unique($a)), array_values(array_unique($b)), $description);
}

/**
 * Oráculo independente da Gramática Original G0 (COM recursão à esquerda e SEM fatoração):
 *   S -> S [ A ] | a [ A ]
 *   A -> B | S
 *   B -> C : C | C
 *   C -> c | λ
 *
 * Implementado por programação dinâmica em intervalos w[i..j-1] para provar que a
 * gramática LL(1) transformada reconhece exatamente a mesma linguagem L(G0).
 */
final class OriginalGrammarOracle
{
    /** @var array<string, bool> */
    private array $memo = [];
    private string $w = '';

    public function accepts(string $input): bool
    {
        $this->w = $input;
        $this->memo = [];
        return $this->matchS(0, strlen($input));
    }

    private function matchS(int $i, int $j): bool
    {
        $key = "S:{$i}:{$j}";
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        // S -> a [ A ]
        if ($j - $i >= 3 && $this->w[$i] === 'a' && $this->w[$i + 1] === '[' && $this->w[$j - 1] === ']') {
            if ($this->matchA($i + 2, $j - 1)) {
                return $this->memo[$key] = true;
            }
        }

        // S -> S [ A ]
        if ($j - $i >= 5 && $this->w[$j - 1] === ']') {
            for ($k = $i + 3; $k <= $j - 2; $k++) {
                if ($this->w[$k] === '[' && $this->matchS($i, $k) && $this->matchA($k + 1, $j - 1)) {
                    return $this->memo[$key] = true;
                }
            }
        }

        return $this->memo[$key] = false;
    }

    private function matchA(int $i, int $j): bool
    {
        $key = "A:{$i}:{$j}";
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = ($this->matchB($i, $j) || $this->matchS($i, $j));
    }

    private function matchB(int $i, int $j): bool
    {
        $key = "B:{$i}:{$j}";
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        // B -> C
        if ($this->matchC($i, $j)) {
            return $this->memo[$key] = true;
        }

        // B -> C : C
        for ($k = $i; $k < $j; $k++) {
            if ($this->w[$k] === ':' && $this->matchC($i, $k) && $this->matchC($k + 1, $j)) {
                return $this->memo[$key] = true;
            }
        }

        return $this->memo[$key] = false;
    }

    private function matchC(int $i, int $j): bool
    {
        return $i === $j || ($j === $i + 1 && $this->w[$i] === 'c');
    }
}

$grammar = Grammar::arraySlicingLL1();
$parser = new RecursiveDescentParser();
$tableParser = new TableDrivenParser($grammar);

// =========================================================================
// SUÍTE 1: Propriedades formais FIRST, FOLLOW, Tabela M e LL(1)
// =========================================================================
echo "=== Suíte 1: Verificação Formal da Gramática LL(1) ===\n";

$first = $grammar->computeFirstSets();
$follow = $grammar->computeFollowSets();

assertSameSet(['a'], $first['S'], "FIRST(S) = {a}");
assertSameSet(['[', 'λ'], $first["S'"], "FIRST(S') = {[, λ}");
assertSameSet(['a', 'c', ':', 'λ'], $first['A'], "FIRST(A) = {a, c, :, λ}");
assertSameSet(['c', ':', 'λ'], $first['B'], "FIRST(B) = {c, :, λ}");
assertSameSet([':', 'λ'], $first["B'"], "FIRST(B') = {:, λ}");
assertSameSet(['c', 'λ'], $first['C'], "FIRST(C) = {c, λ}");

assertSameSet([']', '$'], $follow['S'], "FOLLOW(S) = {], $}");
assertSameSet([']', '$'], $follow["S'"], "FOLLOW(S') = {], $}");
assertSameSet([']'], $follow['A'], "FOLLOW(A) = {]}");
assertSameSet([']'], $follow['B'], "FOLLOW(B) = {]}");
assertSameSet([']'], $follow["B'"], "FOLLOW(B') = {]}");
assertSameSet([':', ']'], $follow['C'], "FOLLOW(C) = {:, ]}");

assertTrue($grammar->isLL1(), 'Gramática transformada deve ser estritamente LL(1)');
assertEquals([], $grammar->getLL1Conflicts(), 'Zero conflitos na tabela preditiva M');

// Prova negativa: a gramática original G0 NÃO é LL(1) e deve acusar conflitos
$originalGrammar = new Grammar(
    nonTerminals: ['S', 'A', 'B', 'C'],
    terminals: ['a', '[', ']', ':', 'c'],
    startSymbol: 'S',
    productions: [
        new Production('S', ['S', '[', 'A', ']']),
        new Production('S', ['a', '[', 'A', ']']),
        new Production('A', ['B']),
        new Production('A', ['S']),
        new Production('B', ['C', ':', 'C']),
        new Production('B', ['C']),
        new Production('C', ['c']),
        new Production('C', []),
    ]
);
assertTrue(!$originalGrammar->isLL1(), 'Gramática original G0 deve ser detectada como NÃO-LL(1)');
assertTrue(count($originalGrammar->getLL1Conflicts()) >= 2, 'G0 deve apresentar múltiplos conflitos LL(1)');

$rejectedNonLL1 = false;
try {
    new TableDrivenParser($originalGrammar);
} catch (InvalidArgumentException) {
    $rejectedNonLL1 = true;
}
assertTrue($rejectedNonLL1, 'TableDrivenParser deve recusar gramática não-LL(1)');
echo "[OK] Conjuntos FIRST, FOLLOW, ausência de conflitos em G e detecção de conflitos em G0.\n\n";

// =========================================================================
// SUÍTE 2: Casos Unitários Clássicos e Questão 4
// =========================================================================
echo "=== Suíte 2: Casos Unitários, Questão 4 e Fronteiras Sintáticas ===\n";

$unitCases = [
    // Cadeias válidas
    ['input' => 'a[]',                 'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[c]',                'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[:]',                'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[c:]',               'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[:c]',               'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[c:c]',              'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[c:c][c]',           'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[a[c]][:c]',         'expected' => true,  'errorPos' => null, 'phase' => null], // Q4 Ex1
    ['input' => 'a[a[c:c]][a[:]]',     'expected' => true,  'errorPos' => null, 'phase' => null],
    ['input' => 'a[][c][:][c:][:c][c:c]', 'expected' => true, 'errorPos' => null, 'phase' => null],
    ['input' => 'a[a[a[a[c:c]]]]',     'expected' => true,  'errorPos' => null, 'phase' => null],

    // Cadeias sintaticamente inválidas
    ['input' => '',                    'expected' => false, 'errorPos' => 1,    'phase' => 'SINTÁTICO'],
    ['input' => '   ',                 'expected' => false, 'errorPos' => 4,    'phase' => 'SINTÁTICO'],
    ['input' => 'c[a]',                'expected' => false, 'errorPos' => 1,    'phase' => 'SINTÁTICO'],
    ['input' => '[c]',                 'expected' => false, 'errorPos' => 1,    'phase' => 'SINTÁTICO'],
    ['input' => 'a',                   'expected' => false, 'errorPos' => 2,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[a]',                'expected' => false, 'errorPos' => 4,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[c:]a[c]',           'expected' => false, 'errorPos' => 6,    'phase' => 'SINTÁTICO'], // Q4 Ex2
    ['input' => 'a[c:c:c]',            'expected' => false, 'errorPos' => 6,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[::]',               'expected' => false, 'errorPos' => 4,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[a[c]',              'expected' => false, 'errorPos' => 7,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[c]]',               'expected' => false, 'errorPos' => 5,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[[c]]',              'expected' => false, 'errorPos' => 3,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[c]a[c]',            'expected' => false, 'errorPos' => 5,    'phase' => 'SINTÁTICO'],
    ['input' => 'a[a[c]]]',            'expected' => false, 'errorPos' => 8,    'phase' => 'SINTÁTICO'],
];

foreach ($unitCases as $case) {
    $res = $parser->parse($case['input']);
    assertEquals($case['expected'], $res->accepted, "Aceitação de '{$case['input']}'");

    if ($case['expected']) {
        assertTrue($res->error === null, "Sem erro em '{$case['input']}'");
        assertTrue($res->parseTree !== null, "CST gerada para '{$case['input']}'");
        assertEquals(
            $res->normalizedInput(),
            $res->parseTree->yieldString(),
            "Fronteira (yield) da CST coincide com '{$case['input']}'"
        );

        // Valida derivação mais à esquerda formal (S =>*_lm w)
        $forms = $grammar->reconstructLeftmostDerivation($res->productions);
        $finalForm = str_replace(' ', '', $forms[count($forms) - 1]);
        assertEquals($res->normalizedInput(), $finalForm, "Derivação mais à esquerda produz '{$case['input']}'");
    } else {
        assertTrue($res->error instanceof SyntaxErrorException, "Erro sintático em '{$case['input']}'");
        assertEquals($case['errorPos'], $res->error?->getPosition(), "Posição do erro em '{$case['input']}'");
        assertEquals($case['phase'], $res->error?->getPhase(), "Fase do erro em '{$case['input']}'");
        assertTrue($res->parseTree === null, "CST nula quando rejeitada ('{$case['input']}')");
    }
}
echo sprintf("[OK] %d casos unitários + invariantes de CST e derivação mais à esquerda.\n\n", count($unitCases));

// =========================================================================
// SUÍTE 3: Robustez Léxica (Sentinela '$', UTF-8, Espaços, Controle)
// =========================================================================
echo "=== Suíte 3: Robustez Léxica, Sentinela '$', UTF-8 e Posições Originais ===\n";

$lexicalErrorCases = [
    ['input' => '$',           'pos' => 1, 'found' => '$'],
    ['input' => 'a[c]$',       'pos' => 5, 'found' => '$'],
    ['input' => 'a[c]$xyz',    'pos' => 5, 'found' => '$'],
    ['input' => 'a[$]',        'pos' => 3, 'found' => '$'],
    ['input' => 'a[c]$a[c]',   'pos' => 5, 'found' => '$'],
    ['input' => 'A[c]',        'pos' => 1, 'found' => 'A'],
    ['input' => 'a[C]',        'pos' => 3, 'found' => 'C'],
    ['input' => 'a[1]',        'pos' => 3, 'found' => '1'],
    ['input' => 'a(c)',        'pos' => 2, 'found' => '('],
    ['input' => 'a[ç]',        'pos' => 3, 'found' => 'ç'],
    ['input' => 'á[c]',        'pos' => 1, 'found' => 'á'],
    ['input' => 'a[λ]',        'pos' => 3, 'found' => 'λ'],
    ['input' => "a[\0]",       'pos' => 3, 'found' => '\\0'],
];

foreach ($lexicalErrorCases as $case) {
    $res = $parser->parse($case['input']);
    assertEquals(false, $res->accepted, "Rejeição léxica de '{$case['found']}' na pos {$case['pos']}");
    assertTrue($res->error instanceof LexicalErrorException, "Deve lançar LexicalErrorException");
    assertEquals('LÉXICO', $res->error?->getPhase(), "Fase deve ser LÉXICO");
    assertEquals($case['pos'], $res->error?->getPosition(), "Posição 1-based exata do caractere inválido");
    assertEquals($case['found'], $res->error?->getFound(), "Símbolo inválido íntegro (UTF-8 / controle)");
}

// Preservação da posição original mesmo com espaços em branco
$spacedValid = $parser->parse("  a [ c : c ] \t [ : c ] ");
assertTrue($spacedValid->accepted, 'Cadeia válida com espaços deve ser aceita');
assertEquals("  a [ c : c ] \t [ : c ] ", $spacedValid->input, 'Entrada original não é mutada');
assertEquals('a[c:c][:c]', $spacedValid->normalizedInput(), 'Entrada normalizada correta');
assertEquals('a[c:c][:c]', $spacedValid->parseTree?->yieldString(), 'Fronteira da CST com espaços');

$spacedInvalid = $parser->parse('a [ c : ] a [ c ]');
assertTrue(!$spacedInvalid->accepted, 'Cadeia inválida com espaços deve ser rejeitada');
assertEquals(11, $spacedInvalid->error?->getPosition(), 'Erro sintático deve apontar para a coluna original 11');
assertEquals('a', $spacedInvalid->error?->getFound(), 'Token encontrado na coluna 11 deve ser a');

// Modo estrito de espaços (--strict-ws)
$strictParser = new RecursiveDescentParser(ignoreWhitespace: false);
$strictRes = $strictParser->parse('a [c]');
assertTrue(!$strictRes->accepted, 'Modo estrito deve rejeitar espaço');
assertTrue($strictRes->error instanceof LexicalErrorException, 'Espaço em modo estrito é erro léxico');
assertEquals(2, $strictRes->error?->getPosition(), 'Espaço rejeitado na posição 2');
echo "[OK] Sentinela '$', UTF-8 multibyte, caracteres de controle e preservação de colunas.\n\n";

// =========================================================================
// SUÍTE 4: Reutilização, Guarda de Profundidade e Estresse
// =========================================================================
echo "=== Suíte 4: Reutilização, Limite de Profundidade e Estresse ===\n";

$reusable = new RecursiveDescentParser(maxDepth: 25);
$deepInput = str_repeat('a[', 15) . 'c' . str_repeat(']', 15);
$deepRes = $reusable->parse($deepInput);
assertTrue(!$deepRes->accepted, 'Entrada mais profunda que maxDepth deve falhar com segurança');
assertTrue($deepRes->error instanceof SyntaxErrorException, 'Estouro de profundidade gera SyntaxErrorException');
assertTrue(
    str_contains($deepRes->error?->getMessage() ?? '', 'profundidade recursiva'),
    'Mensagem de profundidade recursiva clara'
);

// Após erro de profundidade, erro léxico e erro sintático, o parser continua 100% íntegro
$reusable->parse('a[$]');
$reusable->parse('a[c:]a[c]');
$afterErrors = $reusable->parse('a[c:c]');
assertTrue($afterErrors->accepted, 'Parser reutilizável sem estado residual após erros');
assertEquals('a[c:c]', $afterErrors->parseTree?->yieldString(), 'CST íntegra após reutilização');

// Estresse: cadeia longa (200 slices encadeados = 1001 caracteres) no TableDrivenParser
$longChain = 'a' . str_repeat('[c:c]', 200);
$longTableRes = $tableParser->parse($longChain);
assertTrue($longTableRes->accepted, 'TableDrivenParser aceita cadeia longa de 1001 caracteres sem recursão');

// Comparação em cadeia média (100 slices = 501 caracteres) entre ambos os parsers
$mediumChain = 'a' . str_repeat('[c:c]', 100);
$mediumRecRes = $parser->parse($mediumChain);
$mediumTabRes = $tableParser->parse($mediumChain);
assertTrue($mediumRecRes->accepted && $mediumTabRes->accepted, 'Ambos aceitam cadeia de 501 caracteres');
assertEquals(
    array_map(static fn(Production $p): string => $p->toString(), $mediumRecRes->productions),
    array_map(static fn(Production $p): string => $p->toString(), $mediumTabRes->productions),
    'Produções idênticas entre RecursiveDescentParser e TableDrivenParser em cadeia longa'
);
echo "[OK] Guarda de profundidade, reentrância e teste de estresse linear.\n\n";

// =========================================================================
// SUÍTE 5: Prova Computacional Exaustiva (Todas as 97.656 cadeias de Σ^<=7)
// =========================================================================
echo "=== Suíte 5: Validação Diferencial Exaustiva (Σ^<=7 = 97.656 cadeias) ===\n";

$alphabet = ['a', '[', ']', ':', 'c'];
$oracle = new OriginalGrammarOracle();
$totalChecked = 0;
$totalAccepted = 0;
$mismatches = 0;

$startTime = microtime(true);

// BFS sobre Σ^0 .. Σ^7
$queue = [''];
$maxLen = 7;

while ($queue !== []) {
    $currentLevel = $queue;
    $queue = [];

    foreach ($currentLevel as $str) {
        $totalChecked++;

        $expectedAccept = $oracle->accepts($str);
        $recRes = $parser->parse($str);
        $tabRes = $tableParser->parse($str);

        if ($recRes->accepted !== $expectedAccept || $tabRes->accepted !== $expectedAccept) {
            $mismatches++;
            if ($mismatches <= 10) {
                echo sprintf(
                    "[FAIL] Divergência em '%s': oracle=%s, recursive=%s, table=%s\n",
                    $str,
                    $expectedAccept ? 'T' : 'F',
                    $recRes->accepted ? 'T' : 'F',
                    $tabRes->accepted ? 'T' : 'F'
                );
            }
        } elseif ($expectedAccept) {
            $totalAccepted++;

            // 1. Mesma sequência exata de produções
            $recProds = array_map(static fn(Production $p): string => $p->toString(), $recRes->productions);
            $tabProds = array_map(static fn(Production $p): string => $p->toString(), $tabRes->productions);
            if ($recProds !== $tabProds) {
                $mismatches++;
                if ($mismatches <= 10) {
                    echo "[FAIL] Derivações divergentes em '{$str}'\n";
                }
            }

            // 2. Fronteira da CST == cadeia original
            if ($recRes->parseTree === null || $recRes->parseTree->yieldString() !== $str) {
                $mismatches++;
                if ($mismatches <= 10) {
                    echo "[FAIL] Fronteira da CST inválida em '{$str}'\n";
                }
            }

            // 3. Reconstrução da derivação mais à esquerda termina em $str
            $forms = $grammar->reconstructLeftmostDerivation($recRes->productions);
            if (str_replace(' ', '', $forms[count($forms) - 1]) !== $str) {
                $mismatches++;
                if ($mismatches <= 10) {
                    echo "[FAIL] Reconstrução de derivação falhou em '{$str}'\n";
                }
            }
        } else {
            // Rejeitada: ambos os parsers LL(1) devem concordar na posição, símbolo e conjunto esperado
            $recErr = $recRes->error;
            $tabErr = $tabRes->error;
            $recExp = $recErr?->getExpected() ?? [];
            $tabExp = $tabErr?->getExpected() ?? [];
            sort($recExp);
            sort($tabExp);

            if (
                $recErr === null
                || $tabErr === null
                || $recErr->getPosition() !== $tabErr->getPosition()
                || $recErr->getFound() !== $tabErr->getFound()
                || $recExp !== $tabExp
            ) {
                $mismatches++;
                if ($mismatches <= 10) {
                    echo sprintf(
                        "[FAIL] Erro divergente em '%s': rec(pos=%s,found=%s) vs tab(pos=%s,found=%s)\n",
                        $str,
                        (string) ($recErr?->getPosition() ?? '-'),
                        $recErr?->getFound() ?? '-',
                        (string) ($tabErr?->getPosition() ?? '-'),
                        $tabErr?->getFound() ?? '-'
                    );
                }
            }
        }

        if (strlen($str) < $maxLen) {
            foreach ($alphabet as $ch) {
                $queue[] = $str . $ch;
            }
        }
    }
}

$elapsedMs = (microtime(true) - $startTime) * 1000;

assertEquals(97656, $totalChecked, 'Deve verificar exatamente 97.656 cadeias (Σ^0..Σ^7)');
assertEquals(0, $mismatches, 'Zero divergências entre Oráculo G0, RecursiveDescentParser e TableDrivenParser');

echo sprintf(
    "[OK] %d cadeias verificadas (%d aceitas, %d rejeitadas, 0 divergências) em %.1f ms.\n\n",
    $totalChecked,
    $totalAccepted,
    $totalChecked - $totalAccepted,
    $elapsedMs
);

echo sprintf("Resumo final: %d asserções aprovadas, %d falhas.\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
