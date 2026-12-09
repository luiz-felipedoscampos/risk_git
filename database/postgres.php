<?php
// Banco ONLINE (Postgres/Neon) usado na Vercel. As tabelas são criadas sozinhas no primeiro acesso.
function abrirPostgres(string $url, array $opcoes): PDO
{
    $u = parse_url($url);
    if (!$u || empty($u['host'])) throw new RuntimeException('Endereço do banco online inválido.');
    parse_str($u['query'] ?? '', $q);
    $dsn = 'pgsql:host=' . $u['host'] . ';port=' . ($u['port'] ?? 5432) . ';dbname=' . ltrim($u['path'] ?? '', '/')
         . ';sslmode=' . ($q['sslmode'] ?? 'require');
    if (str_starts_with($u['host'], 'ep-')) // Neon: identifica o servidor também em bibliotecas antigas
        $dsn .= ";options='endpoint=" . str_replace('-pooler', '', explode('.', $u['host'])[0]) . "'";
    $pdo = new PDO($dsn, urldecode($u['user'] ?? ''), urldecode($u['pass'] ?? ''), $opcoes);
    if (!$pdo->query("SELECT to_regclass('empresa')")->fetchColumn()) criarTabelas($pdo);
    // bancos criados antes de o administrador poder vender
    if ($pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name IN ('venda','orcamento') AND column_name = 'id_funcionario' AND is_nullable = 'NO'")->fetchColumn())
        $pdo->exec('ALTER TABLE venda ALTER COLUMN id_funcionario DROP NOT NULL; ALTER TABLE orcamento ALTER COLUMN id_funcionario DROP NOT NULL');
    // bancos criados antes da forma de pagamento e do desconto
    if (!$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'venda' AND column_name = 'desconto'")->fetchColumn())
        $pdo->exec('ALTER TABLE venda ADD COLUMN IF NOT EXISTS forma_pagamento VARCHAR(20) NULL, ADD COLUMN IF NOT EXISTS desconto DECIMAL(10,2) NOT NULL DEFAULT 0');
    // regras de segurança nos valores (NOT VALID: vale para o que for gravado daqui em diante)
    $regras = ['ck_produto' => ['produtos', 'quantidade >= 0 AND valor > 0'], 'ck_venda' => ['venda', 'valor_total >= 0 AND desconto >= 0'],
        'ck_item' => ['itens', 'quantidade > 0 AND valor_unitario >= 0'], 'ck_itemorc' => ['itens_orcamento', 'quantidade > 0 AND valor_unitario >= 0']];
    $ja = $pdo->query("SELECT conname FROM pg_constraint WHERE conname LIKE 'ck\_%' AND connamespace = current_schema()::regnamespace")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($regras as $nome => [$tabela, $regra]) {
        if (in_array($nome, $ja, true)) continue;
        try { $pdo->exec("ALTER TABLE $tabela ADD CONSTRAINT $nome CHECK ($regra) NOT VALID"); }
        catch (PDOException $ex) { error_log($ex->getMessage()); }
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS sessoes (conta VARCHAR(20) PRIMARY KEY, versao INT NOT NULL)');
    // colunas maiores para CPF/CNPJ e RG criptografados
    $curtas = $pdo->query("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name IN ('funcionarios','clientes','fornecedores') AND column_name IN ('cpf','cpf_cnpj','rg') AND character_maximum_length < 80")->fetchAll();
    foreach ($curtas as $c) $pdo->exec("ALTER TABLE {$c['table_name']} ALTER COLUMN {$c['column_name']} TYPE VARCHAR(80)");
    return $pdo;
}

function criarTabelas(PDO $pdo): void
{
    // reaproveita o script do MySQL, sem a empresa de exemplo
    $sql = file_get_contents(__DIR__ . '/banco_risk.sql');
    $sql = preg_replace(['/^--.*$/m', '/CREATE DATABASE[^;]*;/', '/USE banco_risk;/', '/INT AUTO_INCREMENT PRIMARY KEY/', '/ENGINE=InnoDB/', '/INSERT INTO empresa[^;]*;/'],
        ['', '', '', 'SERIAL PRIMARY KEY', '', ''], $sql);
    $pdo->beginTransaction();
    $pdo->exec('SELECT pg_advisory_xact_lock(20261204)'); // dois acessos ao mesmo tempo não criam duas vezes
    if (!$pdo->query("SELECT to_regclass('empresa')")->fetchColumn()) $pdo->exec($sql);
    $pdo->commit();
}
