-- Rode UMA vez se o seu banco_risk já existia (MySQL 8.0.16 ou mais novo)
USE banco_risk;

CREATE TABLE IF NOT EXISTS tentativas_login (
    conta CHAR(64) NOT NULL,
    ip CHAR(64) NOT NULL,
    momento INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sessoes (
    conta VARCHAR(20) PRIMARY KEY,
    versao INT NOT NULL
) ENGINE=InnoDB;

-- colunas maiores para guardar CPF/CNPJ e RG criptografados
ALTER TABLE funcionarios MODIFY CPF VARCHAR(80) NOT NULL, MODIFY rg VARCHAR(80) NOT NULL;
ALTER TABLE clientes MODIFY cpf_cnpj VARCHAR(80) NOT NULL, MODIFY rg VARCHAR(80) NULL;
ALTER TABLE fornecedores MODIFY cpf_cnpj VARCHAR(80) NOT NULL, MODIFY rg VARCHAR(80) NULL;

-- o próprio banco recusa estoque negativo, preço zerado e quantidades inválidas
ALTER TABLE produtos ADD CONSTRAINT ck_produto CHECK (quantidade >= 0 AND valor > 0);
ALTER TABLE venda ADD CONSTRAINT ck_venda CHECK (valor_total >= 0 AND desconto >= 0);
ALTER TABLE itens ADD CONSTRAINT ck_item CHECK (quantidade > 0 AND valor_unitario >= 0);
ALTER TABLE itens_orcamento ADD CONSTRAINT ck_itemorc CHECK (quantidade > 0 AND valor_unitario >= 0);

-- Recomendado: o sistema não usar o usuário root.
-- Troque TROQUE_ESTA_SENHA, rode as duas linhas e coloque o mesmo usuário e senha no config.local.php (veja config.local.exemplo.php)
-- CREATE USER 'risk_app'@'localhost' IDENTIFIED BY 'TROQUE_ESTA_SENHA';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON banco_risk.* TO 'risk_app'@'localhost';
