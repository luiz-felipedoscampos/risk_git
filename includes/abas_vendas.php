<?php
// Abas da área de vendas (carrega o visual e o script próprios das duas telas)
require_once __DIR__ . '/abas_iniciais.php';
?>
<link rel="stylesheet" href="assets/vendas.css?v=2">
<script src="assets/vendas.js?v=1" defer></script>
<div class="abas naoimprime">
    <a href="<?= url('vendas') ?>" class="<?= $p === 'vendas' ? 'ativo' : '' ?>">Histórico</a>
    <a href="<?= url('orcamentos') ?>" class="<?= $p === 'orcamentos' ? 'ativo' : '' ?>">Orçamentos</a>
    <a href="<?= url('nova_venda') ?>" class="cta <?= $p === 'nova_venda' ? 'ativo' : '' ?>">+ Nova venda</a>
</div>
