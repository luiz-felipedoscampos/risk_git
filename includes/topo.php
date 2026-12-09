<?php
// Cabeçalho: título, busca rápida (Ctrl K) e avisos de estoque baixo
$demo = (require __DIR__ . '/../config.php')['driver'] === 'sqlite';
$subtitulos = [
    'dashboard'    => $demo ? 'Números de exemplo para demonstração' : 'Resumo das vendas da loja',
    'nova_venda'   => 'Escolha o vendedor, o cliente e os produtos',
    'vendas'       => 'Histórico de vendas registradas',
    'orcamentos'   => 'Preços combinados com o cliente',
    'produtos'     => 'Cadastro e controle de estoque',
    'importar_produtos' => 'Traga produtos de qualquer planilha',
    'importar_vendas' => 'Traga vendas de uma planilha',
    'clientes'     => 'Cadastro de clientes',
    'fornecedores' => 'Cadastro de fornecedores',
    'funcionarios' => 'Colaboradores e acessos ao sistema',
    'relatorios'   => 'Vendas por dia, mês e ano',
    'empresa'      => 'Dados que saem no comprovante',
    'comprovante'  => 'Comprovante da venda',
];
$indice = $avisos = [];
try {
    foreach (consultar('SELECT p.id_produto, p.produto, p.quantidade, f.nome fornecedor FROM produtos p LEFT JOIN fornecedores f ON f.id_fornecedores = p.id_fornecedor ORDER BY p.produto') as $l) {
        $indice[] = [$l['produto'], 'Produto', url('produtos', ['busca' => $l['produto']])];
        if ($l['quantidade'] < ESTOQUE_MINIMO) $avisos[] = $l;
    }
    foreach (consultar('SELECT nome FROM clientes ORDER BY nome') as $l) {
        $indice[] = [$l['nome'], 'Cliente', url('clientes', ['busca' => $l['nome']])];
    }
    usort($avisos, fn($a, $b) => $a['quantidade'] <=> $b['quantidade']);
} catch (PDOException $ex) {
    error_log($ex->getMessage()); // o erro de conexão já aparece na página
}
?>
<header class="topbar">
    <a class="id-r" href="<?= url('dashboard') ?>" title="Início" aria-label="RISK, ir para o início"><img src="assets/logo/risk-simbolo.svg?v=2" alt="" width="46" height="46"></a>
    <div>
        <h1><?= e($p === 'dashboard' ? 'Visão geral' : $paginas[$p]) ?></h1>
        <p><?= e($subtitulos[$p]) ?></p>
    </div>
    <div class="identidade">
        <div class="perfil">
            <button type="button" id="perfil" title="Perfil" aria-label="Perfil" aria-expanded="false">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="8.500" r="4"/><path d="M4 21c.8-4.500 4-6.500 8-6.500s7.200 2 8 6.500"/></svg>
            </button>
            <div class="flutuante" id="menu-perfil" hidden>
                <b><?= e($eu['nome'] ?? 'Perfil da loja') ?></b>
                <?php if (!empty($eu['admin'])): ?>
                <a href="<?= url('funcionarios') ?>"><span>Usuários e acessos</span></a>
                <a href="<?= url('empresa') ?>"><span>Dados da empresa</span></a>
                <?php endif ?>
                <form method="post" action="<?= url('sair') ?>" class="sair"><?= campoCsrf() ?><button>Sair</button></form>
            </div>
        </div>
    </div>
    <div class="ferramentas">
        <div class="pesquisa">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
            <input type="search" id="pesquisa" placeholder="Buscar produtos, clientes..." aria-label="Buscar produtos e clientes" autocomplete="off" data-indice="<?= e(json_encode($indice)) ?>">
            <kbd>Ctrl K</kbd>
            <div class="flutuante" id="resultados" hidden></div>
        </div>
        <div class="avisos">
            <button type="button" id="sino" aria-expanded="false" aria-label="Avisos de estoque (<?= count($avisos) ?>)">
                <svg viewBox="0 0 24 24"><path d="M6 16V10a6 6 0 0112 0v6l1.500 2h-15zM10 21h4"/></svg>
                <?php if ($avisos): ?><i><?= min(count($avisos), 99) ?></i><?php endif ?>
            </button>
            <div class="flutuante" id="lista-avisos" hidden>
                <div class="nt-topo">
                    <b>Notificações</b>
                    <span><?= !$avisos ? 'Tudo em dia' : (count($avisos) === 1 ? '1 produto para repor' : count($avisos) . ' produtos para repor') ?></span>
                </div>
                <div class="nt-lista">
                <?php
                $grupos = ['Esgotados' => array_filter($avisos, fn($a) => $a['quantidade'] <= 0), 'Acabando' => array_filter($avisos, fn($a) => $a['quantidade'] > 0)];
                foreach ($grupos as $titulo => $grupo): if (!$grupo) continue; ?>
                    <h4><?= $titulo ?></h4>
                    <?php foreach ($grupo as $a): $q = (int) $a['quantidade']; ?>
                    <a class="nt-item<?= $q <= 0 ? ' zero' : '' ?>" href="<?= e(url('produtos', ['editar' => $a['id_produto']])) ?>">
                        <em><b><?= $q ?></b>un.</em>
                        <span><strong><?= e($a['produto']) ?></strong><small><?= sprintf('RSK-%04d', $a['id_produto']) ?><?= $a['fornecedor'] ? ', ' . e($a['fornecedor']) : '' ?></small></span>
                        <u>Repor</u>
                    </a>
                    <?php endforeach ?>
                <?php endforeach ?>
                <?php if (!$avisos): ?><p class="nt-vazio">Nenhum produto com menos de <?= ESTOQUE_MINIMO ?> unidades.</p><?php endif ?>
                </div>
                <a class="nt-rodape" href="<?= e(url('produtos')) ?>">Ver todo o estoque</a>
            </div>
        </div>
    </div>
</header>
