<?php
// Entrada com e-mail RISK ou RA (administrador ou colaborador). No primeiro acesso cadastra a empresa (PJ) como administrador.
$emp = empresaAdmin();
$primeiro = !$emp || !$emp['senha_hash'];
$cadastro = $primeiro; // "Cadastrar empresa" só existe enquanto não há administrador
$tipo = $cadastro || ($_GET['tipo'] ?? 'admin') !== 'colaborador' ? 'admin' : 'colaborador';
$admin = $tipo === 'admin';
$demo = (require __DIR__ . '/../config.php')['driver'] === 'sqlite';
$erro = '';
$v = fn(string $k) => trim((string) ($_POST[$k] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $doc = limparDoc($v('documento'));
    $senha = (string) ($_POST['senha'] ?? '');
    if ($cadastro) {
        [$razao, $fantasia, $ie, $email, $endereco] = array_map($v, ['razao_social', 'nome_fantasia', 'inscricao_estadual', 'email', 'endereco']);
        $fone = preg_replace('/\D/', '', $v('telefone'));
        if (!validarCNPJ($doc)) $erro = 'CNPJ inválido.';
        elseif ($razao === '' || mb_strlen($razao) > 100) $erro = 'Preencha a razão social (até 100 caracteres).';
        elseif ($fantasia === '' || mb_strlen($fantasia) > 50) $erro = 'Preencha o nome fantasia (até 50 caracteres).';
        elseif (mb_strlen($ie) > 20) $erro = 'A inscrição estadual tem no máximo 20 caracteres.';
        elseif (strlen($fone) < 10 || strlen($fone) > 11) $erro = 'Informe o telefone com DDD.';
        elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) $erro = 'E-mail inválido.';
        elseif ($endereco === '' || mb_strlen($endereco) > 250) $erro = 'Preencha o endereço completo (até 250 caracteres).';
        elseif (senhaFraca($senha)) $erro = senhaFraca($senha);
        elseif ($senha !== (string) ($_POST['confirmar'] ?? '')) $erro = 'As senhas não são iguais.';
        else {
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $dados = [$razao, $fantasia, $doc, $ie, $fone, $email, $endereco, $hash];
            // o filtro do senha_hash impede sobrescrever um administrador já criado
            if ($emp) executar("UPDATE empresa SET razao_social = ?, nome_fantasia = ?, cnpj = ?, inscricao_estadual = ?, telefone = ?, email = ?, endereco = ?, senha_hash = ? WHERE id_empresa = ? AND (senha_hash IS NULL OR senha_hash = '')", [...$dados, $emp['id_empresa']]);
            else executar('INSERT INTO empresa (razao_social, nome_fantasia, cnpj, inscricao_estadual, telefone, email, endereco, senha_hash) VALUES (?,?,?,?,?,?,?,?)', $dados);
            ir('login', ['criado' => 1]);
        }
    } else {
        $id = idDoLogin($v('login'));
        $conta = $tipo . ':' . ($id ?? mb_strtolower($v('login')));
        $u = $id === null ? null : ($admin ? ($id === 0 ? $emp : null)
                    : um('SELECT id_funcionario, senha_hash FROM funcionarios WHERE id_funcionario = ?', [$id]));
        $liberado = podeTentar($conta, $id !== null && aparelhoConhecido($admin ? 'a' : 'f', $admin ? (int) ($emp['id_empresa'] ?? 0) : $id, (string) ($u['senha_hash'] ?? '')));
        if ($liberado && $u && $u['senha_hash'] && password_verify($senha, $u['senha_hash'])) {
            limparTentativas($conta);
            entrar($admin ? 'a' : 'f', (int) $u[$admin ? 'id_empresa' : 'id_funcionario'], $u['senha_hash']);
            // sem nenhum colaborador ainda: o administrador começa cadastrando a equipe
            ir($admin && !um('SELECT 1 x FROM funcionarios LIMIT 1') ? 'funcionarios' : 'dashboard');
        }
        sleep(1);
        $erro = $liberado ? 'E-mail/RA ou senha incorretos.' : 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
    }
}
$exemplo = null;
$original = $emp && $emp['senha_hash'] && password_verify('admin123', $emp['senha_hash']); // ainda é o admin de exemplo
if ($demo && !$primeiro && (!$admin || $original)) {
    $nome = (string) (um('SELECT nome FROM funcionarios WHERE id_funcionario = 1')['nome'] ?? '');
    $exemplo = $admin ? ['Administrador de exemplo', EMAIL_ADMIN . ' ou ' . raUsuario(0), 'admin123']
                      : ['Colaborador de exemplo', emailRisk($nome, 1) . ' ou ' . raUsuario(1), 'risk123'];
}
$titulo = $cadastro ? 'Cadastrar empresa' : 'Entrar na loja';
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $cadastro ? 'Cadastrar empresa' : 'Entrar' ?> · RISK</title>
    <link rel="icon" type="image/svg+xml" href="assets/logo/risk-simbolo.svg?v=2">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="assets/login.css?v=9">
    <script nonce="<?= nonce() ?>">try{document.documentElement.dataset.tema=localStorage.getItem('tema')||'claro'}catch(e){}</script>
