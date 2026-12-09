<?php
// Orçamentos: lista, impressão e transformação em venda
$id = (int) ($_GET['id'] ?? 0);
$erro = '';
$hoje = date('Y-m-d');
$numero = fn($n) => str_pad((string) $n, 6, '0', STR_PAD_LEFT);
$situacao = fn(array $o) => $o['id_venda'] ? ['Virou venda', 'ok'] : ($o['validade'] < $hoje ? ['Vencido', 'alerta'] : ['Em aberto', 'ok']);
$base = 'SELECT o.*, c.nome cliente, c.cpf_cnpj, c.telefone, COALESCE(f.nome, \'Administrador\') vendedor FROM orcamento o
    JOIN clientes c ON c.id_cliente = o.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = o.id_funcionario';
$itensDe = fn(int $n) => consultar('SELECT i.*, p.produto, p.quantidade estoque FROM itens_orcamento i JOIN produtos p ON p.id_produto = i.id_produto WHERE i.id_orcamento = ? ORDER BY i.id_item_orcamento', [$n]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $o = um('SELECT * FROM orcamento WHERE id_orcamento = ?', [$id]);
    if (!$o) $erro = 'Orçamento não encontrado.';
    elseif ($o['id_venda']) $erro = 'Este orçamento já virou venda.';
    elseif ($acao === 'excluir' && !$eu['admin'] && (int) $o['id_funcionario'] !== $eu['id_funcionario']) $erro = 'Só quem fez o orçamento ou o administrador pode excluir.';
    elseif ($acao === 'excluir') {
        executar('DELETE FROM orcamento WHERE id_orcamento = ? AND id_venda IS NULL', [$id]);
        ir('orcamentos', ['ok' => 1]);
    } elseif ($acao === 'vender') {
        if ($o['validade'] < $hoje) $erro = 'Orçamento vencido. Faça um novo com os preços de hoje.';
        else {
            $pdo = db();
            $pdo->beginTransaction(); // ou grava tudo, ou nada
            try {
                executar('INSERT INTO venda (id_funcionario, id_cliente, data_venda, valor_total) VALUES (?,?,?,?)', [$o['id_funcionario'], $o['id_cliente'], $hoje, $o['valor_total']]);
                $idVenda = (int) $pdo->lastInsertId();
                if (executar('UPDATE orcamento SET id_venda = ? WHERE id_orcamento = ? AND id_venda IS NULL', [$idVenda, $id]) !== 1) throw new DomainException('Este orçamento já virou venda.');
                foreach ($itensDe($id) as $i) {
                    if (executar('UPDATE produtos SET quantidade = quantidade - ? WHERE id_produto = ? AND quantidade >= ?', [$i['quantidade'], $i['id_produto'], $i['quantidade']]) !== 1)
                        throw new DomainException("Estoque insuficiente de {$i['produto']} (disponível: {$i['estoque']}).");
                    executar('INSERT INTO itens (id_produto, id_venda, quantidade, valor_unitario) VALUES (?,?,?,?)', [$i['id_produto'], $idVenda, $i['quantidade'], $i['valor_unitario']]); // vale o preço orçado
                }
                $pdo->commit();
                ir('comprovante', ['id' => $idVenda, 'ok' => 1]);
            } catch (DomainException $ex) {
                $pdo->rollBack();
                $erro = $ex->getMessage();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
        }
    }
}

require __DIR__ . '/../includes/abas_vendas.php';
require_once __DIR__ . '/../includes/exportar.php';
if ($erro) echo '<div class="aviso erro">' . e($erro) . '</div>';
$o = $id ? um("$base WHERE o.id_orcamento = ?", [$id]) : null;

if (!$o):
    $lista = consultar("$base ORDER BY o.id_orcamento DESC");
    $linhas = [['Nº', 'Data', 'Validade', 'Cliente', 'Vendedor', 'Total', 'Situação']];
    foreach ($lista as $x) $linhas[] = [(int) $x['id_orcamento'], dataBR($x['data_orcamento']), dataBR($x['validade']), $x['cliente'], $x['vendedor'], (float) $x['valor_total'], $situacao($x)[0]];
?>
<section class="card"><div class="topo"><h2>Orçamentos</h2>
<input type="search" class="procura naoimprime" placeholder="Procurar cliente ou nº" aria-label="Procurar na lista" data-procura="#lista-orcamentos">
<?php botaoExportar('orcamentos-risk-' . $hoje, 'Orçamentos', ['Orçamentos' => $linhas]) ?></div>
<div class="rolagem"><table class="lista" id="lista-orcamentos">
<tr><th>Nº</th><th>Data</th><th>Válido até</th><th>Cliente</th><th>Vendedor</th><th class="num">Total</th><th>Situação</th><th></th></tr>
<?php foreach ($lista as $x): [$nome, $cor] = $situacao($x); ?>
<tr data-texto="<?= e($x['id_orcamento'] . ' ' . $x['cliente']) ?>"><td class="fraco">#<?= (int) $x['id_orcamento'] ?></td><td><?= dataBR($x['data_orcamento']) ?></td><td><?= dataBR($x['validade']) ?></td><td><?= e($x['cliente']) ?></td><td><?= e($x['vendedor']) ?></td><td class="num"><b><?= moeda($x['valor_total']) ?></b></td><td><span class="selo <?= $cor ?>"><?= $nome ?></span></td>
<td class="num"><a class="imprimir" href="<?= url('orcamentos', ['id' => $x['id_orcamento']]) ?>">Abrir</a></td></tr>
<?php endforeach ?>
<?php if (!$lista): ?><tr><td colspan="8" class="vazio">Nenhum orçamento ainda. Em "+ Nova venda", monte o carrinho e clique em "Salvar orçamento".</td></tr><?php endif ?>
</table></div></section>
<?php else:
    $itens = $itensDe($id);
    $emp = um('SELECT * FROM empresa ORDER BY id_empresa') ?? [];
    [$nome, $cor] = $situacao($o);
    $linhas = [['Código', 'Produto', 'Quantidade', 'Valor unitário', 'Subtotal']];
    foreach ($itens as $i) $linhas[] = [sprintf('RSK-%04d', $i['id_produto']), $i['produto'], (int) $i['quantidade'], (float) $i['valor_unitario'], round($i['quantidade'] * $i['valor_unitario'], 2)];
    $linhas[] = ['', 'TOTAL', array_sum(array_column($itens, 'quantidade')), '', (float) $o['valor_total']];
    // mesmo visual do comprovante de venda
    if (preg_match('/<style>.*?<\/style>/s', file_get_contents(__DIR__ . '/comprovante.php'), $estilo)) echo $estilo[0];
?>
<div class="rec-area">
<div class="acoes naoimprime" style="flex-wrap:wrap">
    <?php if (!$o['id_venda'] && $o['validade'] >= $hoje): ?>
    <form method="post" action="<?= url('orcamentos', ['id' => $id]) ?>" data-confirmar="Registrar a venda e baixar o estoque?"><?= campoCsrf() ?><button class="botao" name="acao" value="vender">Virar venda</button></form>
    <?php endif ?>
    <button type="button" class="botao sec" data-imprimir>Imprimir / salvar PDF</button>
    <?php botaoExportar('orcamento-' . $numero($id), 'Orçamento Nº ' . $id, ['Orçamento' => [['Campo', 'Valor'], ['Número', $id], ['Data', dataBR($o['data_orcamento'])], ['Válido até', dataBR($o['validade'])], ['Cliente', $o['cliente']], ['Vendedor', $o['vendedor']], ['Total', (float) $o['valor_total']]], 'Itens' => $linhas], false) ?>
    <?php if ($o['id_venda']): ?><a class="botao sec" href="<?= url('comprovante', ['id' => $o['id_venda']]) ?>">Ver a venda</a>
    <?php else: ?><form method="post" action="<?= url('orcamentos', ['id' => $id]) ?>" data-confirmar="Excluir este orçamento?"><?= campoCsrf() ?><button class="botao sec" name="acao" value="excluir">Excluir</button></form><?php endif ?>
    <span class="selo <?= $cor ?>"><?= $nome ?></span>
</div>
<article class="recibo">
    <div class="rec-topo">
        <div>
            <img class="na-tela" src="assets/logo/risk-logo-branca.svg?v=2" alt="RISK"><img class="no-papel" src="assets/logo/risk-logo-escura.svg?v=1" alt="RISK">
            <p><?= e($emp['razao_social'] ?? '') ?><br>CNPJ <?= e(formatarDoc($emp['cnpj'] ?? '')) ?><br><?= e($emp['endereco'] ?? '') ?><br><?= e(formatarFone($emp['telefone'] ?? '')) ?> · <?= e($emp['email'] ?? '') ?></p>
        </div>
        <div class="rec-num"><span>Orçamento</span><strong>Nº <?= $numero($id) ?></strong><p><?= dataBR($o['data_orcamento']) ?> · válido até <?= dataBR($o['validade']) ?></p></div>
    </div>
    <div class="rec-dados">
        <div><small>Cliente</small><b><?= e($o['cliente']) ?></b>CPF/CNPJ: <?= e(formatarDoc($o['cpf_cnpj'])) ?><br>Telefone: <?= e(formatarFone($o['telefone'])) ?></div>
        <div><small>Vendedor</small><b><?= e($o['vendedor']) ?></b>Itens: <?= count($itens) ?><br>Unidades: <?= array_sum(array_column($itens, 'quantidade')) ?></div>
    </div>
    <div class="rec-itens"><table>
        <tr><th>Código</th><th>Produto</th><th class="n">Qtd</th><th class="n">Unitário</th><th class="n">Subtotal</th></tr>
        <?php foreach ($itens as $i): ?>
        <tr><td><span class="rec-cod"><?= sprintf('RSK-%04d', $i['id_produto']) ?></span></td><td><?= e($i['produto']) ?></td><td class="n"><?= (int) $i['quantidade'] ?></td><td class="n"><?= moeda($i['valor_unitario']) ?></td><td class="n"><b><?= moeda($i['quantidade'] * $i['valor_unitario']) ?></b></td></tr>
        <?php endforeach ?>
    </table></div>
    <div class="rec-total"><div>Total do orçamento<small>Preços válidos até <?= dataBR($o['validade']) ?></small></div><strong><?= moeda($o['valor_total']) ?></strong></div>
    <p class="rec-pe">Orçamento não é venda: os produtos não ficam reservados. Documento sem valor fiscal.</p>
</article>
</div>
<?php endif ?>
