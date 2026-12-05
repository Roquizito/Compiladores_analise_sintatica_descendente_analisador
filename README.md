# Analisador Sintático Descendente Recursivo LL(1) — PHP

Implementação referente ao **Ponto Extra** do Trabalho da 2ª Unidade da disciplina **Compiladores e Paradigmas de Programação (2026.2)** — Departamento de Informática (DI / FANAT / UERN).

## Gramática Original (G_0) vs. Gramática LL(1) (G)

### Gramática original (G_0)
```text
S -> S [ A ] | a [ A ]
A -> B | S
B -> C : C | C
C -> c | λ
```

### Gramática transformada (G)
Após a **eliminação da recursão à esquerda imediata** em `S` e a **fatoração à esquerda** em `B`:

```text
S  -> a [ A ] S'
S' -> [ A ] S' | λ
A  -> B | S
B  -> C B'
B' -> : C | λ
C  -> c | λ
```

### Conjuntos FIRST e FOLLOW (calculados algoritmicamente em `src/Grammar.php`)

| Não-terminal | `FIRST` | `FOLLOW` |
| :--- | :--- | :--- |
| `S` | `{ a }` | `{ ],  }` |
| `S'` | `{ [, λ }` | `{ ],  }` |
| `A` | `{ a, c, :, λ }` | `{ ] }` |
| `B` | `{ c, :, λ }` | `{ ] }` |
| `B'` | `{ :, λ }` | `{ ] }` |
| `C` | `{ c, λ }` | `{ :, ] }` |

### Tabela Preditiva LL(1) `M[N, T ∪ { vazio }]`

| `M[N, T]` | `a` | `[` | `]` | `:` | `c` | `vazio` |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **`S`** | `S -> a [ A ] S'` | — | — | — | — | — |
| **`S'`** | — | `S' -> [ A ] S'` | `S' -> λ` | — | — | `S' -> λ` |
| **`A`** | `A -> S` | — | `A -> B` | `A -> B` | `A -> B` | — |
| **`B`** | — | — | `B -> C B'` | `B -> C B'` | `B -> C B'` | — |
| **`B'`** | — | — | `B' -> λ` | `B' -> : C` | — | — |
| **`C`** | — | — | `C -> λ` | `C -> λ` | `C -> c` | — |

> A classe `Grammar` calcula `FIRST`, `FOLLOW` e a tabela preditiva `M[N, T ∪ {vazio}]` via ponto fixo e comprova formalmente a **ausência total de conflitos LL(1)** (0 conflitos, incluindo o uso de `FOLLOW` para as produções anuláveis).

## Garantias Técnicas e Arquitetura

A implementação segue a separação clássica de fases de um compilador, sem dependências externas (**PHP 8.1+** puro):

1. **Análise Léxica (`Lexer`, `Token`, `TokenType`, `LexicalErrorException`)**
   - Tokenização segura para **UTF-8** (caracteres multibyte inválidos como `ç` ou `λ` são reportados íntegros na posição exata em caracteres, sem corrupção de bytes).
   - **Sem colisão de sentinela `vazio`**: `TokenType::EOF` é distinto do caractere literal `vazio`, impedindo que cadeias malformadas como `a[c]` ou `a[c]xyz` sejam aceitas por engano.
   - **Preservação de posições originais**: espaços em branco podem ser ignorados por padrão (ou rejeitados via `--strict-ws` na CLI / opção de modo estrito na interface web), mantendo a coluna 1-based fiel à entrada original para diagnósticos com ponteiro visual (`^`).
   - Distinção clara entre **Erro Léxico** (símbolo fora de \Sigma = \{a, [, ], :, c\}) e **Erro Sintático** (token válido em posição inválida na tabela M).

2. **Análise Sintática LL(1) (`RecursiveDescentParser`, `ParseTreeNode`, `ParseResult`)**
   - Correspondência 1-para-1 entre cada não-terminal e seu procedimento recursivo guiado pela tabela preditiva $M$.
   - Construção da **Árvore de Derivação (CST — Concrete Syntax Tree)** com renderização hierárquica e verificação da fronteira (*yield*).
   - Registro estruturado das produções aplicadas para reconstrução da **derivação mais à esquerda** ($S \Rightarrow_{lm}^* w$).
   - **Proteção contra estouro de pilha** (`maxDepth` configurável) e limpeza determinística de estado (`finally`) garantindo reentrância/reutilização segura.
   - Complexidade assintótica: **$O(n)$ em tempo e $O(n)$ em espaço**.

3. **Verificação Formal e Validação Cruzada (`Grammar`, `TableDrivenParser`)**
   - `Grammar` calcula `FIRST`, `FOLLOW`, constrói M[A, a] e detecta conflitos LL(1) (inclusive rejeitando gramáticas não-LL(1) como G_0).
   - `TableDrivenParser` implementa o analisador preditivo não-recursivo por pilha explícita (Algoritmo 4.19 do *Dragon Book*) para validação cruzada direta contra o `RecursiveDescentParser`.

4. **Interfaces de Teste (`index.php` e `main.php`)**
   - `index.php` oferece uma interface HTML simples (sem dependências externas nem JavaScript) com exemplos rápidos da Questão 4, rastreamento passo a passo, derivação mais à esquerda, Árvore de Derivação (CST) e Tabela Preditiva LL(1).
   - `main.php` oferece a interface de linha de comando completa (`--tree`, `--derivation`, `--table`, `--strict-ws`, `-h`/`--help`) e redireciona automaticamente para `index.php` caso seja acessado via navegador.

## Estrutura do Projeto

```text
Compiladores_analise_sintatica_descendente_analisador/
├── index.php                       # Interface web HTML simples para teste no navegador
├── main.php                        # CLI (--tree, --derivation, --table, --strict-ws, --help)
├── README.md
├── LICENSE                         # GNU General Public License v3.0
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
    └── test_parser.php             # 5 suítes (227 asserções) + prova exaustiva de 97.656 cadeias
```

## Como Executar

Requisito: **PHP 8.1+**.

```bash
git clone git@github.com:Roquizito/Compiladores_analise_sintatica_descendente_analisador.git
cd Compiladores_analise_sintatica_descendente_analisador
```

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

# 4. Analisar expressões customizadas via linha de comando (opcionalmente com --strict-ws)
php main.php "a[c:c][c]" "a[c:]a[c]"

# 5. Executar a bateria rigorosa de testes automatizados (5 suítes, 227 asserções, 97.656 cadeias)
php tests/test_parser.php
```

## Licença

Este projeto está licenciado sob a **GNU General Public License v3.0** — consulte o arquivo [LICENSE](LICENSE) para mais detalhes.
