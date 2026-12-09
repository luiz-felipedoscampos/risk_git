-- RISK | Rode UMA vez no MySQL Workbench se o banco_risk já existe: forma de pagamento e desconto na venda
USE banco_risk;
ALTER TABLE venda
    ADD forma_pagamento VARCHAR(20) NULL,
    ADD desconto DECIMAL(10,2) NOT NULL DEFAULT 0;
