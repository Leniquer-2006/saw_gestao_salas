# Caderno de bordo – Membro B (Parte B: Área Pública, Área do Utente e Design)

Formato de cada decisão: **O quê / Porquê / Como testei / Evidência**.
Guardar as capturas de ecrã em `relatorio\capturas\` (esta pasta fica fora de `public`).

---

## 1. Cabeçalhos HTTP de segurança e CSP estrita
- **O quê:** Envio automático de `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin` e `Permissions-Policy` em `includes/inicio.php` (`enviar_cabecalhos_seguranca()`).
- **Porquê:** Reduz o risco de XSS e injeção de scripts/estilos externos (`default-src 'self'`, `style-src 'self'`, `script-src 'self'`, `object-src 'none'`), impede *clickjacking* (`frame-ancestors 'none'`) e bloqueia *MIME sniffing*. Todo o CSS e JS foram colocados em ficheiros externos (`public/css/style.css` e `public/js/app.js`).
- **Como testei:** Verificado nos cabeçalhos de resposta HTTP do browser / DevTools e na ausência de estilos ou scripts inline no layout principal.
- **Evidência:** Captura do separador *Network* (Headers) em DevTools.
- [ ] Evidência recolhida

## 2. Layout comum, tema escuro e proteção contra XSS
- **O quê:** `includes/layout.php` (`render_header()`, `render_footer()`, `render_flash()`, função `e()` com `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), `public/css/style.css` e `public/js/app.js`. Páginas de erro em `includes/erros.php` alinhadas com a mesma paleta escura (`#030B18`, `#071426`, `#009DFF`).
- **Porquê:** Garante consistência visual em todas as páginas (públicas, autenticação, utente e futuro backoffice), escapa sistematicamente qualquer dado vindo da BD ou do utilizador contra XSS e adapta a navegação dinamicamente conforme `utilizador_atual()`.
- **Como testei:** Verificação visual no browser (`http://localhost:8899`) em desktop e mobile, e validação de escape de caracteres especiais no nome de utilizador.
- **Evidência:** Capturas da página inicial, login, registo e página de erro 404.
- [ ] Evidência recolhida

## 3. Área pública sem exposição de ocupação
- **O quê:** `public/index.php` consulta apenas `id, nome, capacidade, localizacao, descricao` da tabela `salas` e mostra o catálogo público sem estado (`disponivel`/`indisponivel`) nem reservas. Os botões do Hero adaptam-se ao estado da sessão e ao papel: visitante vê *Ver Salas* e *Iniciar Sessão*; utente vê *Ver Salas e Horários* e *As Minhas Requisições*; administrador vê *Painel de Administração* e *Gerir Salas*.
- **Porquê:** Cumpre o requisito de privacidade/segurança do enunciado: visitantes anónimos não devem ver quem reservou nem a disponibilidade horária das salas.
- **Como testei:** Acesso a `http://localhost:8899/` sem sessão iniciada e com sessão iniciada (`Teste0`).
- **Evidência:** Capturas de `public/index.php` autenticado e não autenticado.
- [ ] Evidência recolhida

## 4. Validação no servidor e auditoria
- **O quê:** `includes/validacao.php` com validação de textos (`validar_texto`), emails (`validar_email`), datas dentro do intervalo permitido (`validar_data_reserva`), blocos horários (`horas_permitidas`, `validar_hora_reserva`), mensagens flash e registo de auditoria na tabela `logs` (`registar_evento`).
- **Porquê:** A validação HTML no browser pode ser contornada; todas as regras de negócio e formatos são validados no servidor antes de qualquer escrita na BD.
- **Como testei:** Submissão de dados válidos e inválidos nos formulários; consulta à tabela `logs`.
- **Evidência:** Captura da tabela `logs` no phpMyAdmin.
- [ ] Evidência recolhida

## 5. Perfil do utente e proteção contra IDOR
- **O quê:** `public/user/perfil.php` permite ver/alterar nome, email, avatar e palavra-passe. O identificador do utilizador é obtido exclusivamente via `exigir_autenticacao()` (`$_SESSION['utilizador_id']` validado na BD em `auth.php`), ignorando qualquer parâmetro `?id=` na URL.
- **Porquê:** Previne vulnerabilidades IDOR (*Insecure Direct Object Reference*), garantindo que um utente nunca consegue ler nem alterar dados de outro utilizador manipulando o URL ou campos do formulário. Alterar a palavra-passe exige confirmação da atual e chama `session_regenerate_id(true)`.
- **Como testei:** Tentativa de acesso com `?id=999` na URL; alteração de dados pessoais e palavra-passe.
- **Evidência:** Captura do perfil e teste com `?id=` ignorado.
- [ ] Evidência recolhida

