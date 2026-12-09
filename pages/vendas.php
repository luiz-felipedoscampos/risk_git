<?php
$funcionarios = consultar('SELECT id_funcionario, nome FROM funcionarios ORDER BY nome');
$fMes = is_string($_GET['mes'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['mes']) ? $_GET['mes'] : '';
$fVend = (int) ($_GET['vendedor'] ?? 0);

// colunas do gráfico-filtro (últimos 12 meses, respeitando o funcionário)
$fTotais = [];
$desde = date('Y-m-01', strtotime(date('Y-m-01') . ' -11 months'));
$doVendedor = $fVend > 0 ? ' AND id_funcionario = ?' : ($fVend < 0 ? ' AND id_funcionario IS NULL' : ''); // -1 = vendas do administrador
foreach (consultar('SELECT data_venda, valor_total FROM venda WHERE data_venda >= ?' . $doVendedor, $fVend > 0 ? [$desde, $fVend] : [$desde]) as $v) {
    $m = substr($v['data_venda'], 0, 7);
    $fTotais[$m] = ($fTotais[$m] ?? 0) + (float) $v['valor_total'];
}

$onde = [];
$valores = [];
if ($fMes) { $onde[] = 'v.data_venda >= ? AND v.data_venda < ?'; array_push($valores, "$fMes-01", date('Y-m-d', strtotime("$fMes-01 +1 month"))); }
if ($fVend > 0) { $onde[] = 'v.id_funcionario = ?'; $valores[] = $fVend; }
if ($fVend < 0) $onde[] = 'v.id_funcionario IS NULL';
$filtro = $onde ? ' WHERE ' . implode(' AND ', $onde) : '';

$resumo = um('SELECT COUNT(*) qtd, COALESCE(SUM(v.valor_total), 0) total FROM venda v' . $filtro, $valores);
$lista = consultar('SELECT v.*, c.nome cliente, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v
    JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario'
    . $filtro . ' ORDER BY v.data_venda DESC, v.id_venda DESC LIMIT 200', $valores);

$link = fn(string $mes, int $vend) => url('vendas', array_filter(['mes' => $mes, 'vendedor' => $vend]));
$qtd = (int) $resumo['qtd'];

$nomes = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$rotuloMes = fn(string $m) => $nomes[(int) substr($m, 5) - 1] . ' de ' . substr($m, 0, 4);
$meses = [];
for ($i = 11; $i >= 0; $i--) $meses[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
$maior = max(1, ...array_map(fn($m) => $fTotais[$m] ?? 0, $meses));
$quem = $fVend < 0 ? 'Administrador' : '';
foreach ($funcionarios as $f) if ((int) $f['id_funcionario'] === $fVend) $quem = $f['nome'];
?>
<?php require __DIR__ . '/../includes/abas_vendas.php' ?>
<div class="card resumo naoimprime">
    <div class="resumo-numero">
        <span><?= $fMes ? $rotuloMes($fMes) : 'Todo o período' ?><?= $quem ? ', ' . e($quem) : '' ?></span>
        <strong><?= moeda($resumo['total']) ?></strong>
        <p><b><?= $qtd ?></b> <?= (int) $qtd === 1 ? 'venda' : 'vendas' ?>, ticket médio <b><?= moeda($qtd ? $resumo['total'] / $qtd : 0) ?></b></p>
        <?php if ($onde): ?><a class="limpar" href="<?= url('vendas') ?>">✕ Limpar filtros</a><?php endif ?>
    </div>
    <div class="resumo-grafico">
        <div class="resumo-topo">
            <div><h2 style="margin:0">Faturamento por mês<?= $quem ? ' de ' . e($quem) : '' ?></h2><small>Últimos 12 meses. Clique em um mês para filtrar.</small></div>
            <form method="get" action="index.php">
                <input type="hidden" name="p" value="vendas"><?php if ($fVend): ?><input type="hidden" name="vendedor" value="<?= $fVend ?>"><?php endif ?>
                <input type="month" name="mes" max="<?= date('Y-m') ?>" value="<?= e($fMes) ?>" aria-label="Escolher outro mês" data-enviar>
            </form>
        </div>
        <div class="colunas">
        <?php foreach ($meses as $m): $t = $fTotais[$m] ?? 0; $ativo = $fMes === $m; ?>
            <a href="<?= e($link($ativo ? '' : $m, $fVend)) ?>" class="<?= $ativo ? 'ativo' : '' ?>" data-dica="<?= e(moeda($t)) ?>" aria-label="<?= e($rotuloMes($m) . ': ' . moeda($t)) ?>">
                <i><b style="height:<?= max(4, round($t / $maior * 100)) ?>%"></b></i>
                <span><?= mb_substr($nomes[(int) substr($m, 5) - 1], 0, 3) ?></span>
            </a>
        <?php endforeach ?>
        </div>
    </div>
</div>

<div class="equipe naoimprime">
    <a href="<?= e($link($fMes, 0)) ?>" class="<?= $fVend ? '' : 'ativo' ?>"><i></i>Toda a equipe</a>
    <a href="<?= e($link($fMes, -1)) ?>" class="<?= $fVend < 0 ? 'ativo' : '' ?>"><i>AD</i>Administrador</a>
    <?php foreach ($funcionarios as $f): $id = (int) $f['id_funcionario']; ?>
    <a href="<?= e($link($fMes, $id)) ?>" class="<?= $fVend === $id ? 'ativo' : '' ?>"><i><?= e(iniciais($f['nome'])) ?></i><?= e($f['nome']) ?></a>
    <?php endforeach ?>
</div>

<section class="card"><div class="topo"><h2><?= $onde ? 'Vendas filtradas' : 'Últimas vendas' ?></h2>
<input type="search" class="procura naoimprime" placeholder="Procurar cliente ou nº" aria-label="Procurar na lista" data-procura="#lista-vendas">
<?php
require_once __DIR__ . '/../includes/exportar.php';
$linhas = [['Nº', 'Data', 'Cliente', 'Vendedor', 'Total']];
foreach (consultar('SELECT v.*, c.nome cliente, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario' . $filtro . ' ORDER BY v.data_venda DESC, v.id_venda DESC', $valores) as $x)
    $linhas[] = [(int) $x['id_venda'], dataBR($x['data_venda']), $x['cliente'], $x['vendedor'], (float) $x['valor_total']];
// segunda aba: uma linha por produto, nas mesmas colunas da importação (dá para exportar, ajustar e importar de novo)
$itens = [['Venda', 'Data', 'CPF/CNPJ', 'Cliente', 'Vendedor', 'Código', 'Produto', 'Quantidade', 'Valor unitário', 'Desconto', 'Pagamento']];
$ultima = 0;
foreach (consultar('SELECT v.id_venda, v.data_venda, v.desconto, v.forma_pagamento, c.nome cliente, c.cpf_cnpj, COALESCE(f.nome, \'Administrador\') vendedor, p.id_produto, p.produto, i.quantidade, i.valor_unitario
    FROM venda v JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
    JOIN itens i ON i.id_venda = v.id_venda JOIN produtos p ON p.id_produto = i.id_produto' . $filtro . ' ORDER BY v.data_venda DESC, v.id_venda DESC, i.id_item', $valores) as $x) {
    $primeira = (int) $x['id_venda'] !== $ultima;
    $ultima = (int) $x['id_venda'];
    $itens[] = [(int) $x['id_venda'], dataBR($x['data_venda']), formatarDoc($x['cpf_cnpj']), $x['cliente'], $x['vendedor'], sprintf('RSK-%04d', $x['id_produto']), $x['produto'],
        (int) $x['quantidade'], (float) $x['valor_unitario'], $primeira ? (float) $x['desconto'] : '', $x['forma_pagamento'] ?? ''];
}
if (!empty($eu['admin'])) echo '<a class="botao sec naoimprime" href="' . e(url('importar_vendas')) . '">Importar planilha</a>';
botaoExportar('vendas-risk-' . ($fMes ?: date('Y-m-d')), 'Histórico de vendas', ['Vendas' => $linhas, 'Itens' => $itens]);
?></div>
<div class="rolagem"><table class="lista" id="lista-vendas">
<tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Vendedor</th><th class="num">Total</th><th></th></tr>
<?php foreach ($lista as $v): ?>
<tr data-texto="<?= e($v['id_venda'] . ' ' . $v['cliente']) ?>"><td class="fraco">#<?= (int) $v['id_venda'] ?></td><td><?= dataBR($v['data_venda']) ?></td><td><?= e($v['cliente']) ?></td>
<td><span class="vend"><i><?= e(iniciais($v['vendedor'])) ?></i><?= e($v['vendedor']) ?></span></td><td class="num"><b><?= moeda($v['valor_total']) ?></b></td>
<td class="num"><a class="imprimir" href="<?= url('comprovante', ['id' => $v['id_venda']]) ?>">Imprimir</a></td></tr>
<?php endforeach ?>
<?php if (!$lista): ?><tr><td colspan="6" class="vazio"><?= $onde ? 'Nenhuma venda com esses filtros.' : 'Nenhuma venda ainda.' ?></td></tr><?php endif ?>
</table></div>
<?php if ($qtd > 200): ?><p class="dica">Mostrando as 200 vendas mais recentes de <?= $qtd ?>.</p><?php endif ?>
</section>
