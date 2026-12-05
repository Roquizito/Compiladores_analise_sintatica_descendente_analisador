<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    require __DIR__ . '/index.php';
    return;
}

require_once __DIR__ . '/src/autoload.php';

use Uern\Compiladores\Parser\Grammar;
use Uern\Compiladores\Parser\ParseResult;
use Uern\Compiladores\Parser\RecursiveDescentParser;

/**
 * Calcula o comprimento em caracteres UTF-8 (fallback seguro sem mbstring).
 */
function utf8Length(string $text): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }

    return strlen(preg_replace('/[\x80-\xBF]/', '', $text) ?? $text);
}

/**
 * Imprime de forma formatada o resultado da análise sintática.
 */
function printResult(
    ParseResult $result,
    Grammar $grammar,
    string $label = '',
    bool $showTree = false,
    bool $showDerivation = false
): void {
    $separator = str_repeat('=', 76);
    echo "{$separator}\n";

    if ($label !== '') {
        echo "{$label}\n";
    }

    echo sprintf("Cadeia analisada : %s (%d caracteres)\n", $result->input, utf8Length($result->input));
    echo sprintf("Status           : %s\n", $result->accepted ? 'ACEITA' : 'REJEITADA');
    echo str_repeat('-', 76) . "\n";

    foreach ($result->trace as $index => $step) {
        echo sprintf("%02d. %s\n", $index + 1, $step);
    }

    if ($result->error !== null) {
        $pos = $result->error->getPosition();
        echo str_repeat('-', 76) . "\n";
        echo sprintf(
            "Resumo do erro   : Fase %s | Posição %d | Símbolo '%s' | Contexto: %s\n",
            $result->error->getPhase(),
            $pos,
            $result->error->getFound(),
            $result->error->getContext()
        );

        // Ponteiro visual (^) quando a entrada está em uma única linha
        if (!str_contains($result->input, "\n") && !str_contains($result->input, "\r")) {
            $caretOffset = max(0, $pos - 1);
            echo sprintf("Entrada          : %s\n", $result->input);
            echo sprintf("                   %s^ (posição %d)\n", str_repeat(' ', $caretOffset), $pos);
        }
    }

    if ($showDerivation && $result->accepted && $result->productions !== []) {
        echo str_repeat('-', 76) . "\n";
        echo "Derivação mais à esquerda (S =>*_lm w):\n";
        $steps = $grammar->reconstructLeftmostDerivation($result->productions);
        foreach ($steps as $i => $form) {
            $prefix = $i === 0 ? '     ' : '  => ';
            echo "{$prefix}{$form}\n";
        }
    }

    if ($showTree && $result->parseTree !== null) {
        echo str_repeat('-', 76) . "\n";
        echo sprintf(
            "Árvore de Derivação (CST — %d nós, altura %d, fronteira '%s'):\n",
            $result->parseTree->nodeCount(),
            $result->parseTree->height(),
            $result->parseTree->yieldString()
        );
        echo $result->parseTree->renderAscii() . "\n";
    }

    echo "{$separator}\n\n";
}

function printHelp(): void
{
    echo <<<TEXT
Uso: php main.php [OPÇÕES] [CADEIA ...]

Opções:
  --tree        Exibe a Árvore de Derivação (CST) para cadeias aceitas.
  --derivation  Exibe as formas sentenciais da derivação mais à esquerda.
  --table       Exibe FIRST, FOLLOW, Tabela Preditiva M e verificação LL(1).
  --strict-ws   Rejeita espaços em branco como erro léxico (modo estrito sobre Σ).
  -h, --help    Exibe esta ajuda.

Exemplos:
  php main.php
  php main.php --tree --derivation "a[a[c]][:c]"
  php main.php --table
  php main.php "a[c:c][c]" "a[c:]a[c]"

TEXT;
}

$showTree = false;
$showDerivation = false;
$showTable = false;
$strictWhitespace = false;
$expressions = [];

foreach (array_slice($argv, 1) as $arg) {
    match ($arg) {
        '--tree' => $showTree = true,
        '--derivation' => $showDerivation = true,
        '--table' => $showTable = true,
        '--strict-ws' => $strictWhitespace = true,
        '-h', '--help' => (static function (): never {
            printHelp();
            exit(0);
        })(),
        default => $expressions[] = $arg,
    };
}

$grammar = Grammar::arraySlicingLL1();

if ($showTable) {
    echo $grammar->renderAnalysisReport() . "\n\n";
    if ($expressions === []) {
        exit(0);
    }
}

$parser = new RecursiveDescentParser(ignoreWhitespace: !$strictWhitespace);

if ($expressions !== []) {
    foreach ($expressions as $expression) {
        printResult(
            $parser->parse($expression),
            $grammar,
            'Análise via argumento CLI',
            $showTree,
            $showDerivation
        );
    }
    exit(0);
}

// Demonstração padrão com as duas expressões da Questão 4 do trabalho
$examples = [
    'Exemplo 1 (Questão 4 — Cadeia aceita com >= 8 caracteres)' => 'a[a[c]][:c]',
    'Exemplo 2 (Questão 4 — Cadeia com erro no 6º caractere)'   => 'a[c:]a[c]',
];

foreach ($examples as $label => $expression) {
    printResult($parser->parse($expression), $grammar, $label, $showTree, $showDerivation);
}
