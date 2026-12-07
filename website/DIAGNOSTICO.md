# Diagnóstico Técnico Inicial — RotinaBoot Ultimate (`rotinaboot.calculorotina.com`)

**Data do diagnóstico:** 07/12/2026  
**Entidade responsável:** Calculorotina Unip. Lda.

## 1. Resolução DNS e Conectividade
| Registo | Tipo | Destino | Estado |
|---|---|---|---|
| `rotinaboot.calculorotina.com` | `A` | `213.58.193.162` | ✅ OK |
| `www.rotinaboot.calculorotina.com` | `A` | `213.58.193.162` | ✅ OK |

## 2. HTTPS e Certificados SSL/TLS
- **`https://rotinaboot.calculorotina.com`** → HTTP `200 OK` (Apache, certificado wildcard `*.calculorotina.com` válido até `22/02/2027`).
- **`https://www.rotinaboot.calculorotina.com`** → ⚠️ **Atenção SSL:** o certificado wildcard atual cobre apenas 1 nível de subdomínio (`*.calculorotina.com`, `www.portalrh.calculorotina.com`, `www.rotinaremote.calculorotina.com`), **não** incluindo `www.rotinaboot.calculorotina.com` (2 níveis).
  - **Ação recomendada no cPanel/AutoSSL:** emitir/renovar o certificado incluindo `www.rotinaboot.calculorotina.com` nos SANs (Subject Alternative Names) para que o redirecionamento `301` HTTPS de `www.` → canónico `https://rotinaboot.calculorotina.com` funcione sem aviso TLS no browser.

## 3. Servidor, PHP e Base de Dados
- **Servidor Web:** Apache com `mod_rewrite` ativo (`.htaccess` operacional).
- **PHP:** `8.2.36` (`fpm-fcgi`).
- **Extensões PHP:** `pdo_mysql` ✅, `mysqli` ✅, `openssl` ✅, `curl` ✅, `zip` ✅, `mbstring` ✅, `fileinfo` ❌ *(mitigado: validação binária implementada por assinatura mágica PE/ZIP/XAR sem depender de `fileinfo`)*.
- **Limites PHP INI:** `upload_max_filesize = 2M`, `post_max_size = 8M`, `memory_limit = 128M`, `max_execution_time = 30s`, `open_basedir = (vazio)`.
  - **Mitigação implementada:** o gestor de versões no painel administrativo usa **upload por blocos de 1,5 MB (chunked upload)**, permitindo carregar executáveis de ~95 MB mesmo com o limite padrão de `2M`.
- **Base de Dados:** MariaDB `10.11.20` (100% compatível com PDO prepared statements e tabelas `InnoDB`/`utf8mb4`).
- **Espaço livre em disco:** `2.199,42 GB`.

## 4. Sistema de Ficheiros e Armazenamento Privado
- **Raiz pública:** `/home/calculorotina/public_html/rotinaboot.calculorotina.com/` (gravável ✅).
- **Armazenamento privado fora da raiz pública:** `/home/calculorotina/rotinaboot-storage/` (diretório `/home/calculorotina` gravável ✅, sem restrição `open_basedir`).
- **WordPress coexistente:** WordPress `7.1.5` + Novamira `1.12.4` ativos. Para preservar integralmente o WordPress e a ligação Novamira sem operações destrutivas, a plataforma é carregada de forma modular em `wp-content/novamira-sandbox/rotinaboot-ultimate.php`, mantendo `/wp-admin`, `/wp-login.php` e `/wp-json` intactos.

## 5. Capacidade SMTP e IP Administrativo
- **SMTP:** `mail.calculorotina.com:587` (STARTTLS) ✅ e `mail.calculorotina.com:465` (SSL) ✅ acessíveis; biblioteca **PHPMailer** presente no servidor.
- **IP Público detetado pelo Apache (`REMOTE_ADDR`):** `176.78.194.8` (sem proxy reverso à frente: `X-Forwarded-For` e `CF-Connecting-IP` vazios) — corresponde exatamente ao IP exclusivo exigido para o painel administrativo.
