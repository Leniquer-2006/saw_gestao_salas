-- PASSO 1 - Utilizador da aplicação com privilégios mínimos.
-- ATENÇÃO: troque ESCOLHA_UMA_PASSWORD por uma password SUA (só letras e números,
-- sem aspas nem barras). Se deixar o texto de exemplo, essa passa a ser a password.
-- Executar como root no phpMyAdmin (separador SQL). Nunca escrever a password no chat nem no relatório.

CREATE USER IF NOT EXISTS 'salas_app'@'localhost' IDENTIFIED BY 'ESCOLHA_UMA_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON gestao_salas.* TO 'salas_app'@'localhost';
FLUSH PRIVILEGES;

-- Confirmar:
-- SHOW GRANTS FOR 'salas_app'@'localhost';