## 6. Upload seguro e entrega controlada de avatar
- **O quê:** `includes/upload.php` (`processar_upload_avatar()`, `apagar_avatar()`) e `public/user/avatar.php`. Valida tamanho máximo (`2 MB`), MIME real com `finfo(FILEINFO_MIME_TYPE)`, dimensões com `getimagesize()`, reprocessa a imagem com GD (quando disponível) para eliminar metadados/payloads, gera nome aleatório com `random_bytes(16)` e usa `basename()` contra *path traversal*.
- **Porquê:** Confiar apenas na extensão ou no `Content-Type` enviado pelo browser permitiria subir scripts maliciosos (ex.: `.php` disfarçado de imagem). O `avatar.php` serve a imagem sempre para o utilizador da sessão com `X-Content-Type-Options: nosniff` e `Content-Type` verificado.
- **Como testei:** Upload de imagem válida e tentativa de upload de ficheiro não-imagem / demasiado grande.
- **Evidência:** Captura do avatar atualizado no perfil e ficheiro com nome aleatório em `public/uploads/`.
- [ ] Evidência recolhida

## 7. Grelha horária e requisição atómica (anti-race condition)
- **O quê:** `public/user/salas.php` apresenta a grelha horária de blocos de 1 hora (`08:00–20:00`) para as salas com `estado = 'disponivel'` e data validada até `dias_antecedencia_max` (30 dias). `public/user/requisitar.php` executa a reserva dentro de uma transação (`SELECT ... FOR UPDATE` + `INSERT INTO requisicoes`) e trata a exceção `23000` / erro `1062` do índice `UNIQUE (sala_id, data, hora_inicio)`.
- **Porquê:** Garante proteção atómica contra *race conditions* e sobreposições: mesmo que dois utilizadores tentem reservar o mesmo bloco em simultâneo, a base de dados aceita apenas o primeiro `INSERT` e o segundo recebe uma mensagem amigável, registando `reserva_conflito` nos logs.
- **Como testei:** Reserva de bloco livre na grelha horária e verificação da marcação como *A minha reserva*.
- **Evidência:** Captura da grelha horária em `public/user/salas.php` e registo na tabela `requisicoes`.
- [ ] Evidência recolhida

## 8. As minhas requisições e cancelamento seguro
- **O quê:** `public/user/requisicoes.php` lista apenas as reservas onde `utilizador_id` corresponde ao utilizador autenticado, permite cancelar reservas futuras via `POST` com `exigir_csrf()` e `DELETE FROM requisicoes WHERE id = ? AND utilizador_id = ?`, e mostra o acesso para comentar/ver o comentário quando a reserva já começou.
- **Porquê:** Impede cancelamentos por links `GET` (CSRF) e impede que um utilizador cancele reservas de terceiros (IDOR) ou reservas já iniciadas/passadas.
- **Como testei:** Listagem e cancelamento de reserva futura com registo `reserva_cancelada` na tabela `logs`.
- **Evidência:** Captura de `public/user/requisicoes.php` antes e depois do cancelamento.
- [ ] Evidência recolhida

## 9. Integração com Autenticação (`auth.php`, `login.php`, `registo.php`, `logout.php`)
- **O quê:** Ligação de `includes/auth.php` em `includes/inicio.php`, ajuste de `destino_apos_login()` para redirecionar utentes para `/index.php` e administradores para `/admin/index.php`, conversão do botão *Sair* em `includes/layout.php` para formulário `POST` com `csrf_campo()`, e aplicação do layout/tema escuro em `public/login.php` e `public/registo.php`.
- **Porquê:** Garante fluxo completo e seguro de registo, login, proteção CSRF no logout e consistência visual entre as partes dos dois membros.
- **Como testei:** Fluxo completo no browser (`registo.php` → `login.php` → `index.php` → `logout.php`) com MySQL/MariaDB local.
- **Evidência:** Capturas do ecrã de registo, login e página inicial autenticado.
- [ ] Evidência recolhida

- **O quê:** `includes/layout.php` mostra aos utilizadores autenticados apenas *Início* na navegação principal e um avatar circular que abre um menu de perfil. Para administradores, o menu dá acesso ao perfil/administração, utilizadores, gestão de salas, ocupação, utilização, registos e comentários; para utentes, dá acesso ao perfil, salas e requisições. Em ambos os menus, a saída é feita por `POST` com CSRF. O logótipo e *Início* continuam a abrir a página inicial. Em `public/index.php`, o administrador continua a ver o Hero e o catálogo, mas não vê o link de utente *Salas* na descrição do catálogo; os utentes continuam a ver esse link. As páginas de perfil, avatar, grelha horária, requisições e criação de reservas em `public/user/` exigem agora o papel `utente`. Em `includes/admin_menu.php`, a opção *Salas* passou a chamar-se *Gestão de Salas*.
- **Porquê:** Mantém a página inicial/catálogo conforme o enunciado, simplifica a navegação dos dois papéis e separa as operações administrativas das reservas de utente.
- **Como testei:** `php -l includes/layout.php` e `git diff --check` sem erros. A navegação autenticada ainda deve ser confirmada no browser.
- **Evidência:** Captura da página inicial e dos menus com uma sessão de administrador e uma de utente.
- [ ] Evidência recolhida
