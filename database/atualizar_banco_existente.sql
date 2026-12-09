-- Use SOMENTE se você já rodou o seu banco_risk.sql original (não rode junto com o banco_risk.sql novo).
-- Se alguma tabela já tiver dados sem correspondência, o MySQL vai recusar a chave estrangeira.
USE banco_risk;

CREATE TABLE empresa (
    id_empresa INT AUTO_INCREMENT PRIMARY KEY,
    razao_social VARCHAR(100) NOT NULL,
    nome_fantasia VARCHAR(50) NOT NULL,
    cnpj VARCHAR(14) NOT NULL,
    inscricao_estadual VARCHAR(20),
    telefone VARCHAR(11),
    email VARCHAR(100),
    endereco VARCHAR(250)
) ENGINE=InnoDB;

INSERT INTO empresa (razao_social, nome_fantasia, cnpj, inscricao_estadual, telefone, email, endereco)
VALUES ('RISK Informatica LTDA (exemplo)', 'RISK', '11222333000181', 'ISENTO', '31900000000', 'contato@risk.example', 'Rua Exemplo, 100 - Centro - Betim/MG');

ALTER TABLE funcionarios ADD rg VARCHAR(14) NOT NULL DEFAULT '' AFTER CPF, ADD UNIQUE (CPF);
ALTER TABLE clientes ADD rg VARCHAR(14) AFTER cpf_cnpj, ADD UNIQUE (cpf_cnpj),
  ADD CONSTRAINT fk_cliente_funcionario FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id_funcionario);
ALTER TABLE fornecedores ADD rg VARCHAR(14) AFTER cpf_cnpj, ADD UNIQUE (cpf_cnpj);
ALTER TABLE produtos ADD CONSTRAINT fk_produto_fornecedor FOREIGN KEY (id_fornecedor) REFERENCES fornecedores(id_fornecedores);
ALTER TABLE venda
  ADD CONSTRAINT fk_venda_funcionario FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id_funcionario),
  ADD CONSTRAINT fk_venda_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente);
ALTER TABLE itens
  ADD CONSTRAINT fk_item_produto FOREIGN KEY (id_produto) REFERENCES produtos(id_produto),
  ADD CONSTRAINT fk_item_venda FOREIGN KEY (id_venda) REFERENCES venda(id_venda) ON DELETE CASCADE;
