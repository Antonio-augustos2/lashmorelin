# Helena Morelin — Landing Page, Agendamento & Gestão Administrativa

Plataforma web de estética do olhar em **PHP 8+**, **MySQL/MariaDB (InnoDB)**, **HTML5 semântico**, **CSS3 responsivo** e **JavaScript vanilla**, com agendamento em tempo real, prevenção atômica contra conflitos (*double booking*), painel administrativo completo (`/admin`), cupons/campanhas sazonais, depoimentos no portfólio e notificações via **Gmail API**.

## Ordem das Seções Públicas e Identidade

- **Paleta:** lilás, rosa, roxo e tons neutros configurados via variáveis CSS em `assets/css/styles.css` e `assets/css/admin.css`.
- **Logo oficial:** carregada de `BRAND_LOGO_PATH` (padrão `assets/images/logo.jpeg`), exibida no cabeçalho, rodapé e painel `/admin`. Caso o arquivo não exista, um monograma editorial (`HM`) é exibido automaticamente.
- **Ordem de seções e navegação:**
  1. Hero (`#inicio`)
  2. Sobre a profissional + pilares do estúdio (`#sobre`)
  3. Sobre os serviços (`#servicos`)
  4. Galeria de resultados / portfólio com flip 3D para depoimentos e ampliação em modal separado (`#galeria`)
  5. Orientações pré-atendimento (`#experiencia`)
  6. Agendamento em 4 etapas + aplicação de cupons (`#agendamento`)
  7. Localidade com mapa incorporado do Google Maps e link externo em nova aba (`#contato`)

## Regras de Agenda e Negócio

- **Expediente:** Segunda a Sexta `08:00–19:00` (almoço `11:30–12:30`), Sábado `09:00–16:30`, Domingo fechado.
- **Grade de 30 minutos:** todas as durações são validadas no servidor sem arredondamentos silenciosos. Serviços combinados travam todos os blocos consecutivos na tabela `booking_slots` (`UNIQUE KEY uq_slot_date_time`).
- **Reativação de cancelamentos:** feita em transação atômica verificando disponibilidade, expediente, bloqueios manuais e conflitos sem sobrescrever reservas existentes. Agendamentos de datas/horários já passados não são reativados como compromissos futuros (para atendimentos passados realizados, registre um novo horário ou mantenha o histórico concluído).
- **Cupons e Campanhas:** padrão de **1 cupom por reserva (não acumulativo)**. O servidor valida vigência, ativação, pedido mínimo e serviços elegíveis, impede descontos acima do subtotal e grava o retrato financeiro (`subtotal_price`, `discount_amount`, `coupon_code`, `total_price`) em `bookings`.
- **Estética Sazonal (Natal, Páscoa, Halloween e outras):**
  - Configurada por campanha no painel `/admin` (**Cupons & Campanhas**) com data/hora de início e término em `America/Sao_Paulo` ou ativação manual imediata.
  - Regra determinística: o sistema impede períodos/ativações conflitantes entre campanhas visuais ativas. Fora do período ativo, o site retorna à identidade padrão.
  - Controles independentes no painel para **decoração nos cards** (`Desligada`, `Baixa`, `Padrão`) e **animações sazonais** (`Desligada`, `Baixa`, `Padrão`), além de **Pré-visualização** (`?preview_campaign=ID` exclusiva para administradora autenticada, sem publicar para visitantes).
  - Ilustrações vetoriais próprias em `includes/seasonal_assets.php`, estilos escopados em `assets/css/seasonal.css` (`html[data-season="christmas" | "easter" | "halloween" | "june"]`) e animações leves em `assets/js/seasonal.js` com `pointer-events: none`, pausa automática ao ocultar a aba e respeito a `prefers-reduced-motion: reduce`.
- **Depoimentos:** publicados somente quando marcados como autorizados pela cliente (`consent_confirmed`) e publicados (`is_published = 1`); rascunhos não aparecem no site público.

## Banco de Dados e Migrações

- **Instalação nova:** importe `database/schema.sql`.
- **Instalação existente (migração incremental não destrutiva):**
  - Execute via CLI PHP (recomendado, idempotente):
    ```bash
    php database/migrate.php
    ```
  - Ou aplique manualmente na ordem: `database/migrations/2026_12_03_upgrade_v2.sql`, `database/migrations/2026_12_03_seasonal_v3.sql`, `database/migrations/2026_12_10_hybrid_payments_v4.sql` e `database/migrations/2026_12_10_deposit_20_v5.sql`.
  - Para reverter na ordem inversa: `2026_12_10_rollback_v5.sql`, `2026_12_10_rollback_v4.sql`, `2026_12_03_rollback_v3.sql`, `2026_12_03_rollback_v2.sql`.

## Sistema Híbrido de Pagamentos (Sinal Obrigatório de 20% + Saldo de 80%)

- **Regra Obrigatória (Sinal — 20%):**
  - Todo agendamento exige pagamento antecipado de **exatamente 20%** do valor total do serviço (já com eventuais descontos válidos aplicados no backend), **exclusivamente via Pix Efí Bank**.
  - A cliente declara ciência via checkbox obrigatório no checkout de que **não há estorno/devolução do sinal em caso de cancelamento**.
  - O agendamento nasce como `awaiting_payment` (`AGUARDANDO_SINAL`) travando os slots em `booking_slots` durante `EFI_PIX_EXPIRATION_MINUTES` (padrão `15` minutos).
  - Não existe pagamento presencial de sinal nem aprovação manual do sinal no painel `/admin`: a confirmação ocorre exclusivamente após validação pelo webhook `POST /webhooks/efi/pix` com consulta ativa `GET /v2/cob/{txid}` na Efí Bank.
