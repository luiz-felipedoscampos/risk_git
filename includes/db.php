<?php
require_once __DIR__ . '/cripto.php';
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $c = require __DIR__ . '/../config.php';
    $opcoes = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($c['driver'] === 'sqlite') {
        require_once __DIR__ . '/../database/demo.php';
        return $pdo = abrirDemo($opcoes);
    }

    if ($c['driver'] === 'pgsql') {
        require_once __DIR__ . '/../database/postgres.php';
        return $pdo = abrirPostgres($c['url'], $opcoes);
    }

    $dsn = "mysql:host={$c['host']};port={$c['porta']};dbname={$c['banco']};charset=utf8mb4";
    return $pdo = new PDO($dsn, $c['usuario'], $c['senha'], $opcoes);
}

function consultar(string $sql, array $p = []): array
{
    $s = db()->prepare($sql);
    $s->execute($p);
    $linhas = $s->fetchAll();
    // CPF e RG voltam descriptografados
    foreach ($linhas as &$l) foreach (['CPF', 'cpf', 'cpf_cnpj', 'rg'] as $k) if (isset($l[$k]) && is_string($l[$k])) $l[$k] = decifrar($l[$k]);
    unset($l);
    // o Postgres devolve a coluna CPF em minúsculas
    if (isset($linhas[0]['cpf']) && !isset($linhas[0]['CPF'])) foreach ($linhas as &$l) $l['CPF'] = $l['cpf'];
    return $linhas;
}

function um(string $sql, array $p = []): ?array
{
    return consultar($sql, $p)[0] ?? null;
}

function executar(string $sql, array $p = []): int
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s->rowCount();
}
