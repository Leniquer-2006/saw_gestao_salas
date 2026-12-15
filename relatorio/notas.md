## 9. Sessão segura

- **O quê:** cookie de sessão com `HttpOnly`, `Secure` e `SameSite=Lax`; `use_strict_mode` e `use_only_cookies`; expiração por inatividade (`sessao.inatividade_min`) com `gc_maxlifetime` alinhado; ID regenerado no login.
- **Porquê:** `HttpOnly` impede que um script injetado (XSS) leia a cookie; `Secure` impede que viaje em HTTP; `SameSite` evita que seja enviada em pedidos de outros sites (CSRF); o modo estrito e a regeneração do ID evitam a fixação de sessão.
- **Como testei:** F12 → Cookies (flags e ID diferente depois do login); `inatividade_min` a 1 minuto e o contador de visitas reinicia.
- [ ] Evidência recolhida

## 10. Proteção CSRF

- **O quê:** token de 256 bits na sessão (`random_bytes`), campo escondido em cada formulário POST, validação com `hash_equals`, tipo do input verificado (`is_string`), falhas registadas em `logs` e resposta 403.
- **Porquê:** o browser envia a cookie automaticamente, mesmo em pedidos iniciados por outro site; o token é um segredo que esse site não consegue ler (same-origin policy). `SameSite` e token são duas camadas independentes. `hash_equals` compara em tempo constante.
- **Como testei:** formulário sem o campo, com o valor alterado, `csrf_token[]=1` por `curl` e um formulário externo: todos dão 403.
- [ ] Evidência recolhida

## 11. Controlo de acesso (auth.php)

- **O quê:** a sessão só guarda o ID; o utilizador, o papel e o estado (`ativo`) são lidos da BD em cada pedido. `exigir_autenticacao()` e `exigir_papel()` falham de forma fechada (login ou 403 + registo).
- **Porquê:** se o papel ficasse na sessão, um utilizador bloqueado ou despromovido manteria o acesso até a sessão acabar. Assim, o efeito é imediato.
- **Como testei:** mudar `papel` e `ativo` na BD e recarregar sem fazer login outra vez.
- [ ] Evidência recolhida

## 12. Registo e passwords

- **O quê:** validação no servidor (nome, email, força da password: 10+ caracteres, maiúscula, minúscula, número e símbolo; máximo 72 bytes); `password_hash` (bcrypt, custo 12, com sal aleatório incluído); o papel nunca vem do formulário.
- **Porquê:** a validação no browser pode ser ignorada por um atacante. O hash com sal impede que duas contas com a mesma password tenham o mesmo hash e inutiliza tabelas pré-calculadas. O bcrypt só usa 72 bytes, por isso é esse o limite.
- **Como testei:** password fraca rejeitada; `password_hash` com `$2y$12$`; duas contas com a mesma password têm hashes diferentes; email repetido dá mensagem genérica.
- [ ] Evidência recolhida

## 13. Login e limite de tentativas

- **O quê:** mensagem de erro igual para email inexistente, password errada e conta bloqueada; hash falso para o tempo de resposta ser igual; limite de 5 falhas por conta+IP e 20 por IP em 15 minutos (contado na tabela `logs`); `session_regenerate_id` e novo token CSRF depois do login.
- **Porquê:** evita enumerar contas e trava a força bruta; a deteção e o bloqueio usam os mesmos registos.
- **Como testei:** 5 logins falhados seguidos e o 6.º dá 429, com `login_falhado` e `login_bloqueado` nos logs; `' OR '1'='1` no email falha como um login normal.
- [ ] Evidência recolhida

## 14. Remember Me

- **O quê:** cookie `selector:validator` (`HttpOnly`, `Secure`, `SameSite`); na BD só o hash SHA-256 do validator; o token é gasto e substituído a cada uso; validator errado com selector válido apaga todos os tokens do utilizador e fica registado; revogação no logout e no bloqueio.
- **Porquê:** nunca a password na cookie; mesmo com a BD lida, não se forja a cookie; a rotação limita o uso de um token roubado.
- **Como testei:** apagar só a cookie de sessão e continuar autenticado; o selector muda a cada uso; alterar um carácter do validator leva ao login e ao evento `remember_roubo_suspeito`.
- [ ] Evidência recolhida

