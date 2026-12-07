# INSTALL.md — Guia de Instalação e Deployment (RotinaBoot Ultimate)

**Entidade:** Calculorotina Unip. Lda.  
**Domínio canónico:** `https://rotinaboot.calculorotina.com`

---

## 1. Requisitos do Servidor
- **PHP:** 8.2 ou superior com `pdo_mysql`, `openssl`, `curl`, `zip`, `mbstring`.
- **Base de Dados:** MariaDB 10.6+ ou MySQL 8.0+.
- **Servidor Web:** Apache 2.4 (`mod_rewrite`, `mod_deflate`, `mod_expires`, `mod_authz_core`) ou Nginx equivalente.
- **HTTPS / SSL:** Certificado válido para `rotinaboot.calculorotina.com` **e** `www.rotinaboot.calculorotina.com`.

---

## 2. Deployment Modo A — Coexistência com WordPress + Novamira (Produção atual)
Este modo já foi aplicado em `https://rotinaboot.calculorotina.com`:
1. Os ficheiros estáticos ficam em `/home/calculorotina/public_html/rotinaboot.calculorotina.com/assets/`, `robots.txt` e `sitemap.xml`.
2. A aplicação PHP modular fica em `wp-content/novamira-sandbox/rotinaboot-app/`.
3. O bootstrap de coexistência fica em `wp-content/novamira-sandbox/rotinaboot-ultimate.php` (ativa também a monitorização somente-leitura de logins `wp-admin`).
4. O armazenamento privado (ficheiros de download, backups, logs e `config.php` com credenciais SMTP) fica fora da pasta pública em `/home/calculorotina/rotinaboot-storage/`.
5. As 11 tabelas `rb_*` são criadas automaticamente na primeira execução a partir de `sql/schema.sql`.

---

## 3. Deployment Modo B — Alojamento PHP Standalone (sem WordPress)
1. Copiar o conteúdo de `website/public_html/` para o DocumentRoot (`public_html/`).
2. Criar a pasta privada `/home/<conta>/rotinaboot-storage/` (fora de `public_html`) com permissões `0750` e subpastas `downloads/`, `logs/`, `backups/`, `uploads/`, `cache/`.
3. Copiar `website/storage/config.example.php` para `/home/<conta>/rotinaboot-storage/config.php` (permissões `0640`) e preencher `db`, `security.app_secret`, `security.allowed_admin_ips` e `smtp`.
4. Importar `website/sql/schema.sql` na base de dados MariaDB/MySQL (ou deixar o auto-instalador criá-las na primeira visita).
5. Instalar PHPMailer via Composer (`composer require phpmailer/phpmailer`) na pasta pai de `public_html` caso não exista WordPress.
6. Opcional (para uploads sem blocos): configurar `.user.ini` com `upload_max_filesize = 256M` e `post_max_size = 256M`.

---

## 4. Configuração DNS e Certificado SSL
1. **DNS:**
   - `rotinaboot.calculorotina.com` → `A 213.58.193.162`
   - `www.rotinaboot.calculorotina.com` → `A 213.58.193.162` (ou `CNAME rotinaboot.calculorotina.com`)
2. **SSL (cPanel / Let's Encrypt / AutoSSL):**
   - Garantir que o certificado inclui nos **SANs** tanto `rotinaboot.calculorotina.com` como `www.rotinaboot.calculorotina.com` (um wildcard `*.calculorotina.com` não cobre subdomínios de 2.º nível como `www.rotinaboot.calculorotina.com`).
3. **Redirecionamento Canónico 301:**
   - Já configurado em `.htaccess` e no router PHP para redirecionar `http://` e `https://www.rotinaboot.calculorotina.com` → `https://rotinaboot.calculorotina.com`.

---

## 5. Configuração do SMTP Autenticado
As credenciais SMTP **nunca** são guardadas na pasta pública nem na base de dados; ficam exclusivamente em `/home/calculorotina/rotinaboot-storage/config.php`:
1. Aceder a `https://rotinaboot.calculorotina.com/painel.php` (a partir do IP `176.78.194.8`).
2. Abrir **11. Configurações → Servidor SMTP Autenticado**.
3. Confirmar `mail.calculorotina.com`, porta `587` (`STARTTLS`) ou `465` (`SSL/TLS`), utilizador `pedro@calculorotina.com`, introduzir a palavra-passe da conta de email, marcar **Ativar envio autenticado por SMTP** e guardar.
4. Clicar em **Testar Envio SMTP** para confirmar a entrega real.

---

## 6. Tarefas Agendadas (Cron Jobs no cPanel)
Adicionar no cPanel → Cron Jobs:
- **Limpeza diária (03:15):**
  ```sh
  15 3 * * * /usr/local/bin/php /home/calculorotina/public_html/rotinaboot.calculorotina.com/wp-content/novamira-sandbox/rotinaboot-app/cron/cleanup.php >/dev/null 2>&1
  ```
- **Backup semanal automático (Domingo 04:00):**
  ```sh
  0 4 * * 0 /usr/local/bin/php /home/calculorotina/public_html/rotinaboot.calculorotina.com/wp-content/novamira-sandbox/rotinaboot-app/cron/reports.php >/dev/null 2>&1
  ```

---

## 7. Credenciais Iniciais do Painel Administrativo
- **URL:** `https://rotinaboot.calculorotina.com/painel.php`
- **Restrição de IP:** apenas `176.78.194.8`
- **Utilizador:** `rotina` ou `pedro@calculorotina.com`
- **Palavra-passe inicial:** `m*gPr1` *(armazenada em `bcrypt`; alteração obrigatória no primeiro acesso)*
