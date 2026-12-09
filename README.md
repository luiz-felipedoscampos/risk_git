# RISK - Sistema de vendas (PHP + HTML + MySQL)

## Rodar no VS Code
1. Instale o XAMPP (ou PHP 8) e o MySQL.
2. No MySQL Workbench:
   - banco novo: execute `database/banco_risk.sql`;
   - banco que já existe: execute uma vez os que ainda faltam, nesta ordem: `database/admin_vende.sql`, `database/pagamento.sql`, `database/seguranca.sql`.
3. Em `config.php`, coloque a senha do seu MySQL.
4. No terminal, dentro da pasta: `php -S localhost:8000` e abra http://localhost:8000
5. No primeiro acesso, cadastre a empresa (CNPJ e senha). Depois: Usuários, Fornecedores, Produtos, Clientes e Nova venda.

## Segurança extra (recomendado)
1. Rode as linhas comentadas no fim de `database/seguranca.sql` para criar o usuário limitado `risk_app` (escolha uma senha).
2. Copie `config.local.exemplo.php` para `config.local.php` e preencha usuário, senha e uma `chave` aleatória de 32 caracteres ou mais.
3. Com a chave, CPF e RG passam a ser gravados criptografados (o que já existe é convertido no próximo login).
   **Guarde uma cópia da chave: sem ela, ou trocando a chave, os documentos não podem ser recuperados.**
   Na Vercel, a chave é a variável de ambiente `CHAVE_DADOS` (depois de criar, publique de novo).

Esqueceu a senha do administrador: `database/recuperar_admin.sql`.

## Quem pode o quê
| | Administrador | Colaborador |
|---|---|---|
| Vender e fazer orçamento | sim | só no próprio nome, desconto até 10% |
| Clientes | tudo | cadastra e edita |
| Produtos e fornecedores | tudo | só consulta |
| Relatórios, usuários, empresa, importação (inclusive de vendas), cancelar venda | sim | não |

## Banco de dados
Diagrama em `database/diagrama_banco.png`. `itens` resolve a relação N:N entre venda e produtos.
As tabelas `sessoes` e `tentativas_login` são de segurança.

## Requisitos do trabalho
| Requisito | Onde |
|---|---|
| Cadastros | pages/clientes, produtos, fornecedores, funcionarios |
| Venda com vendedor, cliente e vários produtos | pages/nova_venda.php |
| Baixa de estoque (transação) | pages/nova_venda.php |
| Alerta abaixo de 6 itens | includes/funcoes.php (ESTOQUE_MINIMO) |
| Relatório diário, mensal e anual | pages/relatorios.php |
| Dashboard, última venda, ranking, mais vendido | pages/dashboard.php |
| CPF/CNPJ/RG | validação em includes/ |
| Impressão da venda | pages/comprovante.php |

## Link na Vercel
`api/index.php` e `vercel.json` publicam o sistema. Com um banco Postgres (Neon) ligado, os dados ficam salvos; sem ele, o link mostra uma demonstração com dados fictícios (`database/demo.php`).
