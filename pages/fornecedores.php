<?php
require_once __DIR__ . '/../includes/cadastro.php';
require_once __DIR__ . '/../includes/exportar.php';
if (isset($_GET['importar']) && $eu['admin']) { require __DIR__ . '/../includes/importar_fornecedores.php'; return; }

telaCadastro([
    'soAdmin' => true, 'novo' => 'Novo fornecedor', 'pagina' => 'fornecedores', 'tabela' => 'fornecedores', 'id' => 'id_fornecedores', 'ordem' => 'nome',
    'painel' => function () {
        $linhas = [['CNPJ/CPF', 'Nome / Razão social', 'RG', 'Telefone', 'Responsável', 'Endereço']];
        foreach (consultar('SELECT * FROM fornecedores ORDER BY nome') as $f)
            $linhas[] = [formatarDoc($f['cpf_cnpj']), $f['nome'], (string) $f['rg'], formatarFone($f['telefone']), (string) $f['responsavel'], (string) $f['endereco']];
        echo '<div class="barra-planilha naoimprime">';
        if (!empty($GLOBALS['eu']['admin'])) echo '<a class="botao" href="' . url('fornecedores', ['importar' => 1]) . '">Importar planilha</a>';
        botaoExportar('fornecedores-risk-' . date('Y-m-d'), 'Fornecedores', ['Fornecedores' => $linhas]);
        echo '</div>';
    },
    'campos' => [
        'cpf_cnpj'    => ['rotulo' => 'CNPJ / CPF', 'tipo' => 'documento', 'obrigatorio' => true],
        'nome'        => ['rotulo' => 'Nome / Razão social', 'obrigatorio' => true, 'max' => 50],
        'rg'          => ['rotulo' => 'RG (pessoa física)', 'tipo' => 'rg'],
        'telefone'    => ['rotulo' => 'Telefone', 'tipo' => 'fone', 'obrigatorio' => true],
        'responsavel' => ['rotulo' => 'Responsável', 'max' => 50],
        'endereco'    => ['rotulo' => 'Endereço completo', 'obrigatorio' => true, 'max' => 250, 'largo' => true],
    ],
    'colunas' => [
        'Nome'        => fn($l) => e($l['nome']),
        'CNPJ/CPF'    => fn($l) => e(formatarDoc($l['cpf_cnpj'])),
        'Telefone'    => fn($l) => e(formatarFone($l['telefone'])),
        'Responsável' => fn($l) => e($l['responsavel']),
    ],
]);
