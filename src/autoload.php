<?php

declare(strict_types=1);

namespace Uern\Compiladores\Parser;

/**
 * Autoloader PSR-4 leve e sem dependências externas para o namespace do projeto.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Uern\\Compiladores\\Parser\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
