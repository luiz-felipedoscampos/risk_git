<?php
// Importação de fornecedores: o navegador lê a planilha; aqui cada linha é conferida e (se confirmado) gravada
function conferirFornecedores(array $linhas): array
{
    $atuais = [];
    foreach (consultar('SELECT * FROM fornecedores') as $f) $atuais[$f['cpf_cnpj']] = $f;
    $vistos = $saida = [];
    foreach ($linhas as $l) {
        $t = fn(string $k) => is_scalar($l[$k] ?? null) ? trim((string) $l[$k]) : '';
        $doc = limparDoc($t('cpf_cnpj'));
        // o Excel costuma apagar os zeros do começo
        $cheio = str_pad($doc, strlen($doc) > 11 ? 14 : 11, '0', STR_PAD_LEFT);
        if (ctype_digit($doc) && !validarDocumento($doc) && validarDocumento($cheio)) $doc = $cheio;
        $velho = $atuais[$doc] ?? null;
        $d = [];
        foreach (['nome', 'rg', 'telefone', 'responsavel', 'endereco'] as $k) {
            $v = $k === 'telefone' ? preg_replace('/\D/', '', $t($k)) : $t($k);
            $d[$k] = $v !== '' ? $v : (string) ($velho[$k] ?? ''); // célula vazia mantém o que já existe
        }
        $erros = [];
        if (!validarDocumento($doc)) $erros[] = 'CNPJ/CPF inválido';
        elseif (isset($vistos[$doc])) $erros[] = 'Repetido na planilha';
        if ($d['nome'] === '' || mb_strlen($d['nome']) > 50) $erros[] = 'Nome vazio ou com mais de 50 letras';
        if (!preg_match('/^\d{10,11}$/', $d['telefone'])) $erros[] = 'Telefone precisa ter DDD';
        if ($d['endereco'] === '' || mb_strlen($d['endereco']) > 250) $erros[] = 'Endereço vazio ou longo demais';
        if (mb_strlen($d['rg']) > 14) $erros[] = 'RG longo demais';
        if (mb_strlen($d['responsavel']) > 50) $erros[] = 'Responsável com mais de 50 letras';
        $vistos[$doc] = true;
        $mudou = !$velho || array_filter(array_keys($d), fn($k) => $d[$k] !== (string) $velho[$k]);
        $acao = $erros ? 'erro' : (!$velho ? 'criar' : ($mudou ? 'atualizar' : 'igual'));
        $saida[] = ['linha' => (int) ($l['linha'] ?? 0), 'nome' => $d['nome'], 'doc' => formatarDoc($doc), 'acao' => $acao,
            'mensagem' => implode('; ', $erros), 'dados' => $d, 'chave' => $doc];
    }
    return $saida;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    $linhas = json_decode((string) ($_POST['linhas'] ?? ''), true);
    if (!is_array($linhas) || !$linhas || count($linhas) > 3000) { echo json_encode(['erro' => 'Envie de 1 a 3000 linhas.']); exit; }
    try {
        $res = conferirFornecedores(array_values(array_filter($linhas, 'is_array')));
        if (($_POST['aplicar'] ?? '') === '1') {
            db()->beginTransaction();
            foreach ($res as $r) {
                $v = [...array_values($r['dados']), $r['chave']];
                $v[1] = cifrar($v[1]);
                $v[5] = cifrar($v[5]);
                if ($r['acao'] === 'criar') executar('INSERT INTO fornecedores (nome, rg, telefone, responsavel, endereco, cpf_cnpj) VALUES (?,?,?,?,?,?)', $v);
                if ($r['acao'] === 'atualizar') executar('UPDATE fornecedores SET nome = ?, rg = ?, telefone = ?, responsavel = ?, endereco = ? WHERE cpf_cnpj = ?', $v);
            }
            db()->commit();
        }
        foreach ($res as &$r) unset($r['dados'], $r['chave']);
        echo json_encode(['linhas' => $res], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (PDOException $ex) {
        if (db()->inTransaction()) db()->rollBack();
        error_log($ex->getMessage());
        echo json_encode(['erro' => 'O banco recusou a gravação. Nada foi alterado.']);
    }
    exit;
}
?>
<link rel="stylesheet" href="assets/planilha.css?v=1">
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js" integrity="sha384-EnyY0/GSHQGSxSgMwaIPzSESbqoOLSexfnSMN2AP+39Ckmn92stwABZynq1JyzdT" crossorigin="anonymous" defer></script>
<script src="assets/importar_fornecedores.js?v=1" defer></script>
<div class="imp" id="impf" data-url="<?= e(url('fornecedores', ['importar' => 1])) ?>">
    <?= campoCsrf() ?>
    <div class="imp-migalhas"><a href="<?= url('fornecedores') ?>">Fornecedores</a> / <b>Importar planilha</b></div>
    <section class="card">
        <label class="soltar">
            <i></i><i></i><i></i><i></i>
            <b>Solte aqui a planilha de fornecedores</b>
            <small>ou clique para escolher · Excel, CSV ou LibreOffice</small>
            <small>Colunas: CNPJ/CPF, Nome, Telefone, Endereço, Responsável, RG</small>
            <input type="file" accept=".xlsx,.xls,.ods,.csv,.txt" hidden>
        </label>
        <div class="imp-rodape"><button type="button" class="botao" disabled>Confirmar</button></div>
    </section>
    <div class="aviso erro" hidden></div>
    <section class="card" hidden>
        <h2></h2>
        <div class="imp-tabela rolagem"><table class="lista"><thead><tr><th>Linha</th><th>Fornecedor</th><th>CNPJ/CPF</th><th>Situação</th><th>Observação</th></tr></thead><tbody></tbody></table></div>
    </section>
</div>
