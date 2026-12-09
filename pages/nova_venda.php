<?php
const DIAS_ORCAMENTO = 7; // validade do orçamento
const FORMAS_PAGAMENTO = ['Pix', 'Dinheiro', 'Cartão de débito', 'Cartão de crédito'];
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $func = (int) ($_POST['id_funcionario'] ?? 0);
    $cli  = (int) ($_POST['id_cliente'] ?? 0);

    // junta linhas repetidas do mesmo produto
    $itens = [];
    $ids = (array) ($_POST['produto'] ?? []);
    $qtds = (array) ($_POST['qtd'] ?? []);
    foreach ($ids as $i => $id) {
        $id = (int) $id;
        $q = (int) ($qtds[$i] ?? 0);
        if ($id > 0 && $q > 0) $itens[$id] = ($itens[$id] ?? 0) + $q;
    }

    $forma = (string) ($_POST['forma_pagamento'] ?? '');
    $textoDesc = trim((string) ($_POST['desconto'] ?? ''));
    if (str_contains($textoDesc, ',')) $textoDesc = str_replace(['.', ','], ['', '.'], $textoDesc); // aceita 1.234,56
    $desconto = $textoDesc === '' ? 0.0 : (is_numeric($textoDesc) ? round((float) $textoDesc, 2) : -1.0);

    $comoAdmin = $eu['admin'] && ($_POST['id_funcionario'] ?? '') === '0';
    if (!$eu['admin']) $func = (int) $eu['id_funcionario']; // colaborador só vende no próprio nome
    $vendedor = $comoAdmin ? null : $func; // vazio no banco = venda do administrador
    if (!$comoAdmin && !um('SELECT 1 x FROM funcionarios WHERE id_funcionario = ?', [$func])) $erro = 'Selecione quem está vendendo.';
    elseif (!um('SELECT 1 x FROM clientes WHERE id_cliente = ?', [$cli])) $erro = 'Selecione o cliente.';
    elseif (!$itens) $erro = 'Adicione pelo menos um produto.';
    elseif ($desconto < 0) $erro = 'Desconto inválido. Digite só o valor em reais, como 10,00.';
    elseif (($_POST['acao'] ?? '') === 'orcamento' && $desconto > 0) $erro = 'O desconto vale só ao finalizar a venda. Apague o desconto para salvar o orçamento.';
    elseif (($_POST['acao'] ?? '') !== 'orcamento' && !in_array($forma, FORMAS_PAGAMENTO, true)) $erro = 'Escolha a forma de pagamento.';
    elseif (($_POST['acao'] ?? '') === 'orcamento') {
        // orçamento: guarda os preços de hoje por 7 dias e NÃO mexe no estoque
        $pdo = db();
        $pdo->beginTransaction();
        try {
            executar('INSERT INTO orcamento (id_funcionario, id_cliente, data_orcamento, validade, valor_total) VALUES (?,?,?,?,0)', [$vendedor, $cli, date('Y-m-d'), date('Y-m-d', strtotime('+' . DIAS_ORCAMENTO . ' days'))]);
            $idOrc = (int) $pdo->lastInsertId();
            $total = 0;
            foreach ($itens as $id => $q) {
                $prod = um('SELECT valor FROM produtos WHERE id_produto = ?', [$id]);
                if (!$prod) throw new DomainException('Produto inexistente.');
                executar('INSERT INTO itens_orcamento (id_orcamento, id_produto, quantidade, valor_unitario) VALUES (?,?,?,?)', [$idOrc, $id, $q, $prod['valor']]);
                $total += $prod['valor'] * $q;
            }
            executar('UPDATE orcamento SET valor_total = ? WHERE id_orcamento = ?', [round($total, 2), $idOrc]);
            $pdo->commit();
            ir('orcamentos', ['id' => $idOrc, 'ok' => 1]);
        } catch (DomainException $ex) {
            $pdo->rollBack();
            $erro = $ex->getMessage();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    } else {
        $pdo = db();
        $pdo->beginTransaction(); // ou grava tudo, ou nada
        try {
            executar('INSERT INTO venda (id_funcionario, id_cliente, data_venda, valor_total) VALUES (?,?,?,0)', [$vendedor, $cli, date('Y-m-d')]);
            $idVenda = (int) $pdo->lastInsertId();
            $total = 0;
            foreach ($itens as $id => $q) {
                // baixa o estoque somente se houver saldo suficiente
                if (executar('UPDATE produtos SET quantidade = quantidade - ? WHERE id_produto = ? AND quantidade >= ?', [$q, $id, $q]) !== 1) {
                    $prod = um('SELECT produto, quantidade FROM produtos WHERE id_produto = ?', [$id]);
                    throw new DomainException($prod ? "Estoque insuficiente de {$prod['produto']} (disponível: {$prod['quantidade']})." : 'Produto inexistente.');
                }
                $preco = (float) um('SELECT valor FROM produtos WHERE id_produto = ?', [$id])['valor']; // preço vem do banco
                executar('INSERT INTO itens (id_produto, id_venda, quantidade, valor_unitario) VALUES (?,?,?,?)', [$id, $idVenda, $q, $preco]);
                $total += $preco * $q;
            }
            if ($desconto > 0 && $desconto >= round($total, 2)) throw new DomainException('O desconto precisa ser menor que o total da venda.');
            if (!$eu['admin'] && $desconto > round($total * DESCONTO_MAXIMO_COLABORADOR / 100, 2)) throw new DomainException('O colaborador pode dar no máximo ' . DESCONTO_MAXIMO_COLABORADOR . '% de desconto. Acima disso, chame o administrador.');
            executar('UPDATE venda SET valor_total = ?, forma_pagamento = ?, desconto = ? WHERE id_venda = ?', [round($total - $desconto, 2), $forma, $desconto, $idVenda]);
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
$funcs = $eu['admin'] ? consultar('SELECT id_funcionario, nome FROM funcionarios ORDER BY nome')
    : consultar('SELECT id_funcionario, nome FROM funcionarios WHERE id_funcionario = ?', [$eu['id_funcionario']]);
$clis = consultar('SELECT id_cliente, nome, cpf_cnpj FROM clientes ORDER BY nome');
$prods = consultar('SELECT id_produto, produto, valor, quantidade FROM produtos ORDER BY produto');

// se a venda falhar, o que já foi escolhido volta preenchido
$escolhidos = [];
foreach ((array) ($_POST['produto'] ?? []) as $i => $id) {
    if ((int) $id > 0) $escolhidos[(int) $id] = ($escolhidos[(int) $id] ?? 0) + max(0, (int) (($_POST['qtd'] ?? [])[$i] ?? 0));
}
?>
<?php require __DIR__ . '/../includes/abas_vendas.php' ?>
<?php if ($erro): ?><div class="aviso erro"><?= e($erro) ?></div><?php endif ?>
<form method="post" id="pdv" data-escolhidos="<?= e(json_encode((object) $escolhidos)) ?>">
    <?= campoCsrf() ?>
    <div class="pdv-passos">
        <section class="card">
            <h2><em>1</em>Quem está vendendo?</h2>
            <div class="escolhas">
            <?php if ($eu['admin']): ?>
                <label class="pessoa"><input type="radio" name="id_funcionario" value="0" <?= ($_POST['id_funcionario'] ?? '0') === '0' ? 'checked' : '' ?>><span><i>AD</i>Administrador</span></label>
            <?php endif ?>
            <?php foreach ($funcs as $f): ?>
                <label class="pessoa"><input type="radio" name="id_funcionario" value="<?= (int) $f['id_funcionario'] ?>" <?= ($_POST['id_funcionario'] ?? $eu['id_funcionario']) == $f['id_funcionario'] ? 'checked' : '' ?>><span><i><?= e(iniciais($f['nome'])) ?></i><?= e($f['nome']) ?></span></label>
            <?php endforeach ?>
            </div>
        </section>
        <section class="card">
            <div class="topo"><h2><em>2</em>Cliente</h2><input type="search" class="procura" placeholder="Nome ou CPF/CNPJ" aria-label="Procurar cliente" data-procura="#clientes"></div>
            <div class="clientes" id="clientes">
            <?php foreach ($clis as $c): $doc = formatarDoc($c['cpf_cnpj']); ?>
                <label class="cliente" data-texto="<?= e($c['nome'] . ' ' . $doc . ' ' . $c['cpf_cnpj']) ?>"><input type="radio" name="id_cliente" value="<?= (int) $c['id_cliente'] ?>" <?= ($_POST['id_cliente'] ?? '') == $c['id_cliente'] ? 'checked' : '' ?>><span><b><?= e($c['nome']) ?></b><small><?= e($doc) ?></small></span></label>
            <?php endforeach ?>
            </div>
        </section>
        <section class="card">
            <div class="topo"><h2><em>3</em>Produtos</h2><input type="search" class="procura" placeholder="Nome ou código" aria-label="Procurar produto" data-procura="#catalogo"></div>
            <div class="catalogo" id="catalogo">
            <?php foreach ($prods as $pr): $q = (int) $pr['quantidade']; ?>
                <button type="button" class="produto" data-id="<?= (int) $pr['id_produto'] ?>" data-nome="<?= e($pr['produto']) ?>" data-preco="<?= e($pr['valor']) ?>" data-estoque="<?= $q ?>" data-texto="<?= e(sprintf('RSK-%04d', $pr['id_produto']) . ' ' . $pr['produto']) ?>" <?= $q === 0 ? 'disabled' : '' ?>>
                    <span><?= e($pr['produto']) ?></span><small><?= sprintf('RSK-%04d', $pr['id_produto']) ?></small><b><?= moeda($pr['valor']) ?></b>
                    <small class="<?= $q < ESTOQUE_MINIMO ? 'pouco' : '' ?>"><?= $q === 0 ? 'Esgotado' : "$q em estoque" ?></small>
                </button>
            <?php endforeach ?>
            </div>
        </section>
    </div>
    <div class="carrinho">
        <h2>Resumo da venda</h2>
        <div id="itens-carrinho"></div>
        <div class="pagamento">
            <span class="rotulo">Pagamento</span>
            <div class="formas">
            <?php foreach (FORMAS_PAGAMENTO as $fp): ?>
                <label><input type="radio" name="forma_pagamento" value="<?= e($fp) ?>" <?= ($_POST['forma_pagamento'] ?? 'Pix') === $fp ? 'checked' : '' ?>><span><?= e($fp) ?></span></label>
            <?php endforeach ?>
            </div>
            <label class="desc">Desconto em R$ <?= $eu['admin'] ? '(opcional)' : '(máx. ' . DESCONTO_MAXIMO_COLABORADOR . '%)' ?><input name="desconto" id="desconto" inputmode="decimal" placeholder="0,00" value="<?= e($_POST['desconto'] ?? '') ?>"></label>
        </div>
        <style>
        #pdv #itens-carrinho{max-height:22vh}
        #pdv .carrinho{gap:10px;top:12px}
        #pdv .carrinho:has(#linha-desconto:not([hidden])) #total-venda{font-size:16px;text-decoration:line-through;opacity:.7}
        #pdv .finalizar{padding:11px}
        #pdv .pagamento{margin:0;padding-top:12px;border-top:1px solid #ffffff2e;color:#fff}
        #pdv .pagamento .rotulo{display:block;font-size:13px;margin-bottom:8px;opacity:.85}
        #pdv .formas{display:grid;grid-template-columns:1fr 1fr;gap:6px}
        #pdv .formas label{margin:0;position:relative;cursor:pointer}
        #pdv .formas input{position:absolute;opacity:0;width:1px;height:1px}
        #pdv .formas span{display:block;text-align:center;padding:8px 6px;border:1px solid #ffffff59;border-radius:999px;font-size:12.5px;color:#fff}
        #pdv .formas input:checked+span{background:#fff;border-color:#fff;color:#7a1f43;font-weight:600}
        #pdv .formas input:focus-visible+span{outline:2px solid #fff;outline-offset:2px}
        #pdv .desc{display:flex;flex-direction:row;align-items:center;justify-content:space-between;gap:10px;margin:10px 0 0;font-size:13px;color:#fff}
        #pdv .desc input{width:110px;margin:0;padding:8px 12px;text-align:right;border-radius:999px;border:1px solid #ffffff59;background:#ffffff1a;color:#fff}
        #pdv .desc input::placeholder{color:#ffffff99}
        </style>
        <div class="carrinho-total"><span>Total</span><strong id="total-venda">R$ 0,00</strong></div>
        <div class="carrinho-total" id="linha-desconto" hidden style="display:none"><span>Com desconto</span><strong id="total-final"></strong></div>
        <p id="falta" role="alert"></p>
        <button class="finalizar">Finalizar venda</button>
        <button class="orcar" name="acao" value="orcamento">Salvar orçamento</button>
        <style>#pdv .orcar{width:100%;margin-top:0;padding:10px;border-radius:999px;border:1px solid #ffffff73;background:none;color:#fff;font:600 14px inherit;font-family:inherit;cursor:pointer}#pdv .orcar:hover{background:#ffffff1f}</style>
    </div>
</form>
<script nonce="<?= nonce() ?>">
// mostra o total já com o desconto
document.addEventListener('DOMContentLoaded', () => {
    const campo = document.getElementById('desconto'), total = document.getElementById('total-venda'), linha = document.getElementById('linha-desconto');
    const numero = t => { t = t.replace(/[^0-9.,]/g, ''); if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.'); return Number(t) || 0; };
    const atualizar = () => {
        const d = numero(campo.value), v = numero(total.textContent);
        linha.style.display = d > 0 ? 'flex' : 'none'; linha.hidden = !(d > 0);
        document.getElementById('total-final').textContent = Math.max(0, v - d).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    };
    campo.addEventListener('input', atualizar);
    new MutationObserver(atualizar).observe(total, { childList: true });
    atualizar();
});
</script>
