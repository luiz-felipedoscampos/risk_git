-- RISK | Rode UMA vez no MySQL Workbench se o banco_risk já existe (cria só as tabelas de orçamento)
USE banco_risk;

-- Orçamentos: preço combinado com o cliente, sem baixar o estoque
CREATE TABLE orcamento (
    id_orcamento INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NOT NULL,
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
    CONSTRAINT fk_itemorc_orcamento FOREIGN KEY (id_orcamento) REFERENCES orcamento(id_orcamento) ON DELETE CASCADE,
    CONSTRAINT fk_itemorc_produto FOREIGN KEY (id_produto) REFERENCES produtos(id_produto)
) ENGINE=InnoDB;
