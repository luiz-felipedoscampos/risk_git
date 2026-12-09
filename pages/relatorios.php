<?php
$tipo = $_GET['tipo'] ?? 'diario';
if (!in_array($tipo, ['diario', 'mensal', 'anual'], true)) $tipo = 'diario';
$ref = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
$formato = ['diario' => 'Y-m-d', 'mensal' => 'Y-m', 'anual' => 'Y'][$tipo];
$d = DateTime::createFromFormat('!' . $formato, $ref);
if (!$d || $d->format($formato) !== $ref) $d = new DateTime('today');
$ref = $d->format($formato);

if ($tipo === 'mensal') $d->modify('first day of this month');
if ($tipo === 'anual') $d->setDate((int) $d->format('Y'), 1, 1);
$ini = $d->format('Y-m-d');
$fim = (clone $d)->modify(['diario' => '+1 day', 'mensal' => '+1 month', 'anual' => '+1 year'][$tipo])->format('Y-m-d');

$r = resumo($ini, $fim);
$vendas = consultar('SELECT v.*, c.nome cliente, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v
    JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
    WHERE v.data_venda >= ? AND v.data_venda < ? ORDER BY v.data_venda, v.id_venda', [$ini, $fim]);

$serie = [];
if ($tipo === 'mensal') {
    for ($i = 1; $i <= (int) $d->format('t'); $i++) $serie[sprintf('%02d', $i)] = 0;
    foreach ($vendas as $v) $serie[substr($v['data_venda'], 8, 2)] += $v['valor_total'];
} elseif ($tipo === 'anual') {
    $meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $serie = array_fill_keys($meses, 0);
    foreach ($vendas as $v) $serie[$meses[(int) substr($v['data_venda'], 5, 2) - 1]] += $v['valor_total'];
}
?>
<div class="abas naoimprime">
<?php foreach (['diario' => 'Diário', 'mensal' => 'Mensal', 'anual' => 'Anual'] as $k => $t): ?>
    <a class="<?= $k === $tipo ? 'ativo' : '' ?>" href="<?= url('relatorios', ['tipo' => $k]) ?>"><?= $t ?></a>
<?php endforeach ?>
</div>
<form class="busca naoimprime">
    <input type="hidden" name="p" value="relatorios"><input type="hidden" name="tipo" value="<?= $tipo ?>">
    <?php if ($tipo === 'anual'): ?><input type="number" name="ref" min="2000" max="2100" value="<?= e($ref) ?>">
    <?php else: ?><input type="<?= $tipo === 'diario' ? 'date' : 'month' ?>" name="ref" value="<?= e($ref) ?>"><?php endif ?>
    <button class="botao">Gerar</button><button type="button" class="botao sec" data-imprimir>Imprimir</button>
    <?php
    require_once __DIR__ . '/../includes/exportar.php';
    $abas = ['Resumo' => [['Período', 'Faturamento', 'Vendas', 'Ticket médio'], [$ref, (float) $r['total'], (int) $r['qtd'], round($r['qtd'] ? $r['total'] / $r['qtd'] : 0, 2)]],
        'Produtos vendidos' => [['Produto', 'Quantidade', 'Total']], 'Vendedores' => [['Vendedor', 'Vendas', 'Total']], 'Vendas' => [['Nº', 'Data', 'Cliente', 'Vendedor', 'Total']]];
    foreach (produtosVendidos($ini, $fim) as $x) $abas['Produtos vendidos'][] = [$x['produto'], (int) $x['qtd'], (float) $x['total']];
    foreach (rankingFuncionarios($ini, $fim) as $x) $abas['Vendedores'][] = [$x['nome'], (int) $x['qtd'], (float) $x['total']];
    foreach ($vendas as $v) $abas['Vendas'][] = [(int) $v['id_venda'], dataBR($v['data_venda']), $v['cliente'], $v['vendedor'], (float) $v['valor_total']];
    botaoExportar("relatorio-$tipo-$ref", "Relatório $tipo $ref", $abas);
    ?>
</form>
<h2>Relatório <?= ['diario' => 'diário de ' . dataBR($ini), 'mensal' => 'mensal de ' . date('m/Y', strtotime($ini)), 'anual' => 'anual de ' . substr($ini, 0, 4)][$tipo] ?></h2>
<div class="kpis">
    <div class="card kpi destaque"><span>Faturamento</span><strong><?= moeda($r['total']) ?></strong></div>
    <div class="card kpi"><span>Vendas</span><strong><?= (int) $r['qtd'] ?></strong></div>
    <div class="card kpi"><span>Ticket médio</span><strong><?= moeda($r['qtd'] ? $r['total'] / $r['qtd'] : 0) ?></strong></div>
</div>
<?php if ($serie): ?><section class="card"><h2>Faturamento por <?= $tipo === 'mensal' ? 'dia' : 'mês' ?></h2><?= barras($serie) ?></section><?php endif ?>
<div class="duas">
<section class="card"><h2>Produtos vendidos</h2><table><tr><th>Produto</th><th>Qtd</th><th>Total</th></tr>
<?php if (!$vendas): ?><tr><td colspan="3" class="vazio">Sem vendas neste período.</td></tr><?php endif ?>
<?php foreach (produtosVendidos($ini, $fim) as $x): ?><tr><td><?= e($x['produto']) ?></td><td><?= (int) $x['qtd'] ?></td><td><?= moeda($x['total']) ?></td></tr><?php endforeach ?>
</table></section>
<section class="card"><h2>Ranking de vendedores</h2><table><tr><th>Vendedor</th><th>Vendas</th><th>Total</th></tr>
<?php if (!$vendas): ?><tr><td colspan="3" class="vazio">Sem vendas neste período.</td></tr><?php endif ?>
<?php foreach (rankingFuncionarios($ini, $fim) as $x): ?><tr><td><?= e($x['nome']) ?></td><td><?= (int) $x['qtd'] ?></td><td><?= moeda($x['total']) ?></td></tr><?php endforeach ?>
</table></section>
</div>
<section class="card"><h2>Vendas do período</h2><div class="rolagem"><table><tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Vendedor</th><th>Total</th></tr>
<?php foreach ($vendas as $v): ?><tr><td><a class="link" href="<?= url('comprovante', ['id' => $v['id_venda']]) ?>"><?= (int) $v['id_venda'] ?></a></td><td><?= dataBR($v['data_venda']) ?></td><td><?= e($v['cliente']) ?></td><td><?= e($v['vendedor']) ?></td><td><?= moeda($v['valor_total']) ?></td></tr><?php endforeach ?>
<?php if (!$vendas): ?><tr><td colspan="5" class="vazio">Sem vendas neste período.</td></tr><?php endif ?>
</table></div></section>
