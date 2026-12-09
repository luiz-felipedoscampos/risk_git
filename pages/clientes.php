<?php
require_once __DIR__ . '/../includes/cadastro.php';
require_once __DIR__ . '/../includes/exportar.php';
if (isset($_GET['importar']) && $eu['admin']) { require __DIR__ . '/../includes/importar_clientes.php'; return; }
if (isset($_GET['historico'])) { require __DIR__ . '/../includes/historico_cliente.php'; return; }

telaCadastro([
    'novo' => 'Novo cliente', 'pagina' => 'clientes', 'tabela' => 'clientes', 'id' => 'id_cliente', 'ordem' => 'nome', 'vinho' => true,
    'automatico' => ['id_funcionario' => $eu['id_funcionario']], // quem está logado (vazio = administrador)
    'painel' => function () {
        $linhas = [['CPF/CNPJ', 'Nome / Razão social', 'RG', 'Telefone', 'Endereço']];
        foreach (consultar('SELECT * FROM clientes ORDER BY nome') as $c)
            $linhas[] = [formatarDoc($c['cpf_cnpj']), $c['nome'], (string) $c['rg'], formatarFone($c['telefone']), (string) $c['endereco']];
        // botões Editar e Excluir sempre visíveis, mesmo com a tabela larga
        echo '<style>#lista-cadastro td:last-child{position:sticky;right:0;background:var(--card)}#lista-cadastro .link{padding:6px 14px;border-radius:999px;border:1px solid var(--borda)}#lista-cadastro .link:not(.perigo){background:var(--azul);border-color:var(--azul);color:#fff}</style>';
        echo '<div class="barra-planilha naoimprime">';
        if (!empty($GLOBALS['eu']['admin'])) echo '<a class="botao" href="' . url('clientes', ['importar' => 1]) . '">Importar planilha</a>';
        botaoExportar('clientes-risk-' . date('Y-m-d'), 'Clientes', ['Clientes' => $linhas]);
        echo '</div>';
    },
    'campos' => [
        'cpf_cnpj'       => ['rotulo' => 'CPF / CNPJ', 'tipo' => 'documento', 'obrigatorio' => true],
        'nome'           => ['rotulo' => 'Nome / Razão social', 'obrigatorio' => true, 'max' => 50],
        'rg'             => ['rotulo' => 'RG (pessoa física)', 'tipo' => 'rg'],
        'telefone'       => ['rotulo' => 'Telefone', 'tipo' => 'fone', 'obrigatorio' => true],
        'endereco'       => ['rotulo' => 'Endereço completo', 'obrigatorio' => true, 'max' => 250, 'largo' => true],
    ],
    'colunas' => [
        'Nome'     => fn($l) => e($l['nome']) . '<br><a class="dica" href="' . e(url('clientes', ['historico' => $l['id_cliente']])) . '">Ver compras</a>',
        'CPF/CNPJ' => fn($l) => e(formatarDoc($l['cpf_cnpj'])),
        'RG'       => fn($l) => e($l['rg']),
        'Telefone' => fn($l) => e(formatarFone($l['telefone'])),
        'Endereço' => fn($l) => e($l['endereco']),
    ],
]);
