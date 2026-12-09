-- Esqueceu a senha do administrador? Só quem tem acesso ao banco consegue rodar isto.
-- Depois de rodar, abra o sistema IMEDIATAMENTE: a tela "Cadastrar empresa" volta a aparecer.
USE banco_risk; -- (no banco online/Neon, apague esta linha)
UPDATE empresa SET senha_hash = NULL WHERE id_empresa > 0;
