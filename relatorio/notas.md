# Caderno de bordo – Membro A

Formato de cada decisão: **O quê / Porquê / Como testei / Evidência**.
Guardar as capturas de ecrã em `relatorio\capturas\` (esta pasta fica fora de `public`).

---

## 1. Estrutura de pastas
- **O quê:** `config`, `includes` e `logs` fora da raiz web; `public` (com `admin`, `user`, `uploads`, `erros`) é a única pasta servida pelo Apache (DocumentRoot).
- **Porquê:** a configuração (com credenciais), o código partilhado e os logs não podem ser descarregados pelo browser. Mesmo que o PHP deixasse de funcionar e o Apache mostrasse o código como texto, só o conteúdo de `public` ficaria exposto.
- **Como testei:** `https://salas/config/config.php` devolve 404.
- **Evidência:** `tree C:\salas /F`; captura do 404.
- [ ] Evidência recolhida

## 2. Modelo da base de dados
- **O quê:** 6 tabelas (`utilizadores`, `salas`, `requisicoes`, `tokens_recuperacao`, `tokens_remember`, `logs`), `ENGINE=InnoDB`, chaves estrangeiras com `ON DELETE CASCADE`.
- **Porquê:** InnoDB suporta chaves estrangeiras e transações. O CASCADE evita requisições órfãs. A tabela `logs` não tem chave estrangeira de propósito: regista também eventos de utilizadores inexistentes e sobrevive ao apagar de utilizadores. A coluna `ativo` permite bloquear contas sem as apagar. O `papel` só aceita `utente` ou `admin` e nunca vem do formulário de registo.
- **Evidência:** phpMyAdmin → `gestao_salas` → Mais → Designer (captura do diagrama).
- [ ] Evidência recolhida

## 3. Reservas em blocos de 1 hora + UNIQUE
- **O quê:** `UNIQUE (sala_id, data, hora_inicio)` em `requisicoes`.
- **Porquê:** evita reservas duplicadas simultâneas (race condition). Se dois utentes pedirem a mesma sala e hora ao mesmo tempo, ambos podem ver "livre", mas só o primeiro INSERT é aceite; o segundo falha com o erro 1062, que a aplicação transforma em "sala já ocupada". A garantia está na base de dados e não só no PHP.
- **Para a defesa:** a alternativa (intervalos livres) exigiria uma transação com `SELECT ... FOR UPDATE` para detetar sobreposições. Escolhemos blocos fixos por serem mais simples de provar e proteger.
- **Como testei:** inserir à mão duas linhas iguais em `requisicoes`; a segunda dá `#1062 Duplicate entry`.
- [ ] Evidência recolhida

## 4. Utilizador `salas_app` com privilégios mínimos
- **O quê:** conta com `SELECT, INSERT, UPDATE, DELETE` apenas sobre `gestao_salas`.
- **Porquê:** limita o estrago de uma eventual injeção de SQL: não pode fazer `DROP TABLE`, ler outras bases nem criar utilizadores. As tabelas criam-se com o `root`, usado só na instalação.
- **Cuidado:** a password nunca entra no relatório nem no ZIP.
- **Evidência:** resultado de `SHOW GRANTS FOR 'salas_app'@'localhost';`
- [ ] Evidência recolhida

## 5. Configuração central
- **O quê:** `config/config.php` com BD, tempos de sessão, limites de login, validade dos tokens, horário das reservas e limites de upload; lida com `cfg('grupo.chave')`.
- **Porquê:** um só sítio para parametrizar o sistema (requisito do enunciado), fora de `public`, e fora do Git (`.gitignore`).
- [ ] Evidência recolhida

## 6. Ligação PDO
- **O quê:** `ERRMODE_EXCEPTION` e `EMULATE_PREPARES = false`; falha de ligação gera nova exceção sem a original.
- **Porquê:** as consultas são mesmo preparadas (dados separados do SQL), o que defende contra SQL Injection; os erros não passam em silêncio; a password não pode aparecer num log.
- **Como testei:** password errada no `config.php` → página 500; o log mostra `Access denied` sem a password.
- [ ] Evidência recolhida

## 7. Tratamento de erros
- **O quê:** `display_errors` desligado; erros registados em `logs/erros.log` com uma referência; avisos do PHP convertidos em exceções; erros fatais apanhados no `shutdown`; páginas 403/404/500 personalizadas.
- **Porquê:** os erros no ecrã revelam caminhos, nomes de utilizadores da BD e estrutura do código. O utilizador vê uma página genérica com uma referência, e quem administra encontra a causa no log. Uma entrada de log = uma linha (evita "log injection").
- **Como testei:** `?erro=1` e `?aviso=1` em `teste_passo2.php`; `https://salas/nao-existe`; `https://salas/erros/`.
- **Nota:** o log também é sensível; nunca pôr segredos em mensagens de erro.
- [ ] Evidência recolhida

## 8. Host `salas` com HTTPS
- **O quê:** VirtualHost na porta 443 com certificado autoassinado, redirecionamento de HTTP para HTTPS, `Options -Indexes`, `AllowOverride None`.
- **Porquê:** encripta o tráfego (login, passwords, cookies). `AllowOverride None` impede que `.htaccess` altere a configuração. O DocumentRoot é só `public`.
- **Como testei:** `http://salas` redireciona; `httpd.exe -S` lista `port 443 namevhost salas`.
- [ ] Evidência recolhida
