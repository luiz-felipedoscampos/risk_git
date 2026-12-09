-- Rode UMA vez se o seu banco já existia antes do login
USE banco_risk;
ALTER TABLE funcionarios ADD COLUMN senha_hash VARCHAR(255);
