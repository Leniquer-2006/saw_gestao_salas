# Instalação do host `salas` (HTTPS) – Passo 2

Usar um PowerShell **como Administrador**.

## 1. Ficheiro hosts
```powershell
Add-Content -Path C:\Windows\System32\drivers\etc\hosts -Value "127.0.0.1   salas"
ping salas
```

## 2. Certificado autoassinado
```powershell
$env:OPENSSL_CONF = "C:\xampp\apache\conf\openssl.cnf"
C:\xampp\apache\bin\openssl.exe req -x509 -nodes -newkey rsa:2048 -days 365 -keyout C:\xampp\apache\conf\ssl.key\salas.key -out C:\xampp\apache\conf\ssl.crt\salas.crt -subj "/C=PT/O=SAW/CN=salas" -addext "subjectAltName=DNS:salas"
```

## 3. VirtualHost
```powershell
copy C:\xampp\apache\conf\extra\httpd-vhosts.conf C:\xampp\apache\conf\extra\httpd-vhosts.conf.antes-salas
notepad C:\xampp\apache\conf\extra\httpd-vhosts.conf
```
Acrescentar no fim o conteúdo de `docs\apache-vhost-salas.conf`.

## 4. php.ini
```powershell
copy C:\xampp\php\php.ini C:\xampp\php\php.ini.antes-salas
notepad C:\xampp\php\php.ini
```
Deixar (sem `;` à frente): `display_errors=Off` e `log_errors=On`.

## 5. Verificar e reiniciar
```powershell
C:\xampp\apache\bin\httpd.exe -t
C:\xampp\apache\bin\httpd.exe -S
```
Procurar `port 443 namevhost salas`. Reiniciar o Apache (Stop → Start).

## 6. Testar (copiar antes `testes\teste_passo2.php` para `public\`)

| Endereço | Esperado |
|---|---|
| https://salas/teste_passo2.php | `Ligacao OK. Utilizadores: 0` |
| https://salas/teste_passo2.php?erro=1 | Página 500 com referência; o log tem a mesma referência |
| https://salas/teste_passo2.php?aviso=1 | Página 500 (um aviso virou exceção) |
| https://salas/nao-existe | Página 404 personalizada |
| https://salas/erros/ | Página 403 |
| https://salas/config/config.php | 404 (o config está fora de public) |
| http://salas | Redireciona para https://salas |

Depois: `del C:\salas\public\teste_passo2.php` e `type C:\salas\logs\erros.log` para ver os registos.
