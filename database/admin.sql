-- Rode UMA vez, depois do login.sql, se o banco já existia
USE banco_risk;
ALTER TABLE empresa ADD COLUMN senha_hash VARCHAR(255);
ALTER TABLE clientes MODIFY id_funcionario INT NULL;
