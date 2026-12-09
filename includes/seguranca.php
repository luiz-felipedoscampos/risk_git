<?php
// Proteções que valem para todas as telas
const SENHA_MINIMA = 8;
const DESCONTO_MAXIMO_COLABORADOR = 10; // % — o administrador não tem limite

// código que só os <script> do próprio sistema recebem
function nonce(): string
{
    static $n = null;
    return $n ??= base64_encode(random_bytes(16));
}

function protegerPedido(): void
{
    header('X-Frame-Options: DENY'); // ninguém coloca o sistema dentro de outra página
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . nonce() . "' https://cdn.sheetjs.com; script-src-attr 'none'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; connect-src 'self' https://viacep.com.br https://brasilapi.com.br; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (ehHttps()) header('Strict-Transport-Security: max-age=31536000');
    header_remove('X-Powered-By');

    // só aceita texto (listas apenas no carrinho) e remove o byte nulo
    $limpar = function (array $dados, array $listas = []) use (&$limpar): array {
        $saida = [];
        foreach ($dados as $k => $v) {
            if (is_string($v)) $saida[$k] = str_replace("\0", '', $v);
            elseif (is_array($v) && in_array($k, $listas, true)) $saida[$k] = array_map(fn($x) => is_string($x) ? str_replace("\0", '', $x) : '', $v);
        }
        return $saida;
    };
    $_GET = $limpar($_GET);
    $_POST = $limpar($_POST, ['produto', 'qtd']);
    $_COOKIE = $limpar($_COOKIE);
}

function ehHttps(): bool
{
    return !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

// mensagem sem nenhum detalhe interno
function falhar(): never
{
    http_response_code(500);
    exit('<!DOCTYPE html><meta charset="utf-8"><title>RISK</title><p>Não foi possível concluir o pedido. Volte e tente de novo.</p><p><a href="index.php">Ir para o início</a></p>');
}

function senhaFraca(string $s): ?string
{
    if (strlen($s) < SENHA_MINIMA || !preg_match('/[A-Za-z]/', $s) || !preg_match('/\d/', $s))
        return 'A senha precisa ter pelo menos ' . SENHA_MINIMA . ' caracteres, com letras e números.';
    if (strlen($s) > 72) return 'A senha pode ter no máximo 72 caracteres.';
    return null;
}

// ---------- bloqueio de tentativas de senha (janela de 15 minutos)
function origem(): string
{
    // na Vercel o cabeçalho é preenchido por ela; fora dela não dá para confiar nele
    $ip = getenv('VERCEL') ? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]) : '';
    return hash('sha256', $ip !== '' ? $ip : ($_SERVER['REMOTE_ADDR'] ?? ''));
}

// registra a tentativa ANTES de conferir a senha; devolve false quando passou do limite
function podeTentar(string $conta, bool $conhecido = false): bool
{
    try { db()->exec('CREATE TABLE IF NOT EXISTS tentativas_login (conta CHAR(64) NOT NULL, ip CHAR(64) NOT NULL, momento INT NOT NULL)'); }
    catch (PDOException $ex) { error_log($ex->getMessage()); }
    $c = hash('sha256', $conta);
    $ip = origem();
    executar('DELETE FROM tentativas_login WHERE momento < ?', [time() - 900]);
    executar('INSERT INTO tentativas_login (conta, ip, momento) VALUES (?,?,?)', [$c, $ip, time()]);
    $n = fn(string $onde, array $v) => (int) um("SELECT COUNT(*) n FROM tentativas_login WHERE $onde", $v)['n'];
    return $n('conta = ? AND ip = ?', [$c, $ip]) <= 5 && $n('ip = ?', [$ip]) <= 30 && ($conhecido || $n('conta = ?', [$c]) <= 50); // aparelho que já entrou não é travado por ataques de fora
}

function limparTentativas(string $conta): void
{
    executar('DELETE FROM tentativas_login WHERE conta = ? AND ip = ?', [hash('sha256', $conta), origem()]);
}
