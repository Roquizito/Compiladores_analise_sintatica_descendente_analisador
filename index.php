<?php

declare(strict_types=1);

require_once __DIR__ . '/src/autoload.php';

use Uern\Compiladores\Parser\Grammar;
use Uern\Compiladores\Parser\Production;
use Uern\Compiladores\Parser\RecursiveDescentParser;

if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function webUtf8Length(string $text): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }

    return strlen(preg_replace('/[\x80-\xBF]/', '', $text) ?? $text);
}

$hasSubmitted = array_key_exists('expr', $_GET);
$input = $hasSubmitted && is_string($_GET['expr']) ? $_GET['expr'] : 'a[a[c]][:c]';

$strictWs = isset($_GET['strict_ws']) && $_GET['strict_ws'] === '1';
$showDerivation = $hasSubmitted ? (isset($_GET['show_derivation']) && $_GET['show_derivation'] === '1') : true;
$showTree = $hasSubmitted ? (isset($_GET['show_tree']) && $_GET['show_tree'] === '1') : true;

$grammar = Grammar::arraySlicingLL1();
$parser = new RecursiveDescentParser(ignoreWhitespace: !$strictWs);
$result = $parser->parse($input);

$firstSets = $grammar->computeFirstSets();
$followSets = $grammar->computeFollowSets();
$ll1Table = $grammar->buildLL1Table();
$ll1Columns = array_merge($grammar->terminals, [Grammar::EOF]);
$ll1Conflicts = $grammar->getLL1Conflicts();

$examples = [
    ['label' => 'Q4 (Aceita)', 'expr' => 'a[a[c]][:c]'],
    ['label' => 'Q4 (Erro pos. 6)', 'expr' => 'a[c:]a[c]'],
    ['label' => 'Aceita (λ)', 'expr' => 'a[]'],
    ['label' => 'Aceita (slicing)', 'expr' => 'a[c:c][c]'],
    ['label' => 'Erro sintático', 'expr' => 'a[c:c:c]'],
    ['label' => 'Erro léxico', 'expr' => 'a[x]'],
    ['label' => 'Cadeia vazia', 'expr' => ''],
];

$buildExampleUrl = static function (string $expr) use ($strictWs, $showDerivation, $showTree): string {
    $params = ['expr' => $expr];
    if ($strictWs) {
        $params['strict_ws'] = '1';
    }
    if ($showDerivation) {
        $params['show_derivation'] = '1';
    }
    if ($showTree) {
        $params['show_tree'] = '1';
    }

    return '?' . http_build_query($params);
};

