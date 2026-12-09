<?php
// Ajuste aqui a conexão com o seu MySQL
// Na Vercel: se um banco Postgres (Neon) estiver ligado ao projeto, os dados ficam salvos nele
$nuvem = '';
foreach (['DATABASE_URL_UNPOOLED', 'POSTGRES_URL_NON_POOLING', 'DATABASE_URL', 'POSTGRES_URL', 'STORAGE_URL_UNPOOLED', 'STORAGE_URL'] as $nome)
    if ($nuvem === '') $nuvem = (string) getenv($nome);

$config = [
    'driver' => getenv('DB_DRIVER') ?: (getenv('VERCEL') ? ($nuvem !== '' ? 'pgsql' : 'sqlite') : 'mysql'), // sqlite = demonstração
    'url'    => $nuvem,
    'host'   => getenv('DB_HOST') ?: '127.0.0.1',
    'porta'  => getenv('DB_PORT') ?: '3306',
    'banco'  => getenv('DB_NAME') ?: 'banco_risk',
    'usuario'=> getenv('DB_USER') ?: 'root',
    'senha'  => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',   // coloque a senha do Workbench
];
// ajustes só deste computador (usuário do banco, chave dos documentos): veja config.local.exemplo.php
$config += ['chave' => getenv('CHAVE_DADOS') ?: ''];
if (is_file(__DIR__ . '/config.local.php')) $config = array_merge($config, require __DIR__ . '/config.local.php');
return $config;
