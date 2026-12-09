<?php
// 1 produto, 2 produtos
function plural($n, string $um, string $varios): string
{
    return $n . ' ' . ((int) $n === 1 ? $um : $varios);
}
const ESTOQUE_MINIMO = 6; // abaixo disso o sistema alerta

function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function moeda($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
function dataBR(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function digitos(string $v): string { return preg_replace('/\D/', '', $v); }
function limparDoc(string $v): string { return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $v)); }

function validarCPF(string $c): bool
{
    if (!preg_match('/^\d{11}$/', $c) || preg_match('/^(\d)\1{10}$/', $c)) return false;
    for ($t = 9; $t < 11; $t++) {
        for ($s = 0, $i = 0; $i < $t; $i++) $s += $c[$i] * ($t + 1 - $i);
        if ((int) $c[$t] !== ($s * 10 % 11) % 10) return false;
    }
    return true;
}

// Aceita o CNPJ numérico e o novo formato alfanumérico
function validarCNPJ(string $c): bool
{
    if (!preg_match('/^[0-9A-Z]{12}\d{2}$/', $c) || preg_match('/^(\d)\1{13}$/', $c)) return false;
    $pesos = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    for ($t = 12; $t < 14; $t++) {
        for ($s = 0, $i = 0; $i < $t; $i++) $s += (ord($c[$i]) - 48) * $pesos[13 - $t + $i];
        $dv = $s % 11 < 2 ? 0 : 11 - $s % 11;
        if ((int) $c[$t] !== $dv) return false;
    }
    return true;
}

function validarDocumento(string $d): bool { return strlen($d) === 11 ? validarCPF($d) : validarCNPJ($d); }

function formatarDoc(?string $d): string
{
    $d = (string) $d;
    if (strlen($d) === 11) return preg_replace('/(.{3})(.{3})(.{3})(.{2})/', '$1.$2.$3-$4', $d);
    if (strlen($d) === 14) return preg_replace('/(.{2})(.{3})(.{3})(.{4})(.{2})/', '$1.$2.$3/$4-$5', $d);
    return $d;
}

function formatarFone(?string $t): string
{
    $t = (string) $t;
    if (strlen($t) < 10) return $t;
    return preg_replace('/(\d{2})(\d{4,5})(\d{4})/', '($1) $2-$3', $t);
}

// Proteção CSRF sem sessão (funciona também na Vercel)
function csrfToken(): string
{
    static $t = null;
    if ($t) return $t;
    $t = $_COOKIE['csrf'] ?? '';
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        $t = bin2hex(random_bytes(16));
        setcookie('csrf', $t, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => ehHttps()]);
    }
    return $t;
}
function campoCsrf(): string { return '<input type="hidden" name="csrf" value="' . csrfToken() . '">'; }
function conferirCsrf(): void
{
    if (!hash_equals($_COOKIE['csrf'] ?? '-', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Formulário expirado. Volte, recarregue a página e tente de novo.');
    }
}

function url(string $p, array $q = []): string { return 'index.php?' . http_build_query(['p' => $p] + $q); }
function ir(string $p, array $q = []): void { header('Location: ' . url($p, $q)); exit; }

function seloEstoque(int $q): string
{
    if ($q === 0) return '<span class="selo alerta">Esgotado</span>';
    if ($q < ESTOQUE_MINIMO) return '<span class="selo alerta">Estoque baixo</span>';
    return '<span class="selo ok">Normal</span>';
}

// Totais de um período [inicio, fim)
function resumo(string $ini, string $fim): array
{
    return um('SELECT COUNT(*) qtd, COALESCE(SUM(valor_total),0) total FROM venda WHERE data_venda >= ? AND data_venda < ?', [$ini, $fim]);
}
function rankingFuncionarios(string $ini, string $fim): array
{
    return consultar('SELECT COALESCE(f.nome, \'Administrador\') nome, COUNT(*) qtd, SUM(v.valor_total) total FROM venda v
        LEFT JOIN funcionarios f ON f.id_funcionario = v.id_funcionario
        WHERE v.data_venda >= ? AND v.data_venda < ?
        GROUP BY f.id_funcionario, f.nome ORDER BY total DESC', [$ini, $fim]);
}
function produtosVendidos(string $ini, string $fim): array
{
    return consultar('SELECT p.produto, SUM(i.quantidade) qtd, SUM(i.quantidade * i.valor_unitario) total FROM itens i
        JOIN venda v ON v.id_venda = i.id_venda JOIN produtos p ON p.id_produto = i.id_produto
        WHERE v.data_venda >= ? AND v.data_venda < ?
        GROUP BY p.id_produto, p.produto ORDER BY qtd DESC, total DESC', [$ini, $fim]);
}

function barras(array $dados): string // [rótulo => valor]
{
    $max = max(1, ...array_values($dados ?: [1]));
    $h = '<div class="grafico">';
    foreach ($dados as $r => $v) {
        $pct = round($v / $max * 100, 1);
        $h .= '<div class="coluna" title="' . e($r) . ': ' . moeda($v) . '"><div class="trilho"><i style="height:' . $pct . '%"></i></div><span>' . e($r) . '</span></div>';
    }
    return $h . '</div>';
}

// Login do sistema: e-mail RISK ou RA (gerados pelo código do usuário; o administrador é o 0)
const EMAIL_ADMIN = 'admin@risk.com.br';

function raUsuario(int $id): string
{
    return 'RA' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

function emailRisk(string $nome, int $id): string
{
    $primeiro = mb_strtolower(explode(' ', trim($nome))[0]);
    $primeiro = strtr($primeiro, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','ë'=>'e','í'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
    return preg_replace('/[^a-z]/', '', $primeiro) . '.' . str_pad((string) $id, 4, '0', STR_PAD_LEFT) . '@risk.com.br';
}

// devolve o código do usuário digitado (0 = administrador) ou null se não existir esse formato
function idDoLogin(string $login): ?int
{
    $login = mb_strtolower(trim($login));
    if ($login === EMAIL_ADMIN) return 0;
    if (preg_match('/^(?:ra)?\s*(\d{1,9})$/', $login, $m)) return (int) $m[1];
    if (preg_match('/^[a-z]*\.(\d{1,9})@risk\.com\.br$/', $login, $m)) {
        $u = um('SELECT nome FROM funcionarios WHERE id_funcionario = ?', [(int) $m[1]]);
        return $u && emailRisk($u['nome'], (int) $m[1]) === $login ? (int) $m[1] : null;
    }
    return null;
}