$derivationSteps = ($showDerivation && $result->accepted && $result->productions !== [])
    ? $grammar->reconstructLeftmostDerivation($result->productions)
    : [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analisador Sintático LL(1) — Teste Interativo</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            background: #f6f8fa;
            color: #1f2328;
            margin: 0;
            padding: 24px 16px;
            line-height: 1.5;
        }
        .container {
            max-width: 920px;
            margin: 0 auto;
        }
        header {
            margin-bottom: 20px;
        }
        header h1 {
            margin: 0 0 4px;
            font-size: 1.5rem;
        }
        header p {
            margin: 0;
            color: #57606a;
            font-size: 0.95rem;
        }
        .card {
            background: #ffffff;
            border: 1px solid #d0d7de;
            border-radius: 8px;
            padding: 18px 20px;
            margin-bottom: 16px;
        }
        .card h2 {
            margin: 0 0 12px;
            font-size: 1.1rem;
        }
        .form-row {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        input[type="text"] {
            flex: 1;
            min-width: 240px;
            padding: 10px 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 1rem;
            border: 1px solid #d0d7de;
            border-radius: 6px;
        }
        button {
            padding: 10px 18px;
            font-size: 0.95rem;
            font-weight: 600;
            background: #0969da;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }
        button:hover {
            background: #0860ca;
        }
        .options {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 12px;
            font-size: 0.9rem;
            color: #424a53;
        }
        .options label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
        }
        .examples {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #eaeef2;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
            font-size: 0.85rem;
        }
        .examples span {
            color: #57606a;
            font-weight: 600;
        }
        .examples a {
            text-decoration: none;
            color: #0969da;
            background: #f0f6fc;
            border: 1px solid #cce2ff;
            padding: 4px 9px;
            border-radius: 999px;
            font-size: 0.85rem;
        }
        .examples a:hover {
            background: #ddf4ff;
        }
        .examples code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .status-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 0.9rem;
        }
        .badge-ok {
            background: #dafbe1;
            color: #116329;
            border: 1px solid #aceebb;
        }
        .badge-err {
            background: #ffebe9;
            color: #cf222e;
            border: 1px solid #ffcecb;
        }
        .meta {
            font-size: 0.92rem;
            color: #424a53;
        }
        .error-box {
            background: #fff8f8;
            border: 1px solid #ffcecb;
            border-radius: 6px;
            padding: 12px 14px;
            margin-bottom: 14px;
            color: #82071e;
            font-size: 0.92rem;
        }
        .error-box p {
            margin: 4px 0;
        }
        pre {
            background: #f6f8fa;
            border: 1px solid #d8dee4;
            border-radius: 6px;
            padding: 12px 14px;
            overflow-x: auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.88rem;
            margin: 8px 0 0;
            line-height: 1.45;
        }
        .error-box pre {
            background: #ffffff;
            border-color: #ffcecb;
            color: #1f2328;
        }
        details summary {
            cursor: pointer;
            font-weight: 600;
            font-size: 1rem;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 0.88rem;
        }
        th, td {
            border: 1px solid #d0d7de;
            padding: 6px 8px;
            text-align: left;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        th {
            background: #f6f8fa;
        }
        .table-wrap {
            overflow-x: auto;
        }
        .muted {
            color: #57606a;
            font-size: 0.88rem;
        }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>Analisador Sintático Descendente Recursivo LL(1)</h1>
        <p>Compiladores e Paradigmas de Programação (UERN) — Alfabeto: <code>Σ = { a, [, ], :, c }</code></p>
    </header>

    <section class="card">
        <form method="get" action="">
            <div class="form-row">
                <input
                    type="text"
                    name="expr"
                    value="<?= h($input) ?>"
                    placeholder="Digite uma cadeia, ex.: a[a[c]][:c]"
                    aria-label="Cadeia de entrada"
                    autofocus
                >
                <button type="submit">Analisar</button>
            </div>

            <div class="options">
                <label>
                    <input type="checkbox" name="show_derivation" value="1" <?= $showDerivation ? 'checked' : '' ?>>
                    Derivação mais à esquerda
                </label>
                <label>
                    <input type="checkbox" name="show_tree" value="1" <?= $showTree ? 'checked' : '' ?>>
                    Árvore de derivação (CST)
                </label>
                <label>
                    <input type="checkbox" name="strict_ws" value="1" <?= $strictWs ? 'checked' : '' ?>>
                    Modo estrito (rejeitar espaços)
                </label>
            </div>
        </form>

        <div class="examples">
            <span>Exemplos rápidos:</span>
            <?php foreach ($examples as $example): ?>
                <a href="<?= h($buildExampleUrl($example['expr'])) ?>">
                    <?= h($example['label']) ?>:
                    <code><?= $example['expr'] === '' ? 'ε' : h($example['expr']) ?></code>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="status-bar">
            <span class="badge <?= $result->accepted ? 'badge-ok' : 'badge-err' ?>">
                <?= $result->accepted ? 'ACEITA' : 'REJEITADA' ?>
            </span>
            <span class="meta">
                Cadeia analisada:
                <strong><code><?= $result->input === '' ? '(vazia)' : h($result->input) ?></code></strong>
                (<?= webUtf8Length($result->input) ?> caracteres)
            </span>
        </div>

        <?php if ($result->error !== null): ?>
            <?php
            $err = $result->error;
            $pos = $err->getPosition();
            $expected = $err->getExpected();
            $singleLine = !str_contains($result->input, "\n") && !str_contains($result->input, "\r");
            $caretOffset = max(0, $pos - 1);
            ?>
            <div class="error-box">
                <p><strong>Fase:</strong> <?= h($err->getPhase()) ?> | <strong>Posição:</strong> <?= $pos ?> | <strong>Contexto:</strong> <?= h($err->getContext()) ?></p>
                <p><strong>Símbolo encontrado:</strong> <code><?= h($err->getFound()) ?></code>
                    <?php if ($expected !== []): ?>
                        | <strong>Esperado:</strong> <code><?= h(implode(', ', $expected)) ?></code>
                    <?php endif; ?>
                </p>
                <p><strong>Diagnóstico:</strong> <?= h($err->getMessage()) ?></p>
                <?php if ($singleLine): ?>
                    <pre><?= h($result->input) . "\n" . str_repeat(' ', $caretOffset) . '^ (posição ' . $pos . ')' ?></pre>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h2>Rastreamento da Análise (<?= count($result->trace) ?> passos)</h2>
        <pre><?php
            foreach ($result->trace as $index => $step) {
                echo h(sprintf("%02d. %s\n", $index + 1, $step));
            }
        ?></pre>
    </section>

    <?php if ($derivationSteps !== []): ?>
        <section class="card">
            <h2>Derivação Mais à Esquerda (S =&gt;*<sub>lm</sub> w)</h2>
            <pre><?php
                foreach ($derivationSteps as $i => $form) {
                    $prefix = $i === 0 ? '     ' : '  => ';
                    echo h($prefix . $form . "\n");
                }
            ?></pre>
        </section>
    <?php endif; ?>

    <?php if ($showTree && $result->parseTree !== null): ?>
        <section class="card">
            <h2>
                Árvore de Derivação (CST)
                <span class="muted">
                    — <?= $result->parseTree->nodeCount() ?> nós, altura <?= $result->parseTree->height() ?>,
                    fronteira <code><?= h($result->parseTree->yieldString()) ?></code>
                </span>
            </h2>
            <pre><?= h($result->parseTree->renderAscii()) ?></pre>
        </section>
    <?php endif; ?>

    <section class="card">
        <details>
            <summary>Gramática LL(1), FIRST / FOLLOW e Tabela Preditiva M</summary>

            <p class="muted" style="margin-top: 12px;">
                Status LL(1):
                <strong><?= $ll1Conflicts === [] ? 'Válida (0 conflitos na tabela M)' : count($ll1Conflicts) . ' conflito(s)' ?></strong>
            </p>

            <pre>S  -&gt; a [ A ] S'
S' -&gt; [ A ] S' | λ
A  -&gt; B | S
B  -&gt; C B'
B' -&gt; : C | λ
C  -&gt; c | λ</pre>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Não-terminal</th>
                            <th>FIRST</th>
                            <th>FOLLOW</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($grammar->nonTerminals as $nt): ?>
                            <tr>
                                <td><?= h($nt) ?></td>
                                <td>{ <?= h(implode(', ', $firstSets[$nt])) ?> }</td>
                                <td>{ <?= h(implode(', ', $followSets[$nt])) ?> }</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>M[N, T]</th>
                            <?php foreach ($ll1Columns as $col): ?>
                                <th><?= h($col) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($grammar->nonTerminals as $nt): ?>
                            <tr>
                                <th><?= h($nt) ?></th>
                                <?php foreach ($ll1Columns as $col): ?>
                                    <?php
                                    $entries = $ll1Table[$nt][$col];
                                    $cell = $entries === []
                                        ? '—'
                                        : implode(' | ', array_map(
                                            static fn(Production $p): string => $p->toString(),
                                            $entries
                                        ));
                                    ?>
                                    <td><?= h($cell) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </section>
</div>
</body>
</html>
