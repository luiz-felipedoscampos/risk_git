-- RISK | Banco completo para MySQL Workbench (instalação do zero)
CREATE DATABASE IF NOT EXISTS banco_risk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE banco_risk;

CREATE TABLE empresa (
    id_empresa INT AUTO_INCREMENT PRIMARY KEY,
    razao_social VARCHAR(100) NOT NULL,
    nome_fantasia VARCHAR(50) NOT NULL,
    cnpj VARCHAR(14) NOT NULL,
    inscricao_estadual VARCHAR(20),
    telefone VARCHAR(11),
    email VARCHAR(100),
    endereco VARCHAR(250),
    senha_hash VARCHAR(255)
) ENGINE=InnoDB;

CREATE TABLE funcionarios (
    id_funcionario INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    CPF VARCHAR(80) NOT NULL UNIQUE,
    rg VARCHAR(80) NOT NULL,
    contato VARCHAR(11),
    endereco VARCHAR(250),
    data_nascimento DATE NOT NULL,
    senha_hash VARCHAR(255)
) ENGINE=InnoDB;

CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NULL, -- vazio = cadastrado pelo administrador
    nome VARCHAR(50) NOT NULL,
    cpf_cnpj VARCHAR(80) NOT NULL UNIQUE,
    rg VARCHAR(80),
    telefone VARCHAR(11),
    endereco VARCHAR(250),
    CONSTRAINT fk_cliente_funcionario FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id_funcionario)
) ENGINE=InnoDB;

CREATE TABLE fornecedores (
    id_fornecedores INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    endereco VARCHAR(250),
    telefone VARCHAR(11),
    cpf_cnpj VARCHAR(80) NOT NULL UNIQUE,
    rg VARCHAR(80),
    responsavel VARCHAR(50)
) ENGINE=InnoDB;

CREATE TABLE produtos (
    id_produto INT AUTO_INCREMENT PRIMARY KEY,
    id_fornecedor INT NOT NULL,
    quantidade INT NOT NULL,
    produto VARCHAR(250) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    CONSTRAINT ck_produto CHECK (quantidade >= 0 AND valor > 0),
    CONSTRAINT fk_produto_fornecedor FOREIGN KEY (id_fornecedor) REFERENCES fornecedores(id_fornecedores)
) ENGINE=InnoDB;

CREATE TABLE venda (
    id_venda INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NULL, -- vazio = venda do administrador
    id_cliente INT NOT NULL,
    data_venda DATE NOT NULL,
    valor_total DECIMAL(10,2) NOT NULL, -- já com o desconto
    forma_pagamento VARCHAR(20) NULL,
    desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
    CONSTRAINT ck_venda CHECK (valor_total >= 0 AND desconto >= 0),
    CONSTRAINT fk_venda_funcionario FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id_funcionario),
    CONSTRAINT fk_venda_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente)
) ENGINE=InnoDB;

CREATE TABLE itens (
    id_item INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    id_venda INT NOT NULL,
    quantidade INT NOT NULL,
    valor_unitario DECIMAL(10,2) NOT NULL,
    CONSTRAINT ck_item CHECK (quantidade > 0 AND valor_unitario >= 0),
    CONSTRAINT fk_item_produto FOREIGN KEY (id_produto) REFERENCES produtos(id_produto),
    CONSTRAINT fk_item_venda FOREIGN KEY (id_venda) REFERENCES venda(id_venda) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Orçamentos: preço combinado com o cliente, sem baixar o estoque
CREATE TABLE orcamento (
    id_orcamento INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NULL, -- vazio = feito pelo administrador
    id_cliente INT NOT NULL,
    data_orcamento DATE NOT NULL,
    validade DATE NOT NULL,
    valor_total DECIMAL(10,2) NOT NULL,
    id_venda INT NULL, -- preenchido quando o orçamento vira venda
    CONSTRAINT fk_orc_funcionario FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id_funcionario),
    CONSTRAINT fk_orc_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente),
    CONSTRAINT fk_orc_venda FOREIGN KEY (id_venda) REFERENCES venda(id_venda) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE itens_orcamento (
    id_item_orcamento INT AUTO_INCREMENT PRIMARY KEY,
    id_orcamento INT NOT NULL,
    id_produto INT NOT NULL,
    quantidade INT NOT NULL,
    valor_unitario DECIMAL(10,2) NOT NULL,
    CONSTRAINT ck_itemorc CHECK (quantidade > 0 AND valor_unitario >= 0),
    CONSTRAINT fk_itemorc_orcamento FOREIGN KEY (id_orcamento) REFERENCES orcamento(id_orcamento) ON DELETE CASCADE,
    CONSTRAINT fk_itemorc_produto FOREIGN KEY (id_produto) REFERENCES produtos(id_produto)
) ENGINE=InnoDB;

-- Segurança: tentativas de senha dos últimos 15 minutos (guarda só códigos, nunca a senha)
CREATE TABLE tentativas_login (
    conta CHAR(64) NOT NULL,
    ip CHAR(64) NOT NULL,
    momento INT NOT NULL
) ENGINE=InnoDB;

-- Seguranca: cada "Sair" invalida os acessos anteriores
CREATE TABLE sessoes (
    conta VARCHAR(20) PRIMARY KEY,
    versao INT NOT NULL
) ENGINE=InnoDB;

-- Dados da loja (troque pelos reais na tela "Empresa")
INSERT INTO empresa (razao_social, nome_fantasia, cnpj, inscricao_estadual, telefone, email, endereco)
VALUES ('RISK Informatica LTDA (exemplo)', 'RISK', '11222333000181', 'ISENTO', '31900000000', 'contato@risk.example', 'Rua Exemplo, 100 - Centro - Betim/MG');
