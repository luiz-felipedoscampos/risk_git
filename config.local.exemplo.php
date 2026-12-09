<?php
// Copie este arquivo com o nome config.local.php e preencha. Não envie o config.local.php para ninguém.
return [
    // depois de rodar database/seguranca.sql (parte do usuário limitado):
    'usuario' => 'risk_app',
    'senha'   => 'A_SENHA_QUE_VOCE_ESCOLHEU',
    // chave que criptografa CPF e RG: 32 caracteres ou mais, aleatórios. Guarde uma cópia: sem ela os documentos se perdem.
    'chave'   => '',
];
