# CHANGELOG — RotinaBoot Ultimate

## [1.0.0] — 2026-12-07
### Adicionado
- **Website OnePage institucional** para `https://rotinaboot.calculorotina.com` (Calculorotina Unip. Lda.) com identidade visual exclusiva em azul, laranja, cinzento-claro, branco e cinzento-escuro.
- **Traduções reais em 5 idiomas** (Português, Espanhol, Inglês, Francês, Alemão) com persistência em armazenamento local / cookie funcional.
- **Distribuição controlada de software** via `/download/windows` (`rotinaboot.exe`) e `/download/macos` (`rotinaboot-macos.exe` com aviso transparente de compatibilidade Windows→macOS), armazenamento fora da pasta pública, checksum SHA-256 e diferenciação entre downloads iniciados e concluídos.
- **Secção de Donativos** (MB WAY `914716750` e Transferência Bancária IBAN `PT50 0033 00004544 7112 1140 5`) com botões de cópia rápida.
- **Formulário de Contacto** com validação cliente/servidor, proteção CSRF, honeypot, time-trap, CAPTCHA aritmético, rate-limiting e envio via SMTP autenticado (PHPMailer) com credenciais fora de `public_html`.
- **Conformidade RGPD & ePrivacy:** Política de Privacidade, Política de Cookies, Termos e Condições, banner com 3 opções, modal de 4 categorias e registo de consentimento com versão da política.
- **Painel Administrativo (`/painel.php`)** restrito exclusivamente ao IP `176.78.194.8`, com autenticação `bcrypt`, alteração obrigatória de password no 1.º login, proteção brute-force, sessões revogáveis em tempo real e 15 secções operacionais.
- **Upload por blocos (chunked upload 1,5 MB)** para versões de grande dimensão compatível com `upload_max_filesize = 2M`.
- **Integração segura WordPress (`wp-admin`)** em modo somente-leitura para registo de logins, falhas e logouts sem modificar tabelas internas do WordPress.
- **Relatórios (CSV / PDF), Backups (.SQL / .ZIP), Alertas Inteligentes, Saúde do Sistema, Auditoria e scripts Cron (`cleanup.php`, `reports.php`).**
- **SEO & Desempenho:** Schema.org `SoftwareApplication`, Open Graph, `sitemap.xml`, `robots.txt`, URL canónica 301, compressão Gzip e cache estático.
