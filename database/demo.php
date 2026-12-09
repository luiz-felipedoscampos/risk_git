<?php
// Banco de DEMONSTRAÇÃO (SQLite com dados fictícios) usado só no link da Vercel.
function abrirDemo(array $opcoes): PDO
{
    $arq = sys_get_temp_dir() . '/risk_demo_v5.db';
    if (!is_file($arq)) {
        $tmp = $arq . '.' . getmypid() . '.' . bin2hex(random_bytes(3));
        criarDemo(new PDO("sqlite:$tmp", null, null, $opcoes));
        rename($tmp, $arq);
    }
    $pdo = new PDO("sqlite:$arq", null, null, $opcoes);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function docFicticio(string $base, bool $cnpj): string
{
    for ($n = 0; $n < 100; $n++) {
        $d = $base . sprintf('%02d', $n);
        if ($cnpj ? validarCNPJ($d) : validarCPF($d)) return $d;
    }
    return $base . '00';
}

function criarDemo(PDO $db): void
{
    // reaproveita o script do MySQL, adaptando para SQLite
    $sql = file_get_contents(__DIR__ . '/banco_risk.sql');
    $sql = preg_replace(['/^--.*$/m', '/CREATE DATABASE[^;]*;/', '/USE banco_risk;/', '/INT AUTO_INCREMENT PRIMARY KEY/', '/ENGINE=InnoDB/'],
        ['', '', '', 'INTEGER PRIMARY KEY AUTOINCREMENT', ''], $sql);
    $db->exec($sql);

    $ins = function (string $t, array $d) use ($db): int {
        $db->prepare("INSERT INTO $t (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
        return (int) $db->lastInsertId();
    };
    $db->exec("UPDATE empresa SET senha_hash = '\$2y\$10\$D9zHUn/TCfQQx19wAtYM5e2jDFO/73xIC4AYTomBh.F5vfAWy6hom'"); // administrador de demonstração: senha admin123
    mt_srand(2026);
    $db->beginTransaction();
    foreach (['Ana Vendedora', 'Bruno Balcão', 'Carla Consultora', 'Diego Técnico'] as $i => $n) {
        $ins('funcionarios', ['nome' => $n, 'CPF' => docFicticio('10000000' . ($i + 1), false), 'rg' => 'MG000000' . $i, 'contato' => '3190000000' . $i, 'endereco' => 'Endereço fictício, ' . ($i + 1), 'data_nascimento' => '1995-0' . ($i + 1) . '-15', 'senha_hash' => '$2y$10$AzKb/YH16zdg/qC/2wH7geijtVyiNcFSaumCWjqv/M.OpZVYCRzem']); // senha de demonstração: risk123
    }
    foreach (['Cliente Exemplo Um', 'Cliente Exemplo Dois', 'Cliente Exemplo Três', 'Cliente Exemplo Quatro', 'Cliente Exemplo Cinco'] as $i => $n) {
        $ins('clientes', ['id_funcionario' => 1 + $i % 4, 'nome' => $n, 'cpf_cnpj' => docFicticio('20000000' . ($i + 1), false), 'rg' => 'MG111111' . $i, 'telefone' => '3191111000' . $i, 'endereco' => 'Rua Fictícia, ' . (10 + $i) . ' - Betim/MG']);
    }
    foreach (['Distribuidora Alfa (fictícia)', 'Peças Beta (fictícia)'] as $i => $n) {
        $ins('fornecedores', ['nome' => $n, 'cpf_cnpj' => docFicticio('3000000' . $i . '0001', true), 'telefone' => '3133330000', 'endereco' => 'Av. Fictícia, 500', 'responsavel' => 'Contato ' . ($i + 1)]);
    }
    $prods = [['SSD NVMe 1TB', 449.9, 32], ['Memória RAM DDR4 16GB', 289.9, 40], ['Fonte 650W 80 Plus', 379.0, 4], ['Mouse gamer', 99.9, 55], ['Teclado mecânico', 219.9, 18], ['Monitor 24 polegadas', 799.0, 3], ['Placa-mãe AM4', 589.0, 11], ['Cooler para processador', 129.9, 0], ['Cabo HDMI 2m', 29.9, 80], ['Gabinete ATX', 259.0, 9]];
    foreach ($prods as $i => [$n, $v, $q]) $ins('produtos', ['id_fornecedor' => 1 + $i % 2, 'quantidade' => $q, 'produto' => $n, 'valor' => $v]);

    $hoje = new DateTime('today');
    $dia = new DateTime(((int) $hoje->format('Y') - 3) . '-01-03');
    $datas = [];
    while ($dia < $hoje) { $datas[] = $dia->format('Y-m-d'); $dia->modify('+' . mt_rand(1, $dia->format('Y') < $hoje->format('Y') ? 8 - ($dia->format('Y') - $hoje->format('Y') + 3) * 2 : 4) . ' days'); }
    array_push($datas, $hoje->format('Y-m-d'), $hoje->format('Y-m-d'));
    foreach ($datas as $data) {
        $id = $ins('venda', ['id_funcionario' => mt_rand(1, 4), 'id_cliente' => mt_rand(1, 5), 'data_venda' => $data, 'valor_total' => 0]);
        $total = 0;
        foreach ((array) array_rand($prods, mt_rand(2, 3)) as $k) {
            $q = mt_rand(1, 3);
            $ins('itens', ['id_produto' => $k + 1, 'id_venda' => $id, 'quantidade' => $q, 'valor_unitario' => $prods[$k][1]]);
            $total += $q * $prods[$k][1];
        }
        $db->prepare('UPDATE venda SET valor_total = ? WHERE id_venda = ?')->execute([round($total, 2), $id]);
    }
    $db->commit();
}
