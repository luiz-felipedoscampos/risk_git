<?php
// CPF e RG gravados criptografados (AES-256). Liga sozinho quando existe uma chave com 32 caracteres ou mais
// (variável CHAVE_DADOS na Vercel, ou 'chave' no config.local.php). PERDEU A CHAVE = PERDEU OS DOCUMENTOS.
const COLUNAS_PROTEGIDAS = ['funcionarios' => ['id_funcionario', ['CPF', 'rg']], 'clientes' => ['id_cliente', ['cpf_cnpj', 'rg']], 'fornecedores' => ['id_fornecedores', ['cpf_cnpj', 'rg']]];

function chaveDados(): string
{
    static $chave = null;
    return $chave ??= (string) ((require __DIR__ . '/../config.php')['chave'] ?? '');
}

// só liga se as colunas já aceitam o texto criptografado (senão o banco cortaria o documento)
function criptoAtiva(): bool
{
    static $ativa = null;
    if ($ativa !== null) return $ativa;
    if (strlen(chaveDados()) < 32) return $ativa = false;
    $driver = db()->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') return $ativa = true;
    $schema = $driver === 'pgsql' ? 'current_schema()' : 'DATABASE()';
    $curtas = (int) db()->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = $schema
        AND table_name IN ('funcionarios','clientes','fornecedores') AND LOWER(column_name) IN ('cpf','cpf_cnpj','rg') AND character_maximum_length < 80")->fetchColumn();
    return $ativa = $curtas === 0;
}

function cifrar(?string $v): ?string
{
    if ($v === null || $v === '' || str_starts_with($v, 'c1:') || !criptoAtiva()) return $v;
    // o mesmo documento gera sempre o mesmo código: o banco continua recusando CPF repetido
    $iv = substr(hash_hmac('sha256', $v, hash_hmac('sha256', 'marca', chaveDados(), true), true), 0, 16);
    return 'c1:' . bin2hex($iv . openssl_encrypt($v, 'aes-256-ctr', hash_hmac('sha256', 'cifra', chaveDados(), true), OPENSSL_RAW_DATA, $iv));
}

function decifrar(string $v): string
{
    if (!preg_match('/^c1:((?:[0-9a-f]{2}){17,})$/', $v, $m)) return $v;
    if (strlen(chaveDados()) < 32) return '(protegido)';
    $bin = hex2bin($m[1]);
    $iv = substr($bin, 0, 16);
    $texto = (string) openssl_decrypt(substr($bin, 16), 'aes-256-ctr', hash_hmac('sha256', 'cifra', chaveDados(), true), OPENSSL_RAW_DATA, $iv);
    $certo = substr(hash_hmac('sha256', $texto, hash_hmac('sha256', 'marca', chaveDados(), true), true), 0, 16);
    return hash_equals($certo, $iv) ? $texto : '(protegido)';
}

// criptografa o que ainda está em texto puro
function protegerDocumentos(): void
{
    if (!criptoAtiva()) return;
    foreach (COLUNAS_PROTEGIDAS as $tabela => [$id, $colunas]) {
        foreach ($colunas as $col) {
            $s = db()->query("SELECT $id AS id, $col AS v FROM $tabela WHERE $col IS NOT NULL AND $col <> '' AND $col NOT LIKE 'c1:%'");
            foreach ($s->fetchAll() as $l) executar("UPDATE $tabela SET $col = ? WHERE $id = ? AND $col = ?", [cifrar($l['v']), $l['id'], $l['v']]);
        }
    }
}
