<?php
// Login sem sessão no servidor (funciona no XAMPP e na Vercel): cookie assinado com o hash da senha.
// Tipos: "a" = administrador (a empresa, entra com CNPJ) · "f" = colaborador (entra com CPF)
const COOKIE_LOGIN = 'risk_login';

function opcoesCookie(int $expira = 0): array
{
    return ['expires' => $expira, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => ehHttps()];
}

// assinatura do login: usa também o segredo do banco, para quem só copiar os dados não conseguir forjar o cookie
function assinar(string $dados, string $hash): string
{
    $c = require __DIR__ . '/../config.php';
    [$tipo, $id] = explode('.', $dados);
    return hash_hmac('sha256', $dados, $hash . '|' . $c['url'] . '|' . $c['senha'] . '|' . versaoSessao("$tipo.$id"));
}

// cada "Sair" aumenta a versão: os cookies antigos (mesmo copiados) param de valer
function versaoSessao(string $conta): int
{
    try { return (int) (um('SELECT versao FROM sessoes WHERE conta = ?', [$conta])['versao'] ?? 0); }
    catch (PDOException $ex) {
        db()->exec('CREATE TABLE IF NOT EXISTS sessoes (conta VARCHAR(20) PRIMARY KEY, versao INT NOT NULL)');
        return 0;
    }
}

// marca no navegador quem já entrou antes (não dá acesso, só evita o bloqueio causado por terceiros)
function marcaAparelho(string $tipo, int $id, string $hash): string
{
    $c = require __DIR__ . '/../config.php';
    return hash_hmac('sha256', "aparelho.$tipo.$id", $hash . '|' . $c['url'] . '|' . $c['senha']);
}
function aparelhoConhecido(string $tipo, int $id, string $hash): bool
{
    return $hash !== '' && hash_equals(marcaAparelho($tipo, $id, $hash), (string) ($_COOKIE['risk_aparelho'] ?? ''));
}

function entrar(string $tipo, int $id, string $hash): void
{
    $dados = "$tipo.$id." . (time() + 12 * 3600); // vale por 12 horas
    setcookie(COOKIE_LOGIN, $dados . '.' . assinar($dados, $hash), opcoesCookie());
    setcookie('risk_aparelho', marcaAparelho($tipo, $id, $hash), opcoesCookie(time() + 90 * 86400));
}

function sair(): void
{
    if ($eu = usuarioLogado()) {
        [$tipo, $id] = explode('.', $_COOKIE[COOKIE_LOGIN]);
        if (!executar('UPDATE sessoes SET versao = versao + 1 WHERE conta = ?', ["$tipo.$id"])) executar('INSERT INTO sessoes (conta, versao) VALUES (?, 1)', ["$tipo.$id"]);
    }
    setcookie(COOKIE_LOGIN, '', opcoesCookie(1));
}

function empresaAdmin(): ?array
{
    return um('SELECT id_empresa, nome_fantasia, cnpj, senha_hash FROM empresa ORDER BY id_empresa LIMIT 1');
}

function usuarioLogado(): ?array
{
    $partes = explode('.', (string) ($_COOKIE[COOKIE_LOGIN] ?? ''));
    if (count($partes) !== 4 || !preg_match('/^\d{1,9}$/', $partes[1]) || !preg_match('/^\d{1,10}$/', $partes[2])) return null;
    if (!in_array($partes[0], ['a', 'f'], true) || (int) $partes[2] < time()) return null;
    [$tipo, $id, $expira, $assinatura] = $partes;
    if ($tipo === 'a') {
        $u = empresaAdmin();
        if (!$u || (int) $u['id_empresa'] !== (int) $id) return null;
        $eu = ['admin' => true, 'id_funcionario' => null, 'nome' => $u['nome_fantasia'] . ' (administrador)'];
    } else {
        $u = um('SELECT id_funcionario, nome, senha_hash FROM funcionarios WHERE id_funcionario = ?', [(int) $id]);
        if (!$u) return null;
        $eu = ['admin' => false, 'id_funcionario' => (int) $u['id_funcionario'], 'nome' => $u['nome']];
    }
    if (!$u['senha_hash']) return null;
    return hash_equals(assinar("$tipo.$id.$expira", $u['senha_hash']), $assinatura) ? $eu : null;
}
