# Analisador Sintático Descendente Recursivo LL(1) — PHP

Implementação referente ao **Ponto Extra** do Trabalho da 2ª Unidade da disciplina **Compiladores e Paradigmas de Programação (2026.2)** — Departamento de Informática (DI / FANAT / UERN).

## Gramática Original ($G_0$) vs. Gramática LL(1) ($G$)

### Gramática original ($G_0$)
```text
S -> S [ A ] | a [ A ]
A -> B | S
B -> C : C | C
C -> c | λ
```

### Gramática transformada ($G$)
Após a **eliminação da recursão à esquerda imediata** em `S` e a **fatoração à esquerda** em `B`:

```text
S  -> a [ A ] S'
S' -> [ A ] S' | λ
A  -> B | S
B  -> C B'
B' -> : C | λ
C  -> c | λ
```

### Conjuntos FIRST e FOLLOW (calculados algoritmicamente em `src/Grammar.php`

| Não-terminal | `FIRST` | `FOLLOW` |
| :--- | :--- | :--- |
| `S` | `{ a }` | `{ ], $ }` |
| `S'` | `{ [, λ }` | `{ ], $ }` |
| `A` | `{ a, c, :, λ }` | `{ ] }` |
| `B` | `{ c, :, λ }` | `{ ] }` |
| `B'` | `{ :, λ }` | `{ ] }` |
| `C` | `{ c, λ }` | `{ :, ] }` |

> A classe `Grammar` calcula `FIRST`, `FOLLOW` e a tabela preditiva M[N, T \cup \{\$\}] via ponto fixo e comprova formalmente a **ausência total de conflitos LL(1)** (incluindo o uso de `FOLLOW` para as produções anuláveis).

## Garantias Técnicas e Arquitetura

A implementação segue a separação clássica de fases de um compilador, sem dependências externas (PHP 8.1+ puro):

1. **Análise Léxica (`Lexer`, `Token`, `TokenType`, `LexicalErrorException`)**
   - Tokenização segura para **UTF-8** (caracteres multibyte inválidos como `ç` ou `λ` são reportados íntegros na posição exata em caracteres, sem corrupção de bytes).
   - **Sem colisão de sentinela `$`**: `TokenType::EOF` é distinto do caractere literal `$`, impedindo que cadeias malformadas como `a[c]$` ou `a[c]$xyz` sejam aceitas por engano.
   - **Preservação de posições originais**: espaços em branco podem ser ignorados (ou rejeitados via `--strict-ws`) mantendo a coluna 1-based fiel à entrada original para diagnósticos com ponteiro visual (`^`).
   - Distinção clara entre **Erro Léxico** (símbolo fora de $\Sigma = \{a, [, ], :, c\}$) e **Erro Sintático** (token válido em posição inválida na tabela $M$).

2. **Análise Sintática LL(1) (`RecursiveDescentParser`, `ParseTreeNode`, `ParseResult`)**
   - Correspondência 1-para-1 entre cada não-terminal e seu procedimento recursivo guiado pela tabela preditiva $M$.
   - Construção da **Árvore de Derivação (CST — Concrete Syntax Tree)** com renderização hierárquica e verificação da fronteira (*yield*).
   - Registro estruturado das produções aplicadas para reconstrução da **derivação mais à esquerda** ($S \Rightarrow_{lm}^* w$).
   - **Proteção contra estouro de pilha** (`maxDepth` configurável) e limpeza determinística de estado (`finally`) garantindo reentrância/reutilização segura.
   - Complexidade assintótica: **$O(n)$ em tempo e $O(n)$ em espaço**.

3. **Verificação Formal e Validação Cruzada (`Grammar`, `TableDrivenParser`)**
   - `Grammar` calcula `FIRST`, `FOLLOW`, constrói $M[A, a]$ e detecta conflitos LL(1) (inclusive rejeitando gramáticas não-LL(1)).
   - `TableDrivenParser` implementa o analisador preditivo não-recursivo por pilha explícita (Algoritmo 4.19 do *Dragon Book*) para validação cruzada direta contra o `RecursiveDescentParser`.

## Estrutura do Projeto

```text
analisador_ll1_php/
├── index.php                       # Interface web HTML simples para teste no navegador
├── main.php                        # CLI (--tree, --derivation, --table, --strict-ws)
├── README.md
├── src/
│   ├── autoload.php                # Autoloader PSR-4 sem dependências externas
│   ├── Grammar.php                 # Cálculo de FIRST/FOLLOW, Tabela M e prova LL(1)
│   ├── Lexer.php                   # Analisador léxico UTF-8 seguro sobre Σ = {a, [, ], :, c}
│   ├── LexicalErrorException.php   # Exceção de erro léxico (símbolo fora de Σ)
│   ├── ParseException.php          # Classe base abstrata para erros léxicos/sintáticos
│   ├── ParseResult.php             # Resultado imutável (status, tokens, trace, produções, CST, erro)
│   ├── ParseTreeNode.php           # Nó imutável da Árvore de Derivação (CST)
│   ├── Production.php              # Representação formal de produções A -> α
│   ├── RecursiveDescentParser.php  # Analisador descendente recursivo LL(1) com CST e guarda de profundidade
│   ├── SyntaxErrorException.php    # Exceção sintática com posição, contexto e esperados
│   ├── TableDrivenParser.php       # Analisador LL(1) iterativo por pilha (validação cruzada)
│   ├── Token.php                   # Token imutável com posição 1-based preservada
│   └── TokenType.php               # Enum dos terminais + EOF distinto de '$' literal
└── tests/
    └── test_parser.php             # Bateria rigorosa + teste exaustivo de 97.656 cadeias
```

## Como Executar

Requisito: **PHP 8.1+**.

### Interface Web (HTML simples para teste no navegador)

```bash
php -S localhost:8000
```

Acesse `http://localhost:8000` no navegador para testar cadeias interativamente (com exemplos rápidos da Questão 4, rastreamento passo a passo, derivação mais à esquerda, Árvore de Derivação e Tabela Preditiva LL(1)).

### Linha de Comando (CLI)

```bash
# 1. Executar a demonstração padrão com as duas expressões da Questão 4
php main.php

# 2. Exibir também a Árvore de Derivação (CST) e a derivação mais à esquerda
php main.php --tree --derivation

# 3. Exibir FIRST, FOLLOW, Tabela Preditiva M e verificação formal LL(1)
php main.php --table

# 4. Analisar expressões customizadas via linha de comando
php main.php "a[c:c][c]" "a[c:]a[c]"

# 5. Executar a bateria rigorosa de testes automatizados (inclui prova exaustiva)
php tests/test_parser.php
```
