# Manual de Administração — RotinaBoot Ultimate

**Acesso:** `https://rotinaboot.calculorotina.com/painel.php` (exclusivo ao IP público `176.78.194.8`).

## 1. Primeiro Acesso e Segurança
1. Introduza o utilizador (`rotina` ou `pedro@calculorotina.com`) e a palavra-passe inicial (`m*gPr1`).
2. Opcionalmente, expanda *"Identificação voluntária da estação de trabalho"* para registar o nome do computador e IP privado LAN na sessão ativa (nunca inventados pelo sistema).
3. No primeiro login, o sistema obriga a definir uma nova palavra-passe segura (mínimo 8 caracteres com maiúsculas, minúsculas e números).
4. Após 5 tentativas falhadas, o IP/conta é bloqueado automaticamente durante 15 minutos e é emitido um alerta inteligente.

## 2. Secções do Menu Lateral (15 módulos)
1. **Dashboard:** KPIs globais (visitas totais/hoje/7d/30d, visitantes únicos, downloads Windows/macOS, taxa de conversão), alertas inteligentes e gráficos Chart.js com filtro de período (`Hoje`, `7d`, `30d`, `90d`, `Este ano`, `Personalizado`).
2. **Estatísticas:** Gráficos por sistema operativo e navegador + exportação direta em **CSV** e **Relatórios Diário/Semanal/Mensal em PDF**.
3. **Visitas:** Tabela pesquisável e paginada de todas as visitas (com exclusão de bots, deduplicação 30 min e respeito pelo consentimento analítico RGPD).
4. **Downloads:** Histórico detalhado diferenciando pedidos `initiated`, transferências efetivamente `completed` e transferências `aborted`.
5. **Gestão de versões:** Carregamento de novas versões Windows e macOS via **upload por blocos (1,5 MB)**, validação binária automática, cálculo SHA-256, ativação/substituição de versão pública, pausa de downloads e verificação de integridade on-demand.
6. **Sessões ativas:** Tabela em tempo real (auto-atualização a cada 20s) com ações para terminar sessão individual, revogar sessões suspeitas ou encerrar todas as outras sessões.
7. **Histórico de logins:** Auditoria de autenticações bem-sucedidas, falhadas, logouts e alterações de password (Painel + WordPress).
8. **WordPress:** Monitorização somente-leitura de eventos `wp_login`, `wp_login_failed` e `wp_logout` do `wp-admin`.
9. **Mensagens de contacto:** Caixa de entrada com pesquisa, filtros por estado (`Nova`, `Em tratamento`, `Respondida`) e data, estado de entrega SMTP e exportação CSV.
10. **Segurança:** Saúde do sistema (BD, SMTP, PHP, disco, downloads, cron) + alertas e eventos de segurança com resolução.
11. **Configurações:** Edição de contactos, MB WAY, IBAN, versão da política de privacidade/cookies, retenção de backups, IPs permitidos e credenciais SMTP (guardadas fora de `public_html`) com botão de teste SMTP.
12. **Utilizadores:** Criação de contas administrativas, desbloqueio de contas bloqueadas por brute-force, ativação/desativação e alteração da própria palavra-passe.
13. **Logs do sistema:** Auditoria completa de ações administrativas (`rb_audit_logs`) e visualização dos logs privados (`security.log`, `smtp.log`).
14. **Backup:** Criação imediata de backup SQL ou ZIP completo (BD + configuração sanitizada), download e eliminação com política de retenção automática.
15. **Terminar sessão:** Encerramento seguro da sessão PHP e atualização do registo em `rb_admin_sessions`.
