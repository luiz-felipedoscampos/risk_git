<?php
require_once __DIR__ . '/../includes/cadastro.php';
require_once __DIR__ . '/../includes/exportar.php';
$forn = array_column(consultar('SELECT id_fornecedores, nome FROM fornecedores ORDER BY nome'), 'nome', 'id_fornecedores');
if (!$forn) echo '<div class="aviso erro">Cadastre um fornecedor antes de cadastrar produtos.</div>';

// filtros da tela: situação do estoque (cards) e fornecedor
$situacoes = ['esgotado' => 'Esgotado', 'baixo' => 'Estoque baixo', 'normal' => 'Normal'];
$fSit = is_string($_GET['situacao'] ?? null) && isset($situacoes[$_GET['situacao']]) ? $_GET['situacao'] : '';
$fForn = (int) ($_GET['fornecedor'] ?? 0);
$situacao = fn($q) => (int) $q === 0 ? 'esgotado' : ((int) $q < ESTOQUE_MINIMO ? 'baixo' : 'normal');
$doFornecedor = fn($l) => !$fForn || (int) $l['id_fornecedor'] === $fForn;
$filtrar = fn($l) => $doFornecedor($l) && (!$fSit || $situacao($l['quantidade']) === $fSit);
$link = fn(string $s, int $f) => url('produtos', array_filter(['situacao' => $s, 'fornecedor' => $f]));

$iniciais = function (string $nome): string {
    $partes = preg_split('/\s+/', trim($nome));
    preg_match('/^./u', $partes[0], $a);
    preg_match('/^./u', $partes[1] ?? '', $b);
    return ($a[0] ?? '') . ($b[0] ?? '');
};

$painel = function () use ($forn, $situacoes, $fSit, $fForn, $situacao, $doFornecedor, $filtrar, $link, $iniciais) {
    // quantidades por situação, respeitando o fornecedor escolhido
    $cards = ['' => ['Todos', 0, 0]];
    foreach ($situacoes as $k => $nome) $cards[$k] = [$nome, 0, 0];
    $valor = 0;
    foreach (array_filter(consultar('SELECT * FROM produtos'), $doFornecedor) as $l) {
        foreach (['', $situacao($l['quantidade'])] as $k) {
            $cards[$k][1]++;
            $cards[$k][2] += (int) $l['quantidade'];
        }
        $valor += $l['valor'] * $l['quantidade'];
    }
    ?>
<link rel="stylesheet" href="assets/vendas.css?v=1">
<link rel="stylesheet" href="assets/produtos.css?v=2">
<script src="assets/vendas.js?v=1" defer></script>
<script nonce="<?= nonce() ?>">document.addEventListener('DOMContentLoaded', () => document.querySelector('[data-procura="#lista-cadastro"]')?.dispatchEvent(new Event('input')));</script>
<div class="barra-planilha naoimprime">
    <?php if (!empty($GLOBALS['eu']['admin'])): ?><a class="botao" href="<?= url('importar_produtos') ?>">Importar planilha</a><?php endif ?>
    <?php
    // exporta o que está na tela (respeita os filtros)
    $linhas = [['Código', 'Produto', 'Fornecedor', 'Quantidade', 'Preço de venda', 'Valor em estoque', 'Situação']];
    foreach (array_filter(consultar('SELECT * FROM produtos ORDER BY produto'), $filtrar) as $l)
        $linhas[] = [sprintf('RSK-%04d', $l['id_produto']), $l['produto'], $forn[$l['id_fornecedor']] ?? '', (int) $l['quantidade'], (float) $l['valor'], round($l['valor'] * $l['quantidade'], 2), ['esgotado' => 'Esgotado', 'baixo' => 'Estoque baixo', 'normal' => 'Normal'][$situacao($l['quantidade'])]];
    botaoExportar('produtos-risk-' . date('Y-m-d'), 'Produtos e estoque', ['Produtos' => $linhas], false);
    ?>
</div>
<div class="cards-estoque naoimprime">
    <?php foreach ($cards as $k => [$nome, $produtos, $unidades]): $ativo = $fSit === $k; ?>
    <a href="<?= e($link($ativo ? '' : $k, $fForn)) ?>" class="card<?= $ativo ? ' ativo' : '' ?>"<?= $ativo ? ' aria-current="true"' : '' ?>>
        <?php if ($k === ''): ?>
        <span>Unidades em estoque</span>
        <strong><?= $unidades ?></strong>
        <small><?= plural($produtos, 'produto', 'produtos') ?>, <?= str_replace(' ', '&nbsp;', moeda($valor)) ?></small>
        <?php else: ?>
        <span><?= $nome ?></span>
        <strong><?= $produtos ?></strong>
        <small><?= $k === 'esgotado' ? ($produtos === 1 ? 'produto sem estoque' : 'produtos sem estoque') : ($produtos === 1 ? 'produto' : 'produtos') . ', ' . plural($unidades, 'unidade', 'unidades') ?></small>
        <?php endif ?>
    </a>
    <?php endforeach ?>
</div>
<div class="equipe naoimprime">
    <a href="<?= e($link($fSit, 0)) ?>" class="<?= $fForn ? '' : 'ativo' ?>"><i></i>Todos os fornecedores</a>
    <?php foreach ($forn as $id => $nome): ?>
    <a href="<?= e($link($fSit, (int) $id)) ?>" class="<?= $fForn === (int) $id ? 'ativo' : '' ?>"><i><?= e($iniciais($nome)) ?></i><?= e($nome) ?></a>
    <?php endforeach ?>
</div>
<?php
};

telaCadastro([
    'soAdmin' => true, 'novo' => 'Novo produto', 'pagina' => 'produtos', 'tabela' => 'produtos', 'id' => 'id_produto', 'ordem' => 'produto',
    'painel' => $painel, 'filtrar' => $filtrar, 'recolher' => true,
    'texto' => fn($l) => sprintf('RSK-%04d', $l['id_produto']) . ' ' . $l['produto'] . ' ' . ($forn[$l['id_fornecedor']] ?? ''),
    'campos' => [
        'produto'       => ['rotulo' => 'Produto', 'obrigatorio' => true, 'max' => 250, 'largo' => true],
        'id_fornecedor' => ['rotulo' => 'Fornecedor', 'tipo' => 'select', 'opcoes' => $forn, 'obrigatorio' => true],
        'quantidade'    => ['rotulo' => 'Quantidade em estoque', 'tipo' => 'inteiro', 'obrigatorio' => true],
        'valor'         => ['rotulo' => 'Preço de venda (R$)', 'tipo' => 'dinheiro', 'obrigatorio' => true],
    ],
    'colunas' => [
        'Código'     => fn($l) => sprintf('RSK-%04d', $l['id_produto']),
        'Produto'    => fn($l) => e($l['produto']),
        'Fornecedor' => fn($l) => e($forn[$l['id_fornecedor']] ?? '-'),
        'Preço'      => fn($l) => moeda($l['valor']),
        'Estoque'    => fn($l) => (int) $l['quantidade'],
        'Situação'   => fn($l) => seloEstoque((int) $l['quantidade']),
    ],
]);
