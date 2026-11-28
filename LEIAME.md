# Trabalho SAW – Gestão de Salas (Membro A) – ponto de situação

Conteúdo: tudo o que foi feito até ao **Passo 2** (fundações).

## Estrutura

```
C:\salas\
  config\        config.exemplo.php  (copiar para config.php e preencher)
  includes\      cfg.php, db.php, erros.php, inicio.php
  logs\          erros.log (criado automaticamente)
  public\        único diretório servido pelo Apache
    admin\ user\ uploads\ erros\ index.php
  sql\           01_schema.sql, 02_utilizador_app.sql
  docs\          apache-vhost-salas.conf
  relatorio\     notas.md  (caderno de bordo para o relatório)
  testes\        teste_passo2.php  (copiar para public\ só para testar; apagar depois)
```

## Estado

| Passo | O quê | Estado |
|---|---|---|
| 1 | Estrutura de pastas, modelo da BD (6 tabelas), utilizador `salas_app` | Código pronto; confirmar execução |
| 2 | Configuração central, PDO, tratamento de erros, páginas 403/404/500, host `salas` com HTTPS | Código pronto; confirmar testes |
| 3 | Dados iniciais realistas, `auth.php` (sessão segura, papéis), CSRF | A fazer |
| 4 | Registo e login (brute-force) | A fazer |
| 5 | Remember Me e Forgot Me (email para ficheiro de log) | A fazer |
| 6 | Administração: perfil, utilizadores, CRUD de salas, ocupação por dia | A fazer |
| 7 | Extras (bloquear utilizadores, ver logs) e testes cruzados com o Membro B | A fazer |

## Instalar / retomar (PowerShell)

1. Extrair para `C:\salas`:
   `Expand-Archive -Path "$HOME\Downloads\salas_trabalho_pratico.zip" -DestinationPath C:\salas -Force`
2. No XAMPP, **Start** no Apache e no MySQL. Antes de desligar o PC, fazer sempre **Stop** nos dois
   (um desligar à força já corrompeu tabelas do MySQL).
3. phpMyAdmin (root) → separador SQL: executar `sql\01_schema.sql` e depois `sql\02_utilizador_app.sql`
   (com a password trocada por uma sua).
4. `copy C:\salas\config\config.exemplo.php C:\salas\config\config.php` e preencher a password do `salas_app`.
5. Host `salas`: linha no ficheiro hosts, certificado e VirtualHost (ver `docs\instalacao.md`).
6. Verificar: `Get-ChildItem C:\salas -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }`

## Regras de segurança do projeto

- Nunca escrever passwords no chat, no relatório, no Git nem no ZIP final.
- `config.php` e `logs\*.log` estão no `.gitignore`.
- Apagar `teste_passo2.php` de `public\` depois de testar.