</head>
<body>
<aside>
    <div class="marca"><img src="assets/logo/risk-simbolo.svg?v=2" alt="" width="34" height="34">RISK</div>
    <div class="palco">
        <div class="relogio" aria-hidden="true"><b id="hora">--:--:--</b><span id="data"></span></div>
        <svg id="risco" viewBox="44 140 430 250" aria-hidden="true">
            <defs>
                <linearGradient id="tinta" x1="0" y1="1" x2="1" y2="0"><stop class="c1" stop-opacity=".12"/><stop offset=".55" class="c2" stop-opacity=".85"/><stop offset="1" class="c3"/></linearGradient>
            </defs>
            <path fill="url(#tinta)" d="M52 380C150 318 238 292 316 270C372 254 424 218 466 148C456 230 410 288 334 312C244 340 154 354 52 380Z"/>
        </svg>
    </div>
    <p class="rodape">Sistema de vendas para lojas de informática</p>
</aside>
<main>
    <div class="topo"><button type="button" id="tema" aria-label="Alternar modo claro e escuro" title="Claro / escuro"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button></div>
    <div class="area">
    <form method="post" action="<?= e(url('login', ['tipo' => $tipo] + ($cadastro ? ['cadastrar' => 1] : []))) ?>"<?= $cadastro ? ' class="cadastro"' : '' ?>>
        <?= campoCsrf() ?>
        <header>
            <h1><?= $titulo ?></h1>
            <p><?= $cadastro ? 'Cadastre a empresa (pessoa jurídica) para criar o acesso de administrador.' : ($admin ? 'Entre com o e-mail RISK ou o RA de administrador.' : 'Entre com o seu e-mail RISK ou o seu RA.') ?></p>
        </header>
        <?php if (!$cadastro): ?>
        <nav>
            <a href="<?= e(url('login', ['tipo' => 'admin'])) ?>" class="<?= $admin ? 'ativo' : '' ?>">Administrador</a>
            <a href="<?= e(url('login', ['tipo' => 'colaborador'])) ?>" class="<?= $admin ? '' : 'ativo' ?>">Colaborador</a>
        </nav>
        <?php endif ?>
        <?php if (isset($_GET['criado']) && !$erro): ?><div class="certo">Empresa cadastrada. Seu e-mail RISK é <b><?= EMAIL_ADMIN ?></b> e seu RA é <b><?= raUsuario(0) ?></b>. Entre com a senha que você criou.</div><?php endif ?>
        <?php if ($erro): ?><div class="erro" role="alert"><?= e($erro) ?></div><?php endif ?>
        <?php if ($cadastro): ?>
        <label class="largo">CNPJ<input name="documento" data-mascara="cnpj" required autofocus placeholder="00.000.000/0000-00" value="<?= e($v('documento')) ?>"></label>
        <?php else: ?>
        <label>E-mail RISK ou RA<input name="login" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus placeholder="<?= $admin ? EMAIL_ADMIN . ' ou ' . raUsuario(0) : 'nome.0001@risk.com.br ou RA0001' ?>" value="<?= e($v('login') ?: (isset($_GET['criado']) ? EMAIL_ADMIN : '')) ?>"></label>
        <?php endif ?>
        <?php if ($cadastro): ?>
        <label class="largo">Razão social<input name="razao_social" maxlength="100" required value="<?= e($v('razao_social')) ?>"></label>
        <label>Nome fantasia<input name="nome_fantasia" maxlength="50" required value="<?= e($v('nome_fantasia')) ?>"></label>
        <label>Inscrição estadual<input name="inscricao_estadual" maxlength="20" placeholder="ou ISENTO" value="<?= e($v('inscricao_estadual')) ?>"></label>
        <label>Telefone<input type="tel" name="telefone" maxlength="15" required placeholder="(00) 00000-0000" value="<?= e($v('telefone')) ?>"></label>
        <label>E-mail<input type="email" name="email" maxlength="100" value="<?= e($v('email')) ?>"></label>
        <label class="largo">Endereço completo<input name="endereco" maxlength="250" required value="<?= e($v('endereco')) ?>"></label>
        <?php endif ?>
        <label><?= $cadastro ? 'Nova senha' : 'Senha' ?><span class="com-olho"><input type="password" name="senha" autocomplete="<?= $cadastro ? 'new-password' : 'current-password' ?>" placeholder="<?= $cadastro ? 'Mínimo 8, com letras e números' : 'Sua senha' ?>" required><button type="button" class="olho" aria-label="Mostrar senha" aria-pressed="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></span></label>
        <?php if ($cadastro): ?><label>Repita a senha<input type="password" name="confirmar" autocomplete="new-password" required></label><?php endif ?>
        <button class="enviar"><?= $cadastro ? 'Cadastrar empresa' : 'Entrar' ?></button>
        <?php if ($exemplo): ?><small><b><?= e($exemplo[0]) ?></b><br><?= e($exemplo[1]) ?>, senha <?= e($exemplo[2]) ?></small><?php endif ?>
    </form>
    </div>
</main>
<script src="assets/login.js?v=5"></script>
<?php if ($cadastro): ?><script src="assets/cnpj.js?v=2"></script><script src="assets/cep.js?v=1"></script><?php endif ?>
</body>
</html>
