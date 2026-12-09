<?php
$hoje = date('Y-m-d');
$mesIni = date('Y-m-01');
$mesFim = date('Y-m-d', strtotime('first day of next month'));
$desde = ((int) date('Y') - 10) . '-01-01'; // cobre "5 anos" e o período anterior

// Dados brutos: os totais e gráficos (últimos 12 meses) são montados em assets/painel.js
$vendas = consultar('SELECT v.id_venda, v.data_venda, v.id_funcionario, v.valor_total, c.nome cliente FROM venda v
    JOIN clientes c ON c.id_cliente = v.id_cliente WHERE v.data_venda >= ? ORDER BY v.data_venda', [$desde]);
$itens = consultar('SELECT v.data_venda, v.id_funcionario, p.produto, fo.nome fornecedor, SUM(i.quantidade) qtd, SUM(i.quantidade * i.valor_unitario) total
    FROM itens i JOIN venda v ON v.id_venda = i.id_venda
    JOIN produtos p ON p.id_produto = i.id_produto
    JOIN fornecedores fo ON fo.id_fornecedores = p.id_fornecedor
    WHERE v.data_venda >= ? GROUP BY v.data_venda, v.id_funcionario, p.produto, fo.nome', [$desde]);
$funcionarios = consultar('SELECT id_funcionario, nome FROM funcionarios ORDER BY nome');

$dados = [
    'hoje'   => $hoje,
    'vendas' => array_map(fn($v) => [substr($v['data_venda'], 0, 10), (int) $v['id_funcionario'], (float) $v['valor_total'], (int) $v['id_venda'], $v['cliente']], $vendas),
    'itens'  => array_map(fn($i) => [substr($i['data_venda'], 0, 10), (int) $i['id_funcionario'], $i['produto'], $i['fornecedor'], (int) $i['qtd'], (float) $i['total']], $itens),
    'func'   => [0 => 'Administrador'] + array_column($funcionarios, 'nome', 'id_funcionario'),
];

$baixos = consultar('SELECT produto, quantidade FROM produtos WHERE quantidade < ? ORDER BY quantidade, produto', [ESTOQUE_MINIMO]);
$esgotados = count(array_filter($baixos, fn($b) => (int) $b['quantidade'] === 0));
$ultima = um('SELECT v.*, c.nome cliente, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v
    JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
    ORDER BY v.data_venda DESC, v.id_venda DESC LIMIT 1');
$itensUlt = $ultima ? consultar('SELECT p.produto, i.quantidade FROM itens i JOIN produtos p ON p.id_produto = i.id_produto WHERE i.id_venda = ?', [$ultima['id_venda']]) : [];
$topo = produtosVendidos($mesIni, $mesFim)[0] ?? null;

$h = (int) date('G');
$saudacao = $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite');
$semana = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'][date('w')];
$mes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][date('n') - 1];

$icone = [
    'carteira' => '<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 9h18M15 14.500h2"/>',
    'carrinho' => '<path d="M2 3h3l2.500 12h11L21 7H6"/><circle cx="9" cy="20" r="1.300"/><circle cx="17" cy="20" r="1.300"/>',
    'etiqueta' => '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.500" cy="7.500" r="1.200"/>',
    'alerta'   => '<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>',
];
$svg = fn($n) => '<svg viewBox="0 0 24 24">' . $icone[$n] . '</svg>';
?>
<div class="saudacao">
    <div><h2><?= $saudacao ?></h2><p><?= $semana ?>, <?= date('d') ?> de <?= $mes ?></p></div>
    <details class="novo">
        <summary class="botao">+ Novo ▾</summary>
        <div class="flutuante">
            <a href="<?= url('nova_venda') ?>">Nova venda</a>
            <a href="<?= url('produtos') ?>">Produto</a>
            <a href="<?= url('clientes') ?>">Cliente</a>
            <a href="<?= url('fornecedores') ?>">Fornecedor</a>
            <a href="<?= url('funcionarios') ?>">Funcionário</a>
        </div>
    </details>
</div>

<div id="painel" data-painel-dados="<?= e(json_encode($dados)) ?>">
    <div class="indicadores">
        <?php foreach ([['faturamento', 'carteira', 'Faturamento'], ['vendas', 'carrinho', 'Vendas'], ['ticket', 'etiqueta', 'Ticket médio']] as [$k, $ic, $nome]): ?>
        <article class="card ind <?= $k ?>" data-ind="<?= $k ?>">
            <div class="ind-topo"><span class="ind-icone"><?= $svg($ic) ?></span><em class="variacao" hidden></em></div>
            <span><?= $nome ?></span><strong>-</strong>
            <div class="mini"></div>
        </article>
        <?php endforeach ?>
        <a class="card ind estoque" href="<?= url('produtos') ?>">
            <div class="ind-topo"><span class="ind-icone"><?= $svg('alerta') ?></span><?php if ($esgotados): ?><em class="variacao aviso-est"><?= plural($esgotados, 'esgotado', 'esgotados') ?></em><?php endif ?></div>
            <span>Estoque baixo</span><strong><?= plural(count($baixos), 'produto', 'produtos') ?></strong>
            <p><?= $baixos ? e(implode(', ', array_column($baixos, 'produto'))) : 'Tudo com estoque normal.' ?></p>
        </a>
    </div>

    <section class="card quadro">
        <div class="guias" id="guias">
            <button type="button" data-guia="vendas" class="ativo">Vendas</button>
            <button type="button" data-guia="produtos">Produtos</button>
            <button type="button" data-guia="vendedores">Vendedores</button>
            <button type="button" data-guia="ultima">Última venda</button>
        </div>

        <div class="guia-conteudo vendas-grade" id="g-vendas">
            <div class="area-grafico"><h2 id="titulo-grafico">Vendas</h2><p class="dica" id="sub-grafico"></p><div id="linhas"></div></div>
            <div class="lateral">
                <h2>Fornecedores</h2><p class="dica">Participação nas vendas do período</p>
                <div id="rosca"></div>
                <div id="maior"></div>
            </div>
        </div>

        <div class="guia-conteudo" id="g-produtos" hidden>
            <p class="top-mes"><?php if ($topo): ?>Mais vendido no mês: <b><?= e($topo['produto']) ?></b> (<?= plural((int) $topo['qtd'], 'unidade', 'unidades') ?>, <?= moeda($topo['total']) ?>)<?php else: ?>Sem vendas neste mês.<?php endif ?></p>
            <h3>Produtos mais vendidos no período</h3>
            <ol class="ranking" id="rank-produtos"></ol>
            <h3>Estoque baixo</h3>
            <div class="rolagem"><table><tr><th>Produto</th><th>Quantidade</th><th>Situação</th></tr>
            <?php foreach ($baixos as $b): ?><tr><td><?= e($b['produto']) ?></td><td><?= (int) $b['quantidade'] ?></td><td><?= seloEstoque((int) $b['quantidade']) ?></td></tr><?php endforeach ?>
            <?php if (!$baixos): ?><tr><td colspan="3" class="vazio">Todos os produtos com estoque normal.</td></tr><?php endif ?>
            </table></div>
        </div>

        <div class="guia-conteudo" id="g-vendedores" hidden>
            <h3>Ranking de vendedores no período</h3>
            <ol class="ranking" id="rank-vendedores"></ol>
        </div>

        <div class="guia-conteudo" id="g-ultima" hidden>
            <?php if ($ultima): ?>
            <p><b>Venda <?= (int) $ultima['id_venda'] ?></b>, <?= dataBR($ultima['data_venda']) ?>, para <?= e($ultima['cliente']) ?>. Vendedor: <?= e($ultima['vendedor']) ?></p>
            <ul><?php foreach ($itensUlt as $i): ?><li><?= (int) $i['quantidade'] ?>x <?= e($i['produto']) ?></li><?php endforeach ?></ul>
            <div class="total"><strong><?= moeda($ultima['valor_total']) ?></strong><a class="botao sec" href="<?= url('comprovante', ['id' => $ultima['id_venda']]) ?>">Ver comprovante</a></div>
            <?php else: ?><p class="vazio">Nenhuma venda ainda.</p><?php endif ?>
        </div>
    </section>
</div>