## 15. Forgot Me

- **O quê:** token de 256 bits, só o hash na BD, válido 15 minutos e uma só vez, um pedido ativo por utilizador, resposta igual exista ou não o email, limite de 5 pedidos por IP, e "email" simulado em `logs/emails.log`. A nova password e a revogação do Remember Me acontecem numa transação.
- **Porquê:** não revela quem tem conta; um link roubado deixa de servir depois de usado ou expirado; o endereço do link vem de `app.base_url` e não do cabeçalho `Host` (evita _reset poisoning_).
- **Como testei:** link usado duas vezes (a segunda falha); `expira_em` no passado; um carácter alterado no token; email inexistente dá a mesma mensagem.
- [ ] Evidência recolhida

## 16. Painel de administração
- **O quê:** todas as páginas começam por `exigir_papel('admin')`; bloquear/desbloquear só utentes e nunca a própria conta; ações por POST com CSRF; tudo registado. O administrador também pode editar o próprio nome/email, atualizar a foto com o upload seguro e alterar a password após confirmar a atual, em `public/admin/index.php`.
- **Porquê:** controlo de acesso verificado na BD a cada pedido; um administrador não pode ficar trancado fora.
- **Como testei:** um utente a abrir `/admin/` recebe 403 (e `acesso_negado_papel` nos logs); bloquear um utilizador com sessão aberta faz cair a sessão dele no pedido seguinte.
- [ ] Evidência recolhida

## Limitações (a assumir no relatório)

- O endereço com o token de recuperação fica no log de acessos do Apache, e o `emails.log` guarda o link em claro (é a simulação do envio). Em produção: envio real de email e sem parâmetros no log.
- O certificado é autoassinado: o browser avisa, mas a ligação está encriptada.
- A resposta do "esqueci-me da password" demora um pouco mais quando o email existe (em teoria, mede-se); em produção, o envio faz-se em segundo plano.

## 17. CRUD de salas
- **O quê:** criar, editar e apagar salas com estado (disponível, indisponível, brevemente); estado numa lista branca; capacidade 1-1000; nome único; apagar exige confirmação e é recusado se houver requisições futuras; ações por POST com CSRF e registadas.
- **Porquê:** a lista branca impede estados inventados; a recusa de apagar evita que o ON DELETE CASCADE apague as reservas dos utentes sem aviso (a alternativa é pôr a sala indisponível).
- **Como testei:** estado `aberta` rejeitado, nome repetido, capacidade inválida, apagar sala com requisições.
- [ ] Evidência recolhida

## 18. Ocupação por dia
- **O quê:** grelha sala x hora para um dia; data validada com formato exato e comparação do resultado; horas vindas de `horas_permitidas()` (config); uma só consulta para o dia; salas não disponíveis mostram o estado.
- **Porquê:** uma data inválida não pode provocar erros; uma única consulta evita o problema N+1; os nomes são escapados porque são texto de outros utilizadores (XSS).
- **Como testei:** `?data=abc`, `?data=2026-02-31`, `?data[]=1`; nome com HTML aparece literal.
- [ ] Evidência recolhida

## 19. Registos de segurança (extra)
- **O quê:** página só para administradores, com filtro por evento (lista branca vinda da BD) e limite de 200 linhas.
- **Porquê:** os logs contêm texto escrito por atacantes (emails, URLs). Sem escape, um `<script>` digitado no login executaria no browser do administrador (stored XSS).
- **Como testei:** identificador `<b>teste</b>` num login falhado aparece como texto.
- [ ] Evidência recolhida

