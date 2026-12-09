<?php
// erros vão para o log, nunca para a tela
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('America/Sao_Paulo');
require __DIR__ . '/includes/seguranca.php';
protegerPedido(); // cabeçalhos e limpeza do que chega do navegador
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/funcoes.php';
require __DIR__ . '/includes/auth.php';

$paginas = [
    'dashboard'    => 'Dashboard',
    'nova_venda'   => 'Vendas', // aba dentro de Vendas
    'vendas'       => 'Vendas',
    'importar_vendas' => 'Vendas', // aberta pela tela de Vendas
    'orcamentos'   => 'Vendas', // aba dentro de Vendas
    'produtos'     => 'Produtos',
    'importar_produtos' => 'Produtos', // aberta pela tela de Produtos
    'clientes'     => 'Clientes',
    'fornecedores' => 'Fornecedores',
    'funcionarios' => 'Usuários',
    'relatorios'   => 'Relatórios',
    'empresa'      => 'Empresa',
    'comprovante'  => 'Comprovante',
    'login'        => 'Entrar',
    'sair'         => 'Sair',
];
$p = $_GET['p'] ?? 'dashboard';
if (!is_string($p) || !isset($paginas[$p])) $p = 'dashboard';
$eu = null;
header('Cache-Control: no-store');

try {
    csrfToken();
    db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        conferirCsrf();
        protegerDocumentos(); // com a chave ligada, criptografa o que ainda estiver aberto
    }
    if ($p === 'sair') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') sair();
        ir('login');
    }
    $eu = usuarioLogado();
    if (!$eu) {
        if ($p !== 'login') ir('login');
        require __DIR__ . '/pages/login.php';
        exit;
    }
    if ($p === 'login') ir('dashboard');
    // só o administrador
    if (!$eu['admin'] && in_array($p, ['funcionarios', 'empresa', 'importar_produtos', 'importar_vendas', 'relatorios'])) ir('dashboard');
    ob_start();
    require __DIR__ . "/pages/$p.php";
    $conteudo = ob_get_clean();
} catch (PDOException $ex) {
    if (ob_get_level()) ob_end_clean();
    error_log($ex->getMessage());
    if (empty($eu)) falhar(); // sem login não mostra o painel (ele lista clientes e produtos)
    if (str_contains($ex->getMessage(), 'orcamento')) exit('Falta atualizar o banco: execute database/orcamento.sql no MySQL Workbench e recarregue a página.');
    if (str_contains($ex->getMessage(), "'id_funcionario' cannot be null")) exit('Falta atualizar o banco: execute database/admin_vende.sql no MySQL Workbench e recarregue a página.');
    if (str_contains($ex->getMessage(), 'forma_pagamento') || str_contains($ex->getMessage(), 'desconto')) exit('Falta atualizar o banco: execute database/pagamento.sql no MySQL Workbench e recarregue a página.');
    if (str_contains($ex->getMessage(), 'sessoes') || str_contains($ex->getMessage(), 'tentativas_login')) exit('Falta atualizar o banco: execute database/seguranca.sql no MySQL Workbench e recarregue a página.');
    if (str_contains($ex->getMessage(), 'senha_hash')) exit('Falta atualizar o banco: execute database/login.sql e database/admin.sql no MySQL Workbench e recarregue a página.');
    $conteudo = '<div class="aviso erro"><b>Não foi possível acessar o banco de dados.</b><br>Confira se o MySQL está ligado, se o script <code>database/banco_risk.sql</code> foi executado e se a senha em <code>config.php</code> está correta.</div>';
} catch (Throwable $ex) {
    if (ob_get_level()) ob_end_clean();
    error_log((string) $ex);
    falhar();
}
require __DIR__ . '/includes/layout.php';
