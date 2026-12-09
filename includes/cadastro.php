<?php
// Tela genérica de cadastro (listar, incluir, editar, excluir) usada por clientes, produtos, etc.
// Os nomes de tabela e coluna vêm SOMENTE do código; os valores vão por prepared statement.
function telaCadastro(array $cfg): void
{
    ['pagina' => $pagina, 'tabela' => $tabela, 'id' => $pk, 'campos' => $campos, 'ordem' => $ordem] = $cfg;
    $erros = [];
    $pode = empty($cfg['soAdmin']) || !empty($GLOBALS['eu']['admin']); // pode incluir e alterar
    $idEdicao = $pode ? (int) ($_GET['editar'] ?? 0) : 0;
    $atual = $idEdicao ? um("SELECT * FROM $tabela WHERE $pk = ?", [$idEdicao]) : null;
    if (!$atual) $idEdicao = 0;
    $v = $atual ?? [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$pode) {
            $erros[] = 'Somente o administrador pode alterar este cadastro.';
        } elseif (isset($_POST['excluir']) && empty($GLOBALS['eu']['admin'])) {
            $erros[] = 'Somente o administrador pode excluir cadastros.';
        } elseif (isset($_POST['excluir']) && (int) $_POST['excluir'] === ($cfg['protegido'] ?? 0)) {
            $erros[] = 'Este é o cadastro do administrador e não pode ser excluído.';
        } elseif (isset($_POST['excluir'])) {
            try {
                executar("DELETE FROM $tabela WHERE $pk = ?", [(int) $_POST['excluir']]);
                ir($pagina, ['ok' => 1]);
            } catch (PDOException $ex) {
                $erros[] = 'Não dá para excluir: este registro está ligado a outros (chave estrangeira).';
            }
        } else {
            $dados = [];
            foreach ($campos as $nome => $c) {
                $bruto = trim((string) ($_POST[$nome] ?? ''));
                $v[$nome] = $bruto;
                $tipo = $c['tipo'] ?? 'texto';
                if ($tipo === 'senha') { // em branco mantém a senha atual
                    $s = (string) ($_POST[$nome] ?? '');
                    if ($s !== '' && senhaFraca($s)) $erros[] = senhaFraca($s);
                    elseif ($s !== '') $dados[$nome] = password_hash($s, PASSWORD_DEFAULT);
                    continue;
                }
                $obrig = $c['obrigatorio'] ?? false;
                if ($bruto === '') {
                    if ($obrig) $erros[] = "Preencha o campo {$c['rotulo']}.";
                    $dados[$nome] = null;
                    continue;
                }
                $val = $bruto;
                switch ($tipo) {
                    case 'cpf':
                        $val = digitos($bruto);
                        if (!validarCPF($val)) $erros[] = 'CPF inválido.';
                        break;
                    case 'documento':
                        $val = limparDoc($bruto);
                        if (!validarDocumento($val)) $erros[] = 'CPF/CNPJ inválido.';
                        break;
                    case 'cnpj':
                        $val = limparDoc($bruto);
                        if (!validarCNPJ($val)) $erros[] = 'CNPJ inválido.';
                        break;
                    case 'rg':
                        $val = limparDoc($bruto);
                        if (!preg_match('/^[0-9A-Z]{5,14}$/', $val)) $erros[] = 'RG inválido (de 5 a 14 letras/números).';
                        break;
                    case 'fone':
                        $val = digitos($bruto);
                        if (!preg_match('/^\d{10,11}$/', $val)) $erros[] = 'Telefone deve ter DDD + número.';
                        break;
                    case 'inteiro':
                        if (!preg_match('/^\d{1,7}$/', $bruto)) $erros[] = "{$c['rotulo']} deve ser um número inteiro (0 ou mais).";
                        $val = (int) $bruto;
                        break;
                    case 'dinheiro':
                        $n = str_contains($bruto, ',') ? str_replace(['.', ','], ['', '.'], $bruto) : $bruto;
                        if (!is_numeric($n) || $n <= 0 || $n > 99999999) $erros[] = "{$c['rotulo']} inválido.";
                        $val = round((float) $n, 2);
                        break;
                    case 'data':
                        $d = DateTime::createFromFormat('Y-m-d', $bruto);
                        if (!$d || $d->format('Y-m-d') !== $bruto || $bruto > date('Y-m-d')) $erros[] = "{$c['rotulo']} inválida.";
                        break;
                    case 'select':
                        if (!isset($c['opcoes'][$bruto])) $erros[] = "Selecione {$c['rotulo']}.";
                        break;
                }
                if (isset($c['max']) && mb_strlen((string) $val) > $c['max']) $erros[] = "{$c['rotulo']}: máximo de {$c['max']} caracteres.";
                $dados[$nome] = $val;
            }
            if (!$erros) {
                foreach (['CPF', 'cpf_cnpj', 'rg'] as $k) if (isset($dados[$k]) && isset(COLUNAS_PROTEGIDAS[$tabela])) $dados[$k] = cifrar($dados[$k]);
                try {
                    $cols = array_keys($dados);
                    if ($idEdicao) {
                        $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
                        executar("UPDATE $tabela SET $set WHERE $pk = ?", [...array_values($dados), $idEdicao]);
                    } else {
                        $dados += $cfg['automatico'] ?? []; // preenchido pelo sistema, só na inclusão
                        $cols = array_keys($dados);
                        $marc = implode(',', array_fill(0, count($cols), '?'));
                        executar("INSERT INTO $tabela (" . implode(',', $cols) . ") VALUES ($marc)", array_values($dados));
                    }
                    ir($pagina, ['ok' => 1]);
                } catch (PDOException $ex) {
                    if (!str_starts_with((string) $ex->getCode(), '23')) throw $ex; // 23xxx = repetido ou em uso
                    $erros[] = 'Já existe um cadastro com este documento.';
                }
            }
        }
    }

    $busca = trim((string) ($_GET['busca'] ?? ''));
    $viva = isset($cfg['texto']); // busca instantânea, sem recarregar a página
    $lista = consultar("SELECT * FROM $tabela ORDER BY $ordem");
    if (isset($cfg['filtrar'])) $lista = array_values(array_filter($lista, $cfg['filtrar']));
    if ($busca !== '' && !$viva) {
        $lista = array_values(array_filter($lista, fn($l) => mb_stripos(implode(' ', $l), $busca) !== false));
    }

    foreach ($erros as $err) echo '<div class="aviso erro">' . e($err) . '</div>';

    if (isset($cfg['painel'])) $cfg['painel']();

    // com 'recolher', o formulário só abre quando for usado
    $recolher = !empty($cfg['recolher']);
    $titulo = $idEdicao ? 'Editar cadastro' : ($cfg['novo'] ?? 'Novo cadastro');
    $classe = !empty($cfg['vinho']) ? 'card vinho' : 'card';
    // telas com campo de CNPJ ou de endereço ganham o preenchimento automático
    $temCnpj = (bool) array_filter($campos, fn($c) => in_array($c['tipo'] ?? '', ['documento', 'cnpj']));
    if ($temCnpj || isset($campos['endereco'])) echo '<link rel="stylesheet" href="assets/cnpj.css?v=1">';
    if ($temCnpj) echo '<script src="assets/cnpj.js?v=2" defer></script>';
    if (isset($campos['endereco'])) echo '<script src="assets/cep.js?v=1" defer></script>';
    if ($pode) {
        echo $recolher
            ? '<details class="' . $classe . ' recolhe"' . ($idEdicao || $erros ? ' open' : '') . '><summary>' . ($idEdicao ? '' : '+ ') . $titulo . '</summary>'
            : '<section class="' . $classe . '"><h2>' . $titulo . '</h2>';
        echo '<form method="post" action="' . e(url($pagina, $idEdicao ? ['editar' => $idEdicao] : [])) . '" class="grade">' . campoCsrf();
        foreach ($campos as $nome => $c) {
            $tipo = $c['tipo'] ?? 'texto';
            $req = ($c['obrigatorio'] ?? false) ? ' required' : '';
            $val = $v[$nome] ?? '';
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $val !== '') {
                if (in_array($tipo, ['cpf', 'documento', 'cnpj'])) $val = formatarDoc($val);
                if ($tipo === 'fone') $val = formatarFone($val);
                if ($tipo === 'dinheiro') $val = number_format((float) $val, 2, ',', '');
            }
            if (isset($c['grupo'])) echo '<h3 class="largo grupo">' . e($c['grupo']) . '</h3>';
            echo '<label class="' . (!empty($c['largo']) ? 'largo' : '') . '">' . e($c['rotulo']) . ($req ? ' *' : '');
            if ($tipo === 'select') {
                echo "<select name=\"$nome\"$req><option value=\"\">Selecione...</option>";
                foreach ($c['opcoes'] as $k => $t) echo '<option value="' . e($k) . '"' . ((string) $val === (string) $k ? ' selected' : '') . '>' . e($t) . '</option>';
                echo '</select>';
            } elseif ($tipo === 'senha') {
                echo "<input type=\"password\" name=\"$nome\" autocomplete=\"new-password\" minlength=\"8\" placeholder=\"" . ($idEdicao ? 'Em branco mantém a atual' : 'Mínimo 8, com letras e números') . '">';
            } else {
                $input = ['data' => 'date', 'inteiro' => 'number'][$tipo] ?? 'text';
                $extra = $tipo === 'inteiro' ? ' min="0"' : (isset($c['max']) && $input === 'text' && !in_array($tipo, ['cpf', 'documento', 'cnpj', 'fone', 'rg']) ? " maxlength=\"{$c['max']}\"" : '');
                echo "<input type=\"$input\" name=\"$nome\" value=\"" . e($val) . "\" data-mascara=\"$tipo\"$req$extra>";
            }
            echo '</label>';
        }
        echo '<div class="acoes largo"><button class="botao">Salvar</button>';
        if ($idEdicao) echo '<a class="botao sec" href="' . url($pagina) . '">Cancelar</a>';
        echo '</div></form>' . ($recolher ? '</details>' : '</section>');
    }

    if (isset($cfg['listagem'])) { $cfg['listagem']($lista); return; } // tela com visual próprio

    echo '<section class="card"><div class="topo"><h2>Cadastrados (' . count($lista) . ')</h2>';
    echo $viva
        ? '<input type="search" class="procura" placeholder="Procurar na lista" aria-label="Procurar na lista" data-procura="#lista-cadastro" value="' . e($busca) . '">'
        : '<form class="busca"><input type="hidden" name="p" value="' . e($pagina) . '"><input name="busca" placeholder="Buscar..." value="' . e($busca) . '"><button class="botao sec">Buscar</button></form>';
    echo '</div><div class="rolagem"><table class="lista" id="lista-cadastro"><tr><th>#</th>';
    foreach ($cfg['colunas'] as $titulo => $f) echo "<th>$titulo</th>";
    echo '<th></th></tr>';
    foreach ($lista as $l) {
        echo '<tr' . ($viva ? ' data-texto="' . e($cfg['texto']($l)) . '"' : '') . '><td>' . (int) $l[$pk] . '</td>';
        foreach ($cfg['colunas'] as $f) echo '<td>' . $f($l) . '</td>';
        echo '<td><div class="acoes">';
        if ($pode) echo '<a class="link" href="' . url($pagina, ['editar' => $l[$pk]]) . '">Editar</a>';
        if (!empty($GLOBALS['eu']['admin'])) echo '<form method="post" action="' . url($pagina) . '" data-confirmar="Excluir este cadastro?">' . campoCsrf() . '<button class="link perigo" name="excluir" value="' . (int) $l[$pk] . '">Excluir</button></form>';
        echo '</div></td></tr>';
    }
    if (!$lista) echo '<tr><td colspan="9" class="vazio">Nenhum registro.</td></tr>';
    echo '</table></div></section>';
}
