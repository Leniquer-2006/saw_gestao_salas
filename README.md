# Gestão de Salas

Aplicação web para consultar salas, reservar horários e gerir a utilização de espaços de uma instituição. O projeto inclui áreas públicas, de utente e de administração, com autenticação, controlo de permissões e registo de eventos.

> Projeto desenvolvido no âmbito de um trabalho académico de desenvolvimento web. A aplicação está preparada para execução local; consulte [Limitações e notas de produção](#limitações-e-notas-de-produção) antes de a disponibilizar publicamente.

## Funcionalidades

### Área pública
- Catálogo de salas com capacidade, localização e descrição.
- A informação pública não expõe horários nem reservas.
- Interface adaptável a visitantes, utentes autenticados e administradores.

### Utentes
- Registo, início de sessão e gestão do perfil.
- Consulta de salas e horários disponíveis.
- Reservas em blocos de uma hora e cancelamento de reservas futuras.
- Avatar com validação do tipo e tamanho do ficheiro.
- Recuperação de palavra-passe e opção de sessão persistente (*Remember me*).
- Verificação em dois passos por código para contas que a exigem.
- Comentários sobre reservas já iniciadas: avaliação, avaria ou sugestão; possibilidade de acompanhar a resposta da administração.

### Administração
- Gestão de salas e dos respetivos estados.
- Gestão de utilizadores, bloqueio de contas e administração de papéis.
- Consulta da ocupação diária e de métricas de utilização.
- Consulta e resposta a comentários.
- Consulta de eventos de auditoria.
- Verificação em dois passos obrigatória para administradores.

## Tecnologias

- **Backend:** PHP 8.0 ou superior, sem framework.
- **Base de dados:** MySQL ou MariaDB, acedida com PDO e `pdo_mysql`.
- **Frontend:** HTML, CSS e JavaScript sem dependências de build.
- **Servidor local documentado:** Apache e PHP através do XAMPP em Windows.

## Requisitos

- PHP 8.0+ com as extensões `pdo_mysql`, `mbstring` e `fileinfo`.
- MySQL ou MariaDB.
- Apache com suporte a HTTPS para seguir a configuração local incluída.
- Extensão GD recomendada para reprocessar imagens enviadas; sem GD, o projeto ainda pode guardar imagens validadas, mas não as reprocessa.

## Instalação local (Windows / XAMPP)

Os exemplos abaixo assumem que o projeto está em `C:\salas` e o XAMPP em `C:\xampp`. Para a configuração completa de Apache, hosts e certificado local, consulte [docs/instalacao.md](docs/instalacao.md).

1. **Configure a base de dados.** Inicie MySQL no XAMPP e execute `sql/01_schema.sql` no phpMyAdmin ou num cliente MySQL. O script cria a base de dados `gestao_salas` e as tabelas necessárias. Execute-o uma vez numa base de dados nova.

2. **Crie o utilizador da aplicação.** Em `sql/02_utilizador_app.sql`, substitua a password de exemplo por uma password própria e execute o script com uma conta administrativa da base de dados. A conta da aplicação recebe apenas permissões de leitura e escrita sobre `gestao_salas`.

3. **Configure a aplicação.** No PowerShell, copie o exemplo:

   ```powershell
   Copy-Item config\config.exemplo.php config\config.php
   ```

   Edite `config/config.php` e configure a password da base de dados, o endereço base (`app.base_url`) e os restantes valores apropriados ao ambiente. Este ficheiro contém segredos e não deve ser publicado.

4. **Configure o Apache e HTTPS local.** Siga os passos de [docs/instalacao.md](docs/instalacao.md) e use `docs/apache-vhost-salas.conf` como referência. A configuração serve `public/` como raiz web; mantenha `config/`, `includes/`, `sql/` e `logs/` fora da raiz pública. O certificado autoassinado é apenas para desenvolvimento local e provoca um aviso no navegador.

5. **(Opcional) Carregue dados de demonstração.** O script cria um administrador, utentes, salas e algumas reservas. Execute-o no terminal, substituindo ambos os argumentos por passwords fortes e descartáveis:

   ```powershell
   & 'C:\xampp\php\php.exe' 'sql\seed.php' 'PASSWORD_FORTE_ADMIN' 'PASSWORD_FORTE_UTENTES'
   ```

   O administrador de demonstração usa `carla.magalhaes@exemplo.pt`; os endereços dos utentes estão definidos em `sql/seed.php`. O script usa a mesma password de utentes para as contas de demonstração. Não utilize passwords reais: argumentos da linha de comandos podem ficar no histórico do terminal ou ser visíveis localmente durante a execução.

6. **Abra a aplicação.** Com o VirtualHost local configurado, aceda a `https://salas`. Sem a configuração de host descrita no guia, ajuste o VirtualHost e `app.base_url` ao endereço local escolhido.

### Verificação da sintaxe PHP

Na raiz do projeto, pode validar os ficheiros PHP com o executável instalado pelo XAMPP:

```powershell
Get-ChildItem -Path . -Recurse -Filter *.php |
  ForEach-Object { & 'C:\xampp\php\php.exe' -l $_.FullName }
```

O repositório não inclui atualmente uma suite automatizada de testes; valide os fluxos principais no ambiente local depois da instalação.

## Estrutura do projeto

```text
config/       Exemplo de configuração; config.php local não deve ser versionado
docs/         Guia de instalação e configuração do VirtualHost Apache
includes/     Acesso à BD, autenticação, sessões, CSRF, validação e lógica comum
logs/         Diretório de registos da aplicação e dos emails simulados
public/       Raiz web: páginas públicas, utente, administração, CSS, JS e imagens
sql/          Esquema da BD, permissões do utilizador SQL e dados de demonstração
relatorio/    Notas técnicas e decisões do trabalho
testes/       Diretório reservado a testes
```

## Rotas principais

| Área | Páginas |
|---|---|
| Pública e autenticação | `/`, `/login.php`, `/registo.php`, `/esqueci_password.php`, `/repor_password.php` |
| Utente | `/user/salas.php`, `/user/requisicoes.php`, `/user/perfil.php`, `/user/comentarios.php` |
| Administração | `/admin/index.php`, `/admin/salas.php`, `/admin/utilizadores.php`, `/admin/ocupacao.php`, `/admin/utilizacao.php`, `/admin/comentarios.php`, `/admin/logs.php` |

O acesso às páginas protegidas é verificado no servidor. A aplicação não confia num papel fornecido pelo navegador para autorizar ações.

## Segurança e decisões técnicas

- Consultas parametrizadas com PDO e preparação nativa.
- Passwords guardadas com `password_hash`; limites de tentativas para login e recuperação.
- Sessões com cookies `HttpOnly`, `Secure` e `SameSite`, expiração por inatividade e regeneração do identificador após autenticação.
- Tokens CSRF em operações que alteram dados.
- Autorização por papel e verificações de propriedade nas reservas e comentários.
- Restrição única na base de dados para impedir duas reservas da mesma sala no mesmo horário, incluindo pedidos concorrentes.
- Cabeçalhos HTTP de segurança, política CSP e escape de conteúdo HTML.
- Upload de avatares limitado e validado no servidor.
- Registo de eventos relevantes na tabela `logs`.

## Limitações e notas de produção

- O envio de emails **não está integrado**: códigos 2FA e links de recuperação são escritos em `logs/emails.log` para desenvolvimento. Proteja esse ficheiro; contém informação sensível, incluindo links temporários.
- O certificado incluído no guia é autoassinado e adequado apenas a testes locais.
- Antes de uma instalação pública, configure um serviço de email, certificados válidos, segredos fora do repositório, permissões e retenção dos logs, cópias de segurança e monitorização. Reveja também as definições de ambiente em `config/config.php`.
- Não há suite automatizada de testes no repositório. O script de dados de demonstração e as contas que cria destinam-se apenas a ambientes descartáveis.
- Não foi definido um ficheiro de licença. Consulte o proprietário do projeto antes de reutilizar ou redistribuir o código.

