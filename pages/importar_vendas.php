<?php
// Importação de vendas: o navegador lê a planilha; aqui cada venda é conferida e (se confirmado) gravada
if (!defined('FORMAS_PAGAMENTO')) define('FORMAS_PAGAMENTO', ['Pix', 'Dinheiro', 'Cartão de débito', 'Cartão de crédito']);

// as mesmas funções da importação de produtos (cada tela é carregada sozinha, por isso a conferência)
if (!function_exists('chaveNome')) {
    function chaveNome(string $t): string
    {
        $t = strtr(mb_strtolower(trim($t)), ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','ë'=>'e','í'=>'i','î'=>'i','ì'=>'i','ï'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ò'=>'o','ö'=>'o','ú'=>'u','û'=>'u','ù'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
        return preg_replace('/\s+/u', ' ', $t);
    }
    // "R$ 1.234,56", "1,234.56", "89.9" ou número da própria planilha
    function numeroLivre($v): ?float
    {
        if (is_int($v) || is_float($v)) return (float) $v;
        $t = preg_replace('/[^\d.,\-]/', '', (string) $v);
        $t = trim($t, '.,');
        if ($t === '' || !preg_match('/\d/', $t)) return null;
        $virgula = strrpos($t, ',');
        $ponto = strrpos($t, '.');
        if ($virgula !== false && $ponto !== false) {
            $t = $virgula > $ponto ? str_replace(['.', ','], ['', '.'], $t) : str_replace(',', '', $t);
        } elseif ($virgula !== false) {
            $t = substr_count($t, ',') > 1 ? str_replace(',', '', $t) : str_replace(',', '.', $t);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);
        }
        return is_numeric($t) ? (float) $t : null;
    }

}

function dataLivre($v): ?string
{
    $t = trim((string) $v);
    if (is_numeric($t) && $t > 20000 && $t < 80000) return gmdate('Y-m-d', (int) (((float) $t - 25569) * 86400));
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})(?!\d)#', $t, $m)) {
        $a = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
        return checkdate((int) $m[2], (int) $m[1], $a) ? sprintf('%04d-%02d-%02d', $a, $m[2], $m[1]) : null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m)) return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
    return null;
}

