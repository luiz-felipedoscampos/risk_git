<?php
require_once __DIR__ . '/../includes/cadastro.php';
$emp = um('SELECT id_empresa FROM empresa ORDER BY id_empresa');
$protegido = (int) ($emp['id_empresa'] ?? 0);
if ($emp && empty($_GET['editar'])) $_GET['editar'] = $emp['id_empresa'];
echo '<p class="dica">Estes dados saem no comprovante. O CNPJ também é o login do administrador.</p>';

telaCadastro([
    'pagina' => 'empresa', 'tabela' => 'empresa', 'id' => 'id_empresa', 'ordem' => 'id_empresa', 'protegido' => $protegido,
    'campos' => [
        'razao_social'       => ['rotulo' => 'Razão social', 'obrigatorio' => true, 'max' => 100],
        'nome_fantasia'      => ['rotulo' => 'Nome fantasia', 'obrigatorio' => true, 'max' => 50],
        'cnpj'               => ['rotulo' => 'CNPJ', 'tipo' => 'cnpj', 'obrigatorio' => true],
        'inscricao_estadual' => ['rotulo' => 'Inscrição estadual', 'max' => 20],
        'telefone'           => ['rotulo' => 'Telefone', 'tipo' => 'fone', 'obrigatorio' => true],
        'email'              => ['rotulo' => 'E-mail', 'max' => 100],
        'endereco'           => ['rotulo' => 'Endereço completo', 'obrigatorio' => true, 'max' => 250, 'largo' => true],
    ],
    'colunas' => [
        'Nome fantasia' => fn($l) => e($l['nome_fantasia']),
        'CNPJ'          => fn($l) => e(formatarDoc($l['cnpj'])),
        'Telefone'      => fn($l) => e(formatarFone($l['telefone'])),
    ],
]);
