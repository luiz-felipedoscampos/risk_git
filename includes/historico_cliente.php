<?php
// Histórico de compras de um cliente (aberto pela tela de Clientes)
$idCli = (int) $_GET['historico'];
$cli = um('SELECT * FROM clientes WHERE id_cliente = ?', [$idCli]);
if (!$cli) { echo '<div class="aviso erro">Cliente não encontrado.</div>'; return; }
$compras = consultar('SELECT v.*, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v
    LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
    WHERE v.id_cliente = ? ORDER BY v.data_venda DESC, v.id_venda DESC', [$idCli]);
$produtos = [];
foreach (consultar('SELECT i.id_venda, i.quantidade, p.produto FROM itens i JOIN venda v ON v.id_venda = i.id_venda
    JOIN produtos p ON p.id_produto = i.id_produto WHERE v.id_cliente = ? ORDER BY i.id_item', [$idCli]) as $i)
    $produtos[$i['id_venda']][] = $i['quantidade'] . 'x ' . $i['produto'];
$total = array_sum(array_column($compras, 'valor_total'));
$linhas = [['Nº', 'Data', 'Produtos', 'Vendedor', 'Pagamento', 'Total']];
foreach ($compras as $c) $linhas[] = [(int) $c['id_venda'], dataBR($c['data_venda']), implode(', ', $produtos[$c['id_venda']] ?? []), $c['vendedor'], (string) $c['forma_pagamento'], (float) $c['valor_total']];
?>
<div class="acoes naoimprime"><a class="botao sec" href="<?= url('clientes') ?>">← Clientes</a><button type="button" class="botao sec" data-imprimir>Imprimir</button>
<?php botaoExportar('compras-cliente-' . $idCli, 'Compras de ' . $cli['nome'], ['Compras' => $linhas]) ?></div>
<h2>Compras de <?= e($cli['nome']) ?></h2>
<p class="dica"><?= e(formatarDoc($cli['cpf_cnpj'])) ?>, <?= e(formatarFone($cli['telefone'])) ?></p>
<div class="kpis">
    <div class="card kpi destaque"><span>Total comprado</span><strong><?= moeda($total) ?></strong></div>
    <div class="card kpi"><span>Compras</span><strong><?= count($compras) ?></strong></div>
    <div class="card kpi"><span>Última compra</span><strong><?= $compras ? dataBR($compras[0]['data_venda']) : '—' ?></strong></div>
</div>
<section class="card"><div class="rolagem"><table>
<tr><th>Nº</th><th>Data</th><th>Produtos</th><th>Vendedor</th><th>Pagamento</th><th>Total</th></tr>
<?php foreach ($compras as $c): ?>
<tr><td><a class="link" href="<?= url('comprovante', ['id' => $c['id_venda']]) ?>">#<?= (int) $c['id_venda'] ?></a></td><td><?= dataBR($c['data_venda']) ?></td><td><?= e(implode(', ', $produtos[$c['id_venda']] ?? [])) ?></td><td><?= e($c['vendedor']) ?></td><td><?= e($c['forma_pagamento'] ?: '—') ?></td><td><b><?= moeda($c['valor_total']) ?></b></td></tr>
<?php endforeach ?>
<?php if (!$compras): ?><tr><td colspan="6" class="vazio">Este cliente ainda não comprou.</td></tr><?php endif ?>
</table></div></section>