function formaDePagamento(string $t): ?string
{
    $c = chaveNome($t);
    if ($c === '') return 'Pix';
    foreach (['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'debito' => 'Cartão de débito', 'credito' => 'Cartão de crédito'] as $trecho => $forma)
        if (str_contains($c, $trecho)) return $forma;
    return null;
}

// Cada venda é um grupo de linhas com o mesmo "Venda" (uma linha por produto). Sem esse número, cada linha é uma venda.
function conferirVendas(array $linhas, int $padrao, bool $baixar): array
{
    $cliDoc = $cliNome = $nomeDoCli = [];
    foreach (consultar('SELECT id_cliente, nome, cpf_cnpj FROM clientes') as $c) {
        $cliDoc[limparDoc((string) $c['cpf_cnpj'])] = (int) $c['id_cliente'];
        $cliNome[chaveNome($c['nome'])][] = (int) $c['id_cliente'];
        $nomeDoCli[(int) $c['id_cliente']] = $c['nome'];
    }
    $func = [];
    $nomeFunc = [];
    foreach (consultar('SELECT id_funcionario, nome FROM funcionarios') as $f) {
        $func[chaveNome($f['nome'])] = (int) $f['id_funcionario'];
        $nomeFunc[(int) $f['id_funcionario']] = $f['nome'];
    }
    $porId = $porNome = [];
    $estoque = [];
    foreach (consultar('SELECT id_produto, produto, valor, quantidade FROM produtos') as $x) {
        $porId[(int) $x['id_produto']] = $x;
        $porNome[chaveNome($x['produto'])] = (int) $x['id_produto'];
        $estoque[(int) $x['id_produto']] = (int) $x['quantidade'];
    }
    // vendas que já existem (mesmo dia, cliente, vendedor e total): evita gravar duas vezes a mesma planilha
    $existentes = [];
    foreach (consultar('SELECT id_cliente, id_funcionario, data_venda, valor_total FROM venda') as $v)
        $existentes[$v['data_venda'] . '|' . $v['id_cliente'] . '|' . (int) $v['id_funcionario'] . '|' . number_format((float) $v['valor_total'], 2, '.', '')] = true;

    $grupos = [];
    foreach ($linhas as $l) {
        $chave = is_scalar($l['venda'] ?? null) && trim((string) $l['venda']) !== '' ? 'V' . mb_strtolower(trim((string) $l['venda'])) : 'L' . (int) ($l['linha'] ?? 0);
        $grupos[$chave][] = $l;
    }

    $saida = [];
    foreach ($grupos as $rows) {
        $primeiro = fn(string $k) => (function () use ($rows, $k) {
            foreach ($rows as $l) if (is_scalar($l[$k] ?? null) && trim((string) $l[$k]) !== '') return trim((string) $l[$k]);
            return '';
        })();
        $erros = $avisos = [];
        $r = ['venda' => mb_substr($primeiro('venda') ?: '(sem número)', 0, 30), 'linha' => (int) ($rows[0]['linha'] ?? 0), 'data' => '', 'cliente' => '', 'itens' => 0,
            'total' => 0.0, 'acao' => 'erro', 'mensagens' => [], 'dados' => null];

        $data = dataLivre($primeiro('data'));
        if (!$data) $erros[] = 'Data vazia ou inválida';
        elseif ($data > date('Y-m-d')) $erros[] = 'Data no futuro';
        elseif ($data < '2000-01-01') $erros[] = 'Data muito antiga';
        else $r['data'] = dataBR($data);

        $idCli = null;
        $doc = limparDoc($primeiro('doc'));
        if ($doc !== '') {
            $cheio = str_pad($doc, strlen($doc) > 11 ? 14 : 11, '0', STR_PAD_LEFT); // o Excel apaga os zeros do começo
            $idCli = $cliDoc[$doc] ?? $cliDoc[$cheio] ?? null;
            if (!$idCli) $erros[] = 'Cliente com CPF/CNPJ ' . mb_substr($doc, 0, 14) . ' não cadastrado';
        } elseif ($primeiro('cliente') !== '') {
            $achados = $cliNome[chaveNome($primeiro('cliente'))] ?? [];
            if (count($achados) === 1) $idCli = $achados[0];
            else $erros[] = $achados ? 'Há mais de um cliente com esse nome; use o CPF/CNPJ' : 'Cliente "' . mb_substr($primeiro('cliente'), 0, 40) . '" não cadastrado';
        } else $erros[] = 'Sem o cliente (CPF/CNPJ ou nome)';
        if ($idCli) $r['cliente'] = $nomeDoCli[$idCli];

        $vend = null; // null = administrador
        $nv = $primeiro('vendedor');
        if ($nv === '') $vend = $padrao > 0 ? $padrao : null;
        elseif (in_array(chaveNome($nv), ['administrador', 'admin'], true)) $vend = null;
        elseif (isset($func[chaveNome($nv)])) $vend = $func[chaveNome($nv)];
        else $erros[] = 'Vendedor "' . mb_substr($nv, 0, 40) . '" não cadastrado';
        if ($nv === '' && $padrao > 0 && !isset($nomeFunc[$padrao])) $erros[] = 'Vendedor padrão não existe';

        $forma = formaDePagamento($primeiro('pagamento'));
        if (!$forma) $erros[] = 'Forma de pagamento inválida (use Pix, Dinheiro, Cartão de débito ou de crédito)';
        elseif ($primeiro('pagamento') === '') $avisos[] = 'Sem forma de pagamento: usado Pix';

        $itens = [];
        $total = 0.0;
        $falta = [];
        $est = $estoque; // cópia: só vale se a venda inteira passar
        foreach ($rows as $l) {
            $t = fn(string $k) => is_scalar($l[$k] ?? null) ? trim((string) $l[$k]) : '';
            $n = (int) ($l['linha'] ?? 0);
            $id = null;
            if (preg_match('/^RSK-?0*(\d{1,9})$/i', $t('codigo'), $m) && isset($porId[(int) $m[1]])) $id = (int) $m[1];
            if (!$id && $t('produto') !== '') $id = $porNome[chaveNome($t('produto'))] ?? null;
            if (!$id && $t('produto') === '' && $t('codigo') === '') { $erros[] = "Linha $n sem produto"; continue; }
            if (!$id) { $erros[] = 'Produto "' . mb_substr($t('produto') ?: $t('codigo'), 0, 40) . '" não cadastrado'; continue; }
            $q = numeroLivre($t('quantidade'));
            if ($q === null || $q < 1 || $q > 100000 || abs($q - round($q)) > 0.0001) { $erros[] = "Linha $n: quantidade inválida"; continue; }
            $q = (int) round($q);
            $preco = (float) $porId[$id]['valor'];
            if ($t('valor') !== '') {
                $v = numeroLivre($t('valor'));
                if ($v === null || $v <= 0 || $v > 99999999) { $erros[] = "Linha $n: preço inválido"; continue; }
                $preco = round($v, 2);
            }
            if ($baixar) {
                $est[$id] -= $q;
                if ($est[$id] < 0) $falta[$id] = $porId[$id]['produto'] . ' (disponível: ' . $estoque[$id] . ')';
            }
            $itens[] = ['id' => $id, 'q' => $q, 'preco' => $preco];
            $total += $preco * $q;
        }
        foreach ($falta as $nomeProd) $erros[] = 'Estoque insuficiente de ' . $nomeProd;
        if (!$itens && !$erros) $erros[] = 'Venda sem produtos';
        $total = round($total, 2);

        $desc = 0.0;
        if ($primeiro('desconto') !== '') {
            $d = numeroLivre($primeiro('desconto'));
            if ($d === null || $d < 0) $erros[] = 'Desconto inválido';
            else $desc = round($d, 2);
        }
        if ($desc > 0 && $itens && $desc >= $total) $erros[] = 'O desconto precisa ser menor que o total';

        $r['itens'] = count($itens);
        $r['total'] = round($total - $desc, 2);
        if ($erros) {
            $r['mensagens'] = array_merge($erros, $avisos);
        } else {
            $dup = "$data|$idCli|" . (int) $vend . '|' . number_format($r['total'], 2, '.', '');
            if (isset($existentes[$dup])) {
                $r['acao'] = 'igual';
                $r['mensagens'] = ['Já existe uma venda igual (mesmo dia, cliente, vendedor e total)'];
            } else {
                $existentes[$dup] = true;
                $r['acao'] = 'criar';
                $r['mensagens'] = $avisos;
                $r['dados'] = ['data' => $data, 'cliente' => $idCli, 'vendedor' => $vend, 'forma' => $forma, 'desconto' => $desc, 'total' => $r['total'], 'itens' => $itens];
                if ($baixar) $estoque = $est;
            }
        }
        $saida[] = $r;
    }
    return $saida;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    $linhas = json_decode((string) ($_POST['linhas'] ?? ''), true);
    if (!is_array($linhas) || !$linhas || count($linhas) > 3000) { echo json_encode(['erro' => 'Envie de 1 a 3000 linhas por vez.']); exit; }
    $linhas = array_values(array_filter($linhas, 'is_array'));
    $aplicar = ($_POST['aplicar'] ?? '') === '1';
    $baixar = ($_POST['baixar'] ?? '') === '1';
    try {
        if ($aplicar) db()->beginTransaction();
        $res = conferirVendas($linhas, (int) ($_POST['vendedor'] ?? 0), $baixar);
        if ($aplicar) {
            foreach ($res as $r) {
                if ($r['acao'] !== 'criar') continue;
                $d = $r['dados'];
                executar('INSERT INTO venda (id_funcionario, id_cliente, data_venda, valor_total, forma_pagamento, desconto) VALUES (?,?,?,?,?,?)',
                    [$d['vendedor'], $d['cliente'], $d['data'], $d['total'], $d['forma'], $d['desconto']]);
                $idVenda = (int) db()->lastInsertId();
                foreach ($d['itens'] as $it) {
                    if ($baixar && executar('UPDATE produtos SET quantidade = quantidade - ? WHERE id_produto = ? AND quantidade >= ?', [$it['q'], $it['id'], $it['q']]) !== 1)
                        throw new DomainException('O estoque mudou durante a importação. Nada foi gravado; tente de novo.');
                    executar('INSERT INTO itens (id_produto, id_venda, quantidade, valor_unitario) VALUES (?,?,?,?)', [$it['id'], $idVenda, $it['q'], $it['preco']]);
                }
            }
            db()->commit();
        }
        foreach ($res as &$r) unset($r['dados']);
        echo json_encode(['linhas' => $res], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (DomainException $ex) {
        if (db()->inTransaction()) db()->rollBack();
        echo json_encode(['erro' => $ex->getMessage()]);
    } catch (PDOException $ex) {
        if (db()->inTransaction()) db()->rollBack();
        error_log($ex->getMessage());
        echo json_encode(['erro' => 'O banco recusou a gravação. Nada foi alterado.']);
    }
    exit;
}
$vendedores = consultar('SELECT id_funcionario id, nome FROM funcionarios ORDER BY nome');
?>
<link rel="stylesheet" href="assets/planilha.css?v=1">
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js" integrity="sha384-EnyY0/GSHQGSxSgMwaIPzSESbqoOLSexfnSMN2AP+39Ckmn92stwABZynq1JyzdT" crossorigin="anonymous" defer></script>
<script src="assets/importar_vendas.js?v=1" defer></script>
<div class="imp" id="impv" data-url="<?= e(url('importar_vendas')) ?>">
    <?= campoCsrf() ?>
    <div class="imp-migalhas"><a href="<?= url('vendas') ?>">Vendas</a> / <b>Importar planilha</b></div>
    <section class="card">
        <label class="imp-opcao"><input type="checkbox" id="imp-baixar">
            <span><b>Baixar o estoque dos produtos vendidos</b><small>Desligado: serve para vendas antigas, o estoque de hoje não muda. Ligado: cada produto vendido sai do estoque, e a venda é recusada se faltar produto.</small></span></label>
        <label class="imp-opcao"><span><b>Vendedor padrão</b><small>Usado nas linhas em que a planilha não traz a coluna Vendedor ou deixa a célula vazia.</small></span>
            <select id="imp-vendedor"><option value="0">Administrador</option><?php foreach ($vendedores as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['nome']) ?></option><?php endforeach ?></select></label>
        <label class="soltar">
            <i></i><i></i><i></i><i></i>
            <b>Solte aqui a planilha de vendas</b>
            <small>ou clique para escolher · Excel, CSV ou LibreOffice</small>
            <small>Colunas: Venda, Data, CPF/CNPJ do cliente, Vendedor, Produto, Quantidade, Valor unitário, Desconto, Pagamento</small>
            <small>Uma linha por produto; as linhas com o mesmo número em Venda formam uma só venda.</small>
            <input type="file" accept=".xlsx,.xls,.ods,.csv,.txt" hidden>
        </label>
        <div class="imp-rodape">
            <button type="button" class="botao sec" id="imp-modelo">Baixar modelo de planilha</button>
            <button type="button" class="botao" id="imp-confirmar" disabled>Confirmar</button>
        </div>
    </section>
    <div class="aviso erro" hidden></div>
    <section class="card" hidden>
        <h2></h2>
        <div class="imp-tabela rolagem"><table class="lista"><thead><tr><th>Venda</th><th>Data</th><th>Cliente</th><th class="num">Itens</th><th class="num">Total</th><th>Situação</th><th>Observação</th></tr></thead><tbody></tbody></table></div>
    </section>
</div>
