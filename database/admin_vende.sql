-- RISK | Rode UMA vez no MySQL Workbench se o banco_risk já existe: libera o administrador para vender
USE banco_risk;
ALTER TABLE venda MODIFY id_funcionario INT NULL;     -- vazio = venda do administrador
ALTER TABLE orcamento MODIFY id_funcionario INT NULL; -- vazio = feito pelo administrador
