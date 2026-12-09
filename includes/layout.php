<?php
$icones = [
    'dashboard'    => '<rect x="3" y="3" width="8" height="10" rx="2.5"/><rect x="13" y="3" width="8" height="6" rx="2.5"/><rect x="13" y="11" width="8" height="10" rx="2.5"/><rect x="3" y="15" width="8" height="6" rx="2.5"/>',
    'vendas'       => '<path d="M5 3h14v18l-2.300-1.500L14.300 21 12 19.500 9.700 21l-2.400-1.500L5 21z"/><path d="M8.500 8h7M8.500 12h7M8.500 16h4"/>',
    'produtos'     => '<rect x="6" y="6" width="12" height="12" rx="2.5"/><rect x="9.500" y="9.500" width="5" height="5" rx="1"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
    'clientes'     => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M16 4.500a4 4 0 010 7M18 15.500c2.500.8 4 2.700 4 5.500"/>',
    'fornecedores' => '<rect x="2" y="5" width="12" height="11" rx="2"/><path d="M14 9h4l4 4v3h-2M14 16H9"/><circle cx="6.500" cy="17.500" r="2.300"/><circle cx="17.500" cy="17.500" r="2.300"/>',
    'funcionarios' => '<rect x="3" y="6" width="18" height="15" rx="3"/><path d="M9 6V4.500A1.500 1.500 0 0110.500 3h3A1.500 1.500 0 0115 4.500V6"/><circle cx="12" cy="12" r="2.500"/><path d="M8 18c.8-3 7.200-3 8 0"/>',
    'relatorios'   => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M7 15l3.500-4 3 2.500L17 8M14 8h3v3"/>',
    'empresa'      => '<path d="M4 21V5a2 2 0 012-2h7a2 2 0 012 2v16"/><path d="M15 10h3a2 2 0 012 2v9M2 21h20M8 7h3M8 11h3M8 15h3"/>',
];
if (empty($eu['admin'])) unset($icones['funcionarios'], $icones['empresa'], $icones['relatorios']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($paginas[$p]) ?> · RISK</title>
    <link rel="icon" type="image/svg+xml" href="assets/logo/risk-simbolo.svg?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="assets/style.css?v=3">
    <link rel="stylesheet" href="assets/topo.css?v=4">
    <link rel="stylesheet" href="assets/painel.css?v=13">
    <link rel="stylesheet" href="assets/menu.css?v=5">
    <link rel="stylesheet" href="assets/seletor.css?v=2">
    <link rel="stylesheet" href="assets/impressao.css?v=1">
    <link rel="stylesheet" href="assets/notificacao.css?v=1">
    <link rel="stylesheet" href="assets/acabamento.css?v=1">
    <?php if (empty($eu['admin'])): ?><style>.novo a[href*="funcionarios"],.novo a[href$="=produtos"],.novo a[href$="=fornecedores"]{display:none}</style><?php endif ?>
    <script nonce="<?= nonce() ?>">try{document.documentElement.dataset.tema=localStorage.getItem('tema')||'claro'}catch(e){}</script>
</head>
<body>
<aside>
    <nav>
    <?php foreach ($icones as $k => $svg): ?>
        <a href="<?= url($k) ?>" class="n-<?= $k ?> <?= $p === $k || (in_array($p, ['nova_venda', 'orcamentos', 'importar_vendas']) && $k === 'vendas') || ($p === 'importar_produtos' && $k === 'produtos') ? 'ativo' : '' ?>">
            <svg viewBox="0 0 24 24"><?= $svg ?></svg><span><?= e($paginas[$k]) ?></span>
        </a>
    <?php endforeach ?>
    </nav>
    <button type="button" id="tema" title="Alternar tema" aria-label="Alternar tema">Alternar tema</button>
</aside>
<main>
    <?php require __DIR__ . '/topo.php' ?>
    <?php if (isset($_GET['ok'])): ?>
    <div class="toast naoimprime" role="status">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>
        <div><b>Tudo certo</b><span>Operação realizada com sucesso.</span></div>
        <button type="button" aria-label="Fechar aviso" data-fechar>×</button>
    </div>
    <?php endif ?>
    <?= $conteudo ?>
</main>
<script nonce="<?= nonce() ?>">document.querySelector('[data-fechar]')?.addEventListener('click', e => e.currentTarget.parentElement.remove());</script>
<div id="carregando"><i></i></div>
<script src="assets/app.js?v=4"></script>
<script src="assets/topo.js"></script>
<script src="assets/menu.js?v=3"></script>
<script src="assets/painel.js?v=14"></script>
<script src="assets/seletor.js?v=2"></script>
</body>
</html>
