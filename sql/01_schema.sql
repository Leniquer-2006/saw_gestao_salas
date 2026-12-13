-- PASSO 1 - Modelo da base de dados (Trabalho SAW: Gestão de Salas)
-- Executar como root no phpMyAdmin: separador SQL, SEM escolher nenhuma base antes.

CREATE DATABASE IF NOT EXISTS gestao_salas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestao_salas;

CREATE TABLE IF NOT EXISTS utilizadores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  papel ENUM('utente','admin') NOT NULL DEFAULT 'utente',
  foto VARCHAR(255) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS salas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL UNIQUE,
  capacidade SMALLINT UNSIGNED NOT NULL,
  localizacao VARCHAR(100) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  estado ENUM('disponivel','indisponivel','brevemente') NOT NULL DEFAULT 'disponivel'
) ENGINE=InnoDB;

-- Reservas em blocos fixos de 1 hora. A restrição UNIQUE impede reservas duplicadas,
-- mesmo que dois pedidos cheguem ao mesmo tempo (race condition).
CREATE TABLE IF NOT EXISTS requisicoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT UNSIGNED NOT NULL,
  sala_id INT UNSIGNED NOT NULL,
  data DATE NOT NULL,
  hora_inicio TIME NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sala_horario (sala_id, data, hora_inicio),
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
  FOREIGN KEY (sala_id) REFERENCES salas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tokens_recuperacao (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  usado TINYINT(1) NOT NULL DEFAULT 0,
  INDEX (token_hash),
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tokens_remember (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT UNSIGNED NOT NULL,
  selector CHAR(24) NOT NULL UNIQUE,
  validator_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Sem chave estrangeira de propósito: tem de registar também eventos de quem não existe
-- (ex.: login falhado com um email inexistente) e sobreviver ao apagar de utilizadores.
CREATE TABLE IF NOT EXISTS logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  evento VARCHAR(50) NOT NULL,
  utilizador_id INT UNSIGNED NULL,
  identificador VARCHAR(100) NULL,
  ip VARCHAR(45) NOT NULL,
  detalhe VARCHAR(255) NOT NULL DEFAULT '',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (evento, ip, criado_em)
) ENGINE=InnoDB;


ALTER TABLE utilizadores ADD COLUMN dois_fatores TINYINT(1) NOT NULL DEFAULT 0 AFTER ativo;

CREATE TABLE codigos_2fa (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT UNSIGNED NOT NULL,
  codigo_hash CHAR(64) NOT NULL,
  tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
  usado TINYINT(1) NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_em DATETIME NOT NULL,
  INDEX (utilizador_id, usado),
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE comentarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requisicao_id INT UNSIGNED NOT NULL,
  utilizador_id INT UNSIGNED NOT NULL,
  sala_id INT UNSIGNED NOT NULL,
  tipo ENUM('avaliacao','avaria','sugestao') NOT NULL,
  nota TINYINT UNSIGNED NULL,
  texto VARCHAR(1000) NOT NULL,
  estado ENUM('aberto','em_analise','resolvido') NOT NULL DEFAULT 'aberto',
  resposta_admin VARCHAR(1000) NULL,
  respondido_por INT UNSIGNED NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  UNIQUE KEY uq_comentario_requisicao (requisicao_id),
  INDEX (estado, criado_em),
  INDEX (sala_id),
  FOREIGN KEY (requisicao_id) REFERENCES requisicoes(id) ON DELETE CASCADE,
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
  FOREIGN KEY (sala_id) REFERENCES salas(id) ON DELETE CASCADE,
  FOREIGN KEY (respondido_por) REFERENCES utilizadores(id) ON DELETE SET NULL
) ENGINE=InnoDB;