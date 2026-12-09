<?php
$id = (int) ($_GET['id'] ?? 0);

// cancelar venda (só o administrador): devolve os produtos ao estoque e apaga a venda
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar' && $eu['admin']) {
    $pdo = db();
    $pdo->beginTransaction(); // ou faz tudo, ou nada
    try {
        executar('UPDATE orcamento SET id_venda = NULL WHERE id_venda = ?', [$id]);
        foreach (consultar('SELECT id_item, id_produto, quantidade FROM itens WHERE id_venda = ?', [$id]) as $i)
            if (executar('DELETE FROM itens WHERE id_item = ?', [$i['id_item']]) === 1) // não devolve duas vezes
                executar('UPDATE produtos SET quantidade = quantidade + ? WHERE id_produto = ?', [$i['quantidade'], $i['id_produto']]);
        executar('DELETE FROM venda WHERE id_venda = ?', [$id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    ir('vendas', ['ok' => 1]);
}

$v = um('SELECT v.*, c.nome cliente, c.cpf_cnpj, c.rg, c.telefone, c.endereco, COALESCE(f.nome, \'Administrador\') vendedor FROM venda v
    JOIN clientes c ON c.id_cliente = v.id_cliente LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
    WHERE v.id_venda = ?', [$id]);
if (!$v) { echo '<div class="aviso erro">Venda não encontrada.</div>'; return; }
$itens = consultar('SELECT i.*, p.produto FROM itens i JOIN produtos p ON p.id_produto = i.id_produto WHERE i.id_venda = ? ORDER BY i.id_item', [$id]);
$emp = um('SELECT * FROM empresa ORDER BY id_empresa') ?? [];
?>
<style>
.rec-area{width:100%;max-width:860px;align-self:center;margin:0 auto;display:flex;flex-direction:column;gap:14px}
.recibo{background:var(--card);border:1px solid var(--borda);border-radius:22px;overflow:hidden;box-shadow:0 18px 40px #25101a14}
.rec-topo{display:flex;justify-content:space-between;align-items:center;gap:20px;flex-wrap:wrap;padding:26px 32px;background:#25101a;color:#fff}
.rec-topo img{display:block;width:150px;height:auto;margin-bottom:10px}
.rec-topo p{font-size:12px;line-height:1.6;color:#d5c0c8}
.rec-num{text-align:right}.rec-num span{font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#e58aa5}
.rec-num strong{display:block;font:600 30px ui-monospace,Consolas,monospace}.rec-num p{font-size:13px}
.rec-dados{display:grid;grid-template-columns:1.4fr 1fr;gap:14px;padding:22px 32px}
.rec-dados div{padding:14px 16px;border-radius:14px;background:var(--realce);font-size:13px;line-height:1.7}
.rec-dados small{display:block;font-size:12px;color:var(--suave)}.rec-dados b{display:block;font-size:16px}
.rec-itens{padding:0 32px;overflow-x:auto}
.rec-itens table{width:100%;border-collapse:collapse}
.rec-itens .n{text-align:right;white-space:nowrap}
.rec-cod{font:12px ui-monospace,Consolas,monospace;padding:4px 8px;border-radius:7px;background:var(--realce);color:var(--azul2);white-space:nowrap}
.rec-total{display:flex;justify-content:space-between;align-items:center;gap:16px;margin:20px 32px 0;padding:18px 22px;border-radius:16px;background:#8e1e41;color:#fff}
.rec-total small{display:block;font-size:12px;opacity:.85}.rec-total strong{font-size:30px;white-space:nowrap}
.rec-pe{padding:18px 32px 24px;text-align:center;font-size:12px;color:var(--suave)}
@media(max-width:600px){.rec-topo,.rec-dados,.rec-pe{padding-left:18px;padding-right:18px}.rec-dados{grid-template-columns:1fr}.rec-itens{padding:0 12px}.rec-total{margin:16px 18px 0}.rec-num{text-align:left}}
.rec-topo img.no-papel{display:none}
@media print{.rec-topo{background:#fff;color:#000;border-bottom:3px solid #8e1e41}.rec-topo p{color:#333}.rec-num span{color:#8e1e41}.rec-topo img.na-tela{display:none}.rec-topo img.no-papel{display:block}.rec-total{background:#fbeef1;color:#25101a;border:2px solid #8e1e41}}
@media print{.recibo{--realce:#fbeef1;--azul2:#8e1e41}.rec-area{max-width:none}.recibo{box-shadow:none;border-radius:0}.rec-dados{grid-template-columns:1.4fr 1fr}}
</style>
<div class="rec-area">
<div class="acoes naoimprime"><button class="botao" data-imprimir>Imprimir / salvar PDF</button><?php
require_once __DIR__ . '/../includes/exportar.php';
$linhas = [['Código', 'Produto', 'Quantidade', 'Valor unitário', 'Subtotal']];
foreach ($itens as $i) $linhas[] = [sprintf('RSK-%04d', $i['id_produto']), $i['produto'], (int) $i['quantidade'], (float) $i['valor_unitario'], round($i['quantidade'] * $i['valor_unitario'], 2)];
$linhas[] = ['', 'TOTAL', array_sum(array_column($itens, 'quantidade')), '', (float) $v['valor_total']];
botaoExportar('venda-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT), 'Comprovante de venda Nº ' . $id, [
    'Venda' => [['Campo', 'Valor'], ['Empresa', $emp['razao_social'] ?? ''], ['CNPJ', formatarDoc($emp['cnpj'] ?? '')], ['Número', $id], ['Data', dataBR($v['data_venda'])], ['Cliente', $v['cliente']], ['CPF/CNPJ', formatarDoc($v['cpf_cnpj'])], ['Vendedor', $v['vendedor']], ['Pagamento', $v['forma_pagamento'] ?: 'Não informado'], ['Desconto', (float) $v['desconto']], ['Total', (float) $v['valor_total']]],
    'Itens' => $linhas,
], false);
?><a class="botao sec" href="<?= url('nova_venda') ?>">Nova venda</a>
<?php if ($eu['admin']): ?><form method="post" action="<?= url('comprovante', ['id' => $id]) ?>" data-confirmar="Cancelar esta venda? Ela será apagada e os produtos voltam ao estoque."><?= campoCsrf() ?><button class="botao sec" name="acao" value="cancelar">Cancelar venda</button></form><?php endif ?>
</div>
<article class="recibo">
    <div class="rec-topo">
        <div>
            <img class="na-tela" src="assets/logo/risk-logo-branca.svg?v=2" alt="<?= e($emp['nome_fantasia'] ?? 'RISK') ?>"><img class="no-papel" src="assets/logo/risk-logo-escura.svg?v=1" alt="<?= e($emp['nome_fantasia'] ?? 'RISK') ?>">
            <p><?= e($emp['razao_social'] ?? '') ?><br>
            CNPJ <?= e(formatarDoc($emp['cnpj'] ?? '')) ?> · IE <?= e($emp['inscricao_estadual'] ?? '') ?><br>
            <?= e($emp['endereco'] ?? '') ?><br>
            <?= e(formatarFone($emp['telefone'] ?? '')) ?> · <?= e($emp['email'] ?? '') ?></p>
        </div>
        <div class="rec-num">
            <span>Comprovante de venda</span>
            <strong>Nº <?= str_pad((string) $id, 6, '0', STR_PAD_LEFT) ?></strong>
            <p><?= dataBR($v['data_venda']) ?></p>
        </div>
    </div>
    <div class="rec-dados">
        <div><small>Cliente</small><b><?= e($v['cliente']) ?></b>
            CPF/CNPJ: <?= e(formatarDoc($v['cpf_cnpj'])) ?><?= $v['rg'] ? ' · RG: ' . e($v['rg']) : '' ?><br>
            Telefone: <?= e(formatarFone($v['telefone'])) ?><br>
            Endereço: <?= e($v['endereco']) ?></div>
        <div><small>Vendedor</small><b><?= e($v['vendedor']) ?></b>
            Itens: <?= count($itens) ?><br>
            Unidades: <?= array_sum(array_column($itens, 'quantidade')) ?><br>
            Pagamento: <?= e($v['forma_pagamento'] ?: 'Não informado') ?></div>
    </div>
    <div class="rec-itens">
        <table>
            <tr><th>Código</th><th>Produto</th><th class="n">Qtd</th><th class="n">Unitário</th><th class="n">Subtotal</th></tr>
            <?php foreach ($itens as $i): ?>
            <tr><td><span class="rec-cod"><?= sprintf('RSK-%04d', $i['id_produto']) ?></span></td><td><?= e($i['produto']) ?></td><td class="n"><?= (int) $i['quantidade'] ?></td><td class="n"><?= moeda($i['valor_unitario']) ?></td><td class="n"><b><?= moeda($i['quantidade'] * $i['valor_unitario']) ?></b></td></tr>
            <?php endforeach ?>
        </table>
    </div>
    <?php if ($v['desconto'] > 0): ?><p class="rec-pe" style="text-align:right;padding-bottom:0">Subtotal <?= moeda($v['valor_total'] + $v['desconto']) ?> · Desconto <b>- <?= moeda($v['desconto']) ?></b></p><?php endif ?>
    <div class="rec-total"><div>Total da venda<small>Obrigado pela preferência!</small></div><strong><?= moeda($v['valor_total']) ?></strong></div>
    <p class="rec-pe">Documento sem valor fiscal.</p>
</article>
</div>
