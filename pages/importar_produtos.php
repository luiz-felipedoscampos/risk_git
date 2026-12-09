<?php
// Importação de produtos: o navegador lê a planilha; aqui cada linha é conferida e (se confirmado) gravada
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

function conferirLinhas(array $linhas, int $padrao, bool $atualizar): array
{
    $forn = [];
    $nomeForn = [];
    foreach (consultar('SELECT id_fornecedores id, nome FROM fornecedores') as $f) {
        $forn[chaveNome($f['nome'])] = (int) $f['id'];
        $nomeForn[(int) $f['id']] = $f['nome'];
    }
    $porId = $porNome = [];
    foreach (consultar('SELECT * FROM produtos') as $x) {
        $porId[(int) $x['id_produto']] = $x;
        $porNome[chaveNome($x['produto'])] = (int) $x['id_produto'];
    }
    $vistos = [];
    $saida = [];
    foreach ($linhas as $l) {
        $texto = fn(string $k) => is_scalar($l[$k] ?? null) ? trim((string) $l[$k]) : '';
        $r = ['arquivo' => mb_substr($texto('arquivo'), 0, 120), 'linha' => (int) ($l['linha'] ?? 0), 'nome' => $texto('nome'), 'acao' => 'erro', 'mensagens' => [], 'dados' => null, 'id' => null];
        $erros = [];
        $nome = preg_replace('/\s+/u', ' ', $r['nome']);

        $id = null;
        if (preg_match('/^RSK-?0*(\d{1,9})$/i', $texto('codigo'), $m) && isset($porId[(int) $m[1]])) $id = (int) $m[1];
        if (!$id && $nome !== '') $id = $porNome[chaveNome($nome)] ?? null;
        $velho = $id ? $porId[$id] : null;
        if ($nome === '' && $velho) $nome = $velho['produto'];
        if ($nome === '') $erros[] = 'Sem o nome do produto';
        elseif (mb_strlen($nome) > 250) $erros[] = 'Nome com mais de 250 letras';

        $qtd = null;
        if ($texto('quantidade') !== '') {
            $n = numeroLivre($l['quantidade']);
            if ($n === null || $n < 0 || $n > 9999999 || abs($n - round($n)) > 0.0001) $erros[] = 'Quantidade inválida: ' . mb_substr($texto('quantidade'), 0, 30);
            else $qtd = (int) round($n);
        }
        $valor = null;
        if ($texto('valor') !== '') {
            $n = numeroLivre($l['valor']);
            if ($n === null || $n <= 0 || $n > 99999999) $erros[] = 'Preço inválido: ' . mb_substr($texto('valor'), 0, 30);
            else $valor = round($n, 2);
        }
        $idForn = null;
        $nf = $texto('fornecedor');
        if ($nf !== '') {
            $idForn = $forn[chaveNome($nf)] ?? null;
            if (!$idForn) $r['mensagens'][] = 'Fornecedor "' . mb_substr($nf, 0, 50) . '" não cadastrado';
        }

        $chave = $id ? "#$id" : chaveNome($nome);
        if ($nome !== '' && isset($vistos[$chave])) $erros[] = "Repetido na planilha (linha {$vistos[$chave]})";

        if (!$velho) {
            if ($valor === null && $texto('valor') === '') $erros[] = 'Produto novo sem preço';
            if (!$idForn) {
                if (isset($nomeForn[$padrao])) { $idForn = $padrao; $r['mensagens'][] = 'Usado o fornecedor ' . $nomeForn[$padrao]; }
                else $erros[] = 'Escolha o fornecedor padrão';
            }
            if ($qtd === null && $texto('quantidade') === '') $r['mensagens'][] = 'Sem quantidade: entra com 0';
        }
        $r['nome'] = $nome;
        if ($erros) {
            $r['mensagens'] = array_merge($erros, $r['mensagens']);
        } elseif (!$velho) {
            $r['acao'] = 'criar';
            $r['dados'] = ['produto' => $nome, 'id_fornecedor' => $idForn, 'quantidade' => $qtd ?? 0, 'valor' => $valor];
        } else {
            $r['id'] = $id;
            $novo = ['produto' => $nome, 'id_fornecedor' => $idForn ?? (int) $velho['id_fornecedor'], 'quantidade' => $qtd ?? (int) $velho['quantidade'], 'valor' => $valor ?? (float) $velho['valor']];
            $mudou = [];
            if ($novo['produto'] !== $velho['produto']) $mudou[] = 'nome';
            if ($novo['quantidade'] !== (int) $velho['quantidade']) $mudou[] = "estoque {$velho['quantidade']} → {$novo['quantidade']}";
            if (abs($novo['valor'] - (float) $velho['valor']) > 0.001) $mudou[] = 'preço ' . moeda($velho['valor']) . ' → ' . moeda($novo['valor']);
            if ($novo['id_fornecedor'] !== (int) $velho['id_fornecedor']) $mudou[] = 'fornecedor';
            if (!$mudou) { $r['acao'] = 'igual'; $r['mensagens'][] = 'Já cadastrado, nada muda'; }
            elseif (!$atualizar) { $r['acao'] = 'igual'; $r['mensagens'][] = 'Já cadastrado (atualização desligada)'; }
            else { $r['acao'] = 'atualizar'; $r['dados'] = $novo; $r['mensagens'][] = 'Muda: ' . implode(', ', $mudou); }
        }
        if ($nome !== '') $vistos[$chave] ??= $r['linha'];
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
    try {
        if ($aplicar) db()->beginTransaction();
        $res = conferirLinhas($linhas, (int) ($_POST['padrao'] ?? 0), ($_POST['atualizar'] ?? '') === '1');
        if ($aplicar) {
            foreach ($res as $r) {
                if (!$r['dados']) continue;
                $d = $r['dados'];
                $v = [$d['produto'], $d['id_fornecedor'], $d['quantidade'], $d['valor']];
                if ($r['acao'] === 'criar') executar('INSERT INTO produtos (produto, id_fornecedor, quantidade, valor) VALUES (?, ?, ?, ?)', $v);
                else executar('UPDATE produtos SET produto = ?, id_fornecedor = ?, quantidade = ?, valor = ? WHERE id_produto = ?', [...$v, $r['id']]);
            }
            db()->commit();
        }
        foreach ($res as &$r) unset($r['dados'], $r['id']);
        echo json_encode(['linhas' => $res], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (PDOException $ex) {
        if (db()->inTransaction()) db()->rollBack();
        error_log($ex->getMessage());
        echo json_encode(['erro' => 'O banco recusou a gravação. Nada foi alterado.']);
    }
    exit;
}
$forn = consultar('SELECT id_fornecedores id, nome FROM fornecedores ORDER BY nome');
?>
<link rel="stylesheet" href="assets/planilha.css?v=1">
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js" integrity="sha384-EnyY0/GSHQGSxSgMwaIPzSESbqoOLSexfnSMN2AP+39Ckmn92stwABZynq1JyzdT" crossorigin="anonymous" defer></script>
<script src="assets/importar.js?v=1" defer></script>
<div class="imp" id="imp" data-url="<?= e(url('importar_produtos')) ?>">
    <?= campoCsrf() ?>
    <div class="imp-migalhas"><a href="<?= url('produtos') ?>">Produtos</a> / <b>Importar planilha</b></div>
    <?php if (!$forn): ?><div class="aviso erro">Cadastre um fornecedor antes de importar produtos.</div><?php endif ?>

    <section class="card" id="imp-envio">
        <label class="imp-opcao"><input type="checkbox" id="imp-atualizar" checked>
            <span><b>Atualizar os produtos que já existem</b><small>Ligado: preço, estoque e fornecedor passam a ser os da planilha. Desligado: só entram os produtos novos.</small></span></label>
        <label class="imp-opcao"><span><b>Fornecedor padrão</b><small>Usado nos produtos novos quando a planilha não traz um fornecedor já cadastrado.</small></span>
            <select id="imp-padrao"><?php foreach ($forn as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['nome']) ?></option><?php endforeach ?></select></label>
        <div class="soltar" id="imp-soltar" role="button" tabindex="0">
            <i></i><i></i><i></i><i></i>
            <svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5M12 17v-6M9.500 13.500 12 11l2.500 2.500"/></svg>
            <b id="imp-titulo">Solte aqui as suas planilhas</b>
            <small id="imp-dica">ou clique para escolher · não precisa de modelo</small>
            <small>Excel (.xlsx .xls) · CSV · TXT · LibreOffice (.ods) · XML · HTML</small>
            <input type="file" id="imp-arquivo" accept=".xlsx,.xlsm,.xlsb,.xls,.ods,.fods,.csv,.tsv,.txt,.xml,.html,.htm" multiple hidden>
        </div>
        <div class="imp-rodape">
            <button type="button" class="botao sec" id="imp-cancelar" hidden>Cancelar</button>
            <button type="button" class="botao" id="imp-confirmar" disabled>Confirmar</button>
        </div>
    </section>

    <div class="aviso erro" id="imp-erro" hidden></div>
    <section class="card" id="imp-previa" hidden>
        <h2 id="imp-situacao">Prévia: nada foi gravado ainda</h2>
        <div id="imp-arquivos"></div>
        <div class="imp-cartoes" id="imp-cartoes"></div>
        <div class="imp-rodape" id="imp-depois" hidden>
            <a class="botao" href="<?= url('produtos') ?>">Ver os produtos</a>
            <button type="button" class="botao sec" id="imp-relatorio">Baixar relatório</button>
            <button type="button" class="botao sec" id="imp-nova">Nova importação</button>
        </div>
        <div class="imp-tabela rolagem"><table class="lista"><thead><tr><th>Arquivo</th><th>Linha</th><th>Produto</th><th>Situação</th><th>Observação</th></tr></thead><tbody id="imp-linhas"></tbody></table></div>
    </section>
</div>