## 22. Try/catch sem interromper a aplicação
- **O quê:** `executar_seguro()` para blocos não críticos (resumo do painel, estatísticas): se falham, o erro é registado com referência e a página continua; falhas esperadas (UNIQUE) tratadas com `catch` específico; transações com rollback; operações críticas deixam o erro subir para a página 500.
- **Porquê:** um erro pequeno não deve derrubar a página toda, mas também não pode ser escondido: fica sempre no log, e o utilizador nunca vê a mensagem técnica.
- **Como testei:** consulta estragada de propósito: a página mostra "n/d" e o log tem a linha `RECUPERADO:...`.
- [ ] Evidência recolhida

## 23. Utilização das salas (extra)
- **O quê:** filtros por período, sala e estado; requisições, utilizadores distintos, taxa de ocupação e horas de pico.
- **Porquê:** permite ao administrador perceber o uso real das salas. Filtros validados no servidor (datas exatas, período máximo, lista branca), LEFT JOIN para mostrar salas sem uso, SQL só com texto fixo e dados em parâmetros.
- **Definição assumida:** ocupação = requisições ÷ (horas por dia × dias úteis do período).
- [ ] Evidência recolhida
- ## 24. Verificação em dois passos (2FA por email)
- **O quê:** depois da password certa não se abre sessão: gera-se um código de 6 dígitos (`random_int`), simulado em `logs/emails.log` (não há envio de email real). Só o hash do código fica na BD; vale 10 minutos, uma só vez, máximo de 5 tentativas por código e 10 falhas por conta; a tentativa é gasta de forma atómica antes de comparar. Obrigatório para administradores; utentes podem ativá-lo ou desativá-lo no perfil, confirmando a password atual, e a preferência aplica-se no login seguinte. Ao ativar 2FA, tokens "Remember me" existentes são revogados, e 2FA não pode ser contornado por login automático.
- **Porquê:** a password sozinha pode ser roubada; o segundo fator exige acesso ao email. Sem sessão antes do código, não há forma de contornar o passo. O limite de tentativas é essencial: só há 1 milhão de códigos.
- **Limitação:** com 6 dígitos o hash simples não protege contra força bruta offline se a BD for lida (mitigado pela validade de 10 minutos); em produção usaria HMAC com um segredo do servidor.
- **Como testei:** acesso a `/admin` sem código; 5 códigos errados; código expirado e reutilizado; reenvio com espera; `codigo[]=1`; sem CSRF.
- [ ] Evidência recolhida

## 25. Gestão de administradores
- **O quê:** o administrador promove utentes a administrador e despromove-os, com reautenticação por password (limitada a 5 falhas), nunca na própria conta, sempre com pelo menos um administrador ativo; o papel novo é texto fixo no código; tudo registado em `logs`.
- **Porquê:** é a operação mais sensível do sistema. A reautenticação impede que uma sessão de administrador roubada crie novos administradores; o papel nunca vem do formulário; o efeito é imediato porque o papel é lido da BD a cada pedido.
- [ ] Evidência recolhida
- ## 26. Comentários dos utentes (extra)
- **O quê:** o utente comenta uma requisição sua depois de ela ter começado (avaliação, avaria ou sugestão, nota opcional, até 1000 caracteres); um comentário por requisição; limite por hora; o administrador filtra, responde e muda o estado (aberto, em análise, resolvido), e o utente vê a resposta.
- **Porquê:** liga o feedback a uma utilização real (sem comentários falsos), permite tratar avarias de material, e a resposta fecha o ciclo com o utente.
- **Segurança:** o ID do utilizador vem da sessão e a requisição é verificada com `AND utilizador_id = ?` (IDOR → 404 e registo); a regra "já começou" é calculada pela BD; `UNIQUE (requisicao_id)` impede duplicados concorrentes; CSRF; listas brancas (tipo, nota, estado, filtros); texto sempre escapado (stored XSS); limite por hora; alterações do administrador registadas em `logs`.
- **Como testei:** IDOR, requisição futura, duplo envio, valores inválidos, XSS, CSRF, limite por hora.
- [ ] Evidência recolhida
- [ ] hash_