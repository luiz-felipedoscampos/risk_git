<?php
// Usuários e acessos — somente o administrador chega aqui (ver index.php)
require_once __DIR__ . '/../includes/cadastro.php';
require_once __DIR__ . '/../includes/abas_iniciais.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bloquear'])) {
    executar('UPDATE funcionarios SET senha_hash = NULL WHERE id_funcionario = ?', [(int) $_POST['bloquear']]);
    ir('funcionarios', ['ok' => 1]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_nova'])) {
    $emp = empresaAdmin();
    $nova = (string) $_POST['admin_nova'];
    if (!podeTentar('troca-admin') || !password_verify((string) ($_POST['admin_atual'] ?? ''), $emp['senha_hash']) || senhaFraca($nova)) ir('funcionarios', ['senha' => 'erro']);
    $hash = password_hash($nova, PASSWORD_DEFAULT);
    executar('UPDATE empresa SET senha_hash = ? WHERE id_empresa = ?', [$hash, $emp['id_empresa']]);
    entrar('a', (int) $emp['id_empresa'], $hash);
    limparTentativas('troca-admin');
    ir('funcionarios', ['ok' => 1]);
}

$mes = [];
foreach (consultar('SELECT id_funcionario, COUNT(*) qtd, SUM(valor_total) total FROM venda WHERE data_venda >= ? GROUP BY id_funcionario', [date('Y-m-01')]) as $l) $mes[$l['id_funcionario']] = $l;

echo '<link rel="stylesheet" href="assets/produtos.css?v=1"><link rel="stylesheet" href="assets/usuarios.css?v=1"><script src="assets/usuarios.js?v=1" defer></script>';

telaCadastro([
    'pagina' => 'funcionarios', 'tabela' => 'funcionarios', 'id' => 'id_funcionario', 'ordem' => 'nome', 'recolher' => true, 'novo' => 'Novo colaborador',
    'campos' => [
        'nome'            => ['rotulo' => 'Nome', 'obrigatorio' => true, 'max' => 50, 'grupo' => 'Dados pessoais'],
        'CPF'             => ['rotulo' => 'CPF', 'tipo' => 'cpf', 'obrigatorio' => true],
        'rg'              => ['rotulo' => 'RG', 'tipo' => 'rg', 'obrigatorio' => true],
        'data_nascimento' => ['rotulo' => 'Data de nascimento', 'tipo' => 'data', 'obrigatorio' => true],
        'contato'         => ['rotulo' => 'Telefone', 'tipo' => 'fone', 'obrigatorio' => true],
        'endereco'        => ['rotulo' => 'Endereço completo', 'obrigatorio' => true, 'max' => 250, 'largo' => true],
        'senha_hash'      => ['rotulo' => 'Senha do colaborador', 'tipo' => 'senha', 'grupo' => 'Acesso ao sistema'],
    ],
    'colunas' => [],
    'painel' => function () use ($mes) {
        $t = um('SELECT COUNT(*) total, COUNT(senha_hash) ativos FROM funcionarios');
        $cartoes = [
            ['Colaboradores', $t['total']],
            ['Com acesso', $t['ativos']],
            ['Sem acesso', $t['total'] - $t['ativos']],
            ['Vendas no mês', moeda(array_sum(array_column($mes, 'total')))],
        ];
        echo '<div class="us-numeros">';
        foreach ($cartoes as [$r, $n]) echo '<article class="card"><small>' . $r . '</small><strong>' . e($n) . '</strong></article>';
        echo '</div>';
        if (($_GET['senha'] ?? '') === 'erro') echo '<div class="aviso erro">Senha atual incorreta, ou nova senha fraca (mínimo 8, com letras e números).</div>';
    },
    'listagem' => function (array $lista) use ($mes) {
        echo '<section class="us-barra"><input type="search" id="us-busca" placeholder="Procurar por nome, RA ou e-mail" aria-label="Procurar colaborador">';
        echo '<div class="us-filtros"><button type="button" class="ativo" data-f="">Todos</button><button type="button" data-f="1">Com acesso</button><button type="button" data-f="0">Sem acesso</button></div></section>';
        echo '<div class="us-grade">';
        foreach ($lista as $l) {
            $id = (int) $l['id_funcionario'];
            $ativo = !empty($l['senha_hash']);
            $v = $mes[$id] ?? ['qtd' => 0, 'total' => 0];
            echo '<article class="card us" data-acesso="' . (int) $ativo . '" data-busca="' . e($l['nome'] . ' ' . raUsuario($id) . ' ' . emailRisk($l['nome'], $id)) . '">';
            echo '<header><i>' . e(iniciais($l['nome'])) . '</i><div><b>' . e($l['nome']) . '</b><small>' . raUsuario($id) . ', ' . e(emailRisk($l['nome'], $id)) . '</small></div></header>';
            echo '<span class="selo ' . ($ativo ? 'ok">Acesso liberado' : 'alerta">Sem acesso') . '</span>';
            echo '<dl><div><dt>Telefone</dt><dd>' . e(formatarFone($l['contato']) ?: '—') . '</dd></div><div><dt>Nascimento</dt><dd>' . dataBR($l['data_nascimento']) . '</dd></div>';
            echo '<div><dt>Vendas no mês</dt><dd>' . (int) $v['qtd'] . '</dd></div><div><dt>Total no mês</dt><dd>' . moeda($v['total']) . '</dd></div></dl>';
            echo '<footer><a class="botao" href="' . url('funcionarios', ['editar' => $id]) . '">' . ($ativo ? 'Editar / senha' : 'Liberar acesso') . '</a>';
            if ($ativo) echo '<form method="post" action="' . url('funcionarios') . '" data-confirmar="Bloquear o acesso deste colaborador?">' . campoCsrf() . '<button class="link" name="bloquear" value="' . $id . '">Bloquear</button></form>';
            echo '<form method="post" action="' . url('funcionarios') . '" data-confirmar="Excluir este colaborador?">' . campoCsrf() . '<button class="link perigo" name="excluir" value="' . $id . '">Excluir</button></form></footer></article>';
        }
        echo '</div><p class="us-vazio" hidden>Nenhum colaborador encontrado.</p>';
        echo '<details class="card recolhe"><summary>Trocar a senha do administrador</summary><form method="post" action="' . url('funcionarios') . '" class="grade">' . campoCsrf();
        echo '<label>Senha atual<input type="password" name="admin_atual" autocomplete="current-password" required></label>';
        echo '<label>Nova senha<input type="password" name="admin_nova" autocomplete="new-password" minlength="8" required></label>';
        echo '<div class="acoes largo"><button class="botao">Trocar senha</button></div></form></details>';
    },
]);