- **Saldo Restante — 80% (no Atendimento):**
  - Após a confirmação legítima do sinal, o agendamento passa a `confirmed` (`CONFIRMADO`) e o saldo restante de **80%** permanece `pending` (`PENDENTE`).
  - No atendimento, a administradora utiliza **Registrar pagamento do saldo** no painel `/admin`, podendo registrar recebimentos integrais ou **parciais** via `Pix`, `Cartão de crédito`, `Cartão de débito` ou `Dinheiro` (impedindo recebimentos acima do saldo devido e preservando intacto o registro do sinal).

## Variáveis de Ambiente (`.env`)

Use `.env.example` como modelo e **nunca versione o `.env` real**:

- **Localização e Marca:**
  - `BRAND_LOGO_PATH=assets/images/logo.jpeg`
  - `STUDIO_ADDRESS="Rua Manoel Vieira Júnior, 922 - Jardim Europa, Ourinhos - SP"`
  - `GOOGLE_MAPS_EMBED_URL=` *(opcional; se vazio, gera embed a partir de `STUDIO_ADDRESS`)*
  - `GOOGLE_MAPS_LINK_URL=` *(opcional; se vazio, gera link de busca no Google Maps)*
- **Integração Gmail API (OAuth2):**
  - `GMAIL_CLIENT_ID`
  - `GMAIL_CLIENT_SECRET`
  - `GMAIL_REFRESH_TOKEN`
  - `GMAIL_REDIRECT_URI` *(ex.: `https://seudominio.com/admin` ou `http://localhost/.../admin`)*
  - `GMAIL_SENDER_EMAIL`
  - `HELENA_NOTIFICATION_EMAIL`

### Como Configurar o Google Cloud / Gmail API

1. Acesse o [Google Cloud Console](https://console.cloud.google.com/) e crie um projeto.
2. Em **APIs e Serviços > Biblioteca**, habilite a **Gmail API**.
3. Em **Tela de permissão OAuth**, configure o app (Externo em modo Teste com o e-mail da Helena como usuário de teste, ou Publicado) e adicione o escopo `https://www.googleapis.com/auth/gmail.send`.
4. Em **Credenciais > Criar credenciais > ID do cliente OAuth** (Aplicativo da Web), adicione em **URIs de redirecionamento autorizados** a URL exata do painel `/admin` (mesma de `GMAIL_REDIRECT_URI`).
5. Coloque `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`, `GMAIL_REDIRECT_URI`, `GMAIL_SENDER_EMAIL` e `HELENA_NOTIFICATION_EMAIL` no `.env`.
6. Acesse `/admin`, abra a aba **Notificações Gmail**, clique em **Conectar / Gerar Refresh Token Google**, autorize a conta e copie o `refresh_token` exibido uma única vez para `GMAIL_REFRESH_TOKEN` no `.env`.
7. Clique em **Enviar E-mail de Teste** na aba **Notificações Gmail** para validar em modo controlado.
   - *Observação:* se a integração não estiver configurada ou a API falhar, os agendamentos, cancelamentos e reativações continuam funcionando normalmente e o status é registrado em `notification_logs` sem expor tokens.

- **Integração Efí Bank API Pix:**
  - `EFI_ENV=homologation` *(ou `production`)*
  - `EFI_CLIENT_ID`, `EFI_CLIENT_SECRET`, `EFI_PIX_KEY`
  - `EFI_CERT_PATH` *(caminho para `.pem` ou `.p12` fora da área pública; `.htaccess` bloqueia `certs/`, `*.p12` e `*.pem`)*
  - `EFI_KEY_PATH`, `EFI_CERT_PASSWORD`, `EFI_CA_BUNDLE_PATH` *(opcionais)*
  - `EFI_PIX_EXPIRATION_MINUTES=15`
  - `EFI_WEBHOOK_SKIP_MTLS=true`, `EFI_WEBHOOK_HMAC_SECRET`, `EFI_WEBHOOK_ALLOWED_IPS` *(opcional, ex.: `34.193.116.226`)*

## Roteiro de Testes e Verificação

Execute a migração e a suíte automatizada de pagamentos híbridos, webhook e concorrência (sem alterar dados de produção) via CLI:

```bash
php database/migrate.php
php tests/payment_suite.php
```

Os cenários cobertos no fluxo do sistema incluem:
1. Ocupação multi-slot por duração e bloqueio de colisão parcial.
2. Rejeição de horários passados, domingos, almoço (`11:30–12:30`), fora de expediente, bloqueios manuais e disputa simultânea (`409 Conflict`).
3. Cancelamento liberando slots, reativação atômica e preservação de reservas concorrentes.
4. Dashboard mensal contabilizando confirmados, concluídos, cancelados, arrecadação efetiva (`payment_status = 'paid'`) e previsão futura separada.
5. Cupons válidos/expirados/inativos/mínimo/elegibilidade com snapshot financeiro persistido.
6. Campanhas sazonais dentro e fora da janela de datas.
7. Depoimentos publicados vs. rascunhos, flip 3D acessível e Lightbox independente.
8. Notificações Gmail idempotentes após commit, sem desfazer reservas em caso de falha.
9. Ordem das 7 seções, mapa incorporado e link externo.
10. Responsividade mobile/tablet/desktop e proteção CSRF/`/admin`.
