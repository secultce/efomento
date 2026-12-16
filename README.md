# e-Fomento

[![codecov](https://codecov.io/gh/secultce/efomento/graph/badge.svg?token=B8H2FVK1PN)](https://codecov.io/gh/secultce/efomento)

Sistema web de gerenciamento de processos de fomento cultural da **Secretaria da Cultura do Ceará (SECULT-CE)**, construído em Laravel 13.

Substitui a planilha compartilhada "Planilão" por um fluxo digital estruturado, seguro e auditável para acompanhar editais culturais pós-seleção no Mapa Cultural do Ceará. Gerencia o ciclo completo de projetos aprovados em editais (ex: Ciclo Cearense Carnavalesco, PNAB), desde a abertura do processo até o pagamento final e monitoramento.

## Stack Tecnológica

| Camada                 | Tecnologia                                      |
|------------------------|--------------------------------------------------|
| Backend                | Laravel 13 (PHP 8.3+)                           |
| Banco de dados         | PostgreSQL (JSONB para campos flexíveis)         |
| Admin interno          | Filament PHP (acesso direto aos models)          |
| Frontend usuário final | Vue.js + Vuetify + Tailwind CSS (via API RESTful)|
| Autenticação           | Laravel Breeze                                   |
| Build                  | Vite 7, Node.js                                  |
| Testes                 | PHPUnit 11 (PostgreSQL 16)                       |
| Lint                   | Laravel Pint                                     |
| Infra                  | Docker (PHP-FPM, Nginx, PostgreSQL, Vite)        |

## Funcionalidades

### Importação de Dados
- Importação inicial de projetos/agentes via API do Mapa Cultural do Ceará
- Sincronização sob demanda (refresh) com resiliência — sistema funciona offline se a API estiver indisponível

#### Google Sheets pela interface

Usuários `super_admin` podem abrir **Sincronizar Planilha** no menu do avatar, abaixo de **Minha conta**.
Informe o link ou ID de uma planilha pública e o usuário responsável (pré-selecionado com o usuário autenticado).
Assim como no comando Artisan, o edital é identificado pelos dados da planilha. O ID interno de um edital no
e-fomento é opcional e serve apenas como fallback; não deve ser confundido com o ID do edital no Mapas.

A importação executa **Abertura → Formalização → Orçamento → Pagamento** em segundo plano, sempre incluindo
arquivos e fichas de inscrição. O usuário que iniciou a importação recebe uma notificação com as contagens
por aba ou as abas que falharam. Arquivos e fichas continuam nas filas próprias após a importação das abas.
Os workers das filas `default`, `details` e `files` devem estar ativos (`efomento-queue` e `efomento-queue-files`
no Docker Compose). Após atualizar o código, recarregue os workers e atualize o cache de rotas conforme o deploy.

### Workflow Multi-Etapas
Fluxo sequencial com etapas dedicadas por setor:

| Etapa                  | Model           | Setor Responsável | Escopo                                              |
|------------------------|-----------------|-------------------|------------------------------------------------------|
| **Abertura**           | `Opening`       | C. Finalística    | Dados do agente, endereço, documentos, dados bancários, parcelas |
| **Análise Jurídica**   | `LegalAnalysis` | ASJUR             | Regularidade, certidões, impedimentos, pareceres     |
| **Formalização**       | `Formalization` | —                 | Formalização contratual, número do contrato          |
| **Orçamento**          | `Budget`        | CODIP             | Definição de parcelas, valores, cronograma           |
| **Pagamento**          | `Payment`       | CEGEF             | Comprovantes, liberações                             |
| **Monitoramento**      | `Monitoring`    | —                 | Prestação de contas                                  |

- Cada setor edita apenas sua etapa
- Etapa só avança após aprovação da anterior
- Histórico de alterações e auditoria em todos os campos críticos

### Administração (Filament)
- Cadastro de editais, usuários, permissões e configurações
- Painel de gestão e suporte operacional para equipe técnica

### Interface do Usuário Final (Vue.js)
- Telas de acompanhamento e preenchimento de etapas
- Layout definido pelo time de UX/UI
- Comunicação exclusiva via API RESTful

<div style="display:none">
## Modelo de Dados

```
Notice (edital cultural)
└── Registration (inscrição/projeto — entidade raiz do fluxo)
    ├── Opening              (Abertura — C. Finalística)
    │   └── OpeningSupervisor  (Fiscal atribuído à abertura — pivot user ↔ opening)
    ├── LegalAnalysis        (Análise Jurídica — ASJUR)
    ├── Formalization        (Formalização)
    ├── Budget               (Orçamento — CODIP)
    ├── Payment              (Pagamento — CEGEF)
    └── Monitoring           (Monitoramento/Prestação de Contas)
```
## Diagramas
- Para uso do PlantUml poderá ter que instalar o executável dot.exe na sua máquina o instalar no linux e configurar o 
caminho do Ubuntu que é '/usr/bin/dot'. A instalação é com `sudo apt install graphviz`

</div>

## Como Rodar

### Pré-requisitos
- Docker e Docker Compose

### Subir o projeto

```bash
docker compose up -d
```

Isso inicia automaticamente:

| Container              | Descrição                                     | Porta          |
|------------------------|-----------------------------------------------|----------------|
| efomento-postgres      | PostgreSQL 16 com health check                | 5433 (host)    |
| efomento-app           | PHP-FPM com OPcache + caches Laravel          | 9000 (interno) |
| efomento-vite          | Vite dev server com HMR                       | 5173           |
| efomento-nginx         | Proxy reverso                                 | 8080           |
| efomento-reverb        | Servidor WebSocket para notificações          | 8081           |
| efomento-queue         | Worker de filas (high/medium/details/default) | —              |
| efomento-queue-files   | Worker de filas (files)                       | —              |
| efomento-scheduler     | Laravel scheduler                             | —              |
| efomento-greenmail     | Servidor SMTP/IMAP local (e-mail de teste)    | —              |
| efomento-roundcube     | Webmail para visualizar e-mails de teste      | 8026           |

Acesse: **http://localhost:8080**

### Idioma das mensagens

O idioma padrão é português brasileiro (`pt_BR`). Em ambientes já instalados,
configure `APP_LOCALE=pt_BR` e `APP_FALLBACK_LOCALE=pt_BR` no `.env` e execute
`php artisan config:clear` (ou `php artisan config:cache` no deploy) para aplicar
a alteração. Reinicie os workers de fila para que também usem o novo idioma.

Os nomes dos campos nas mensagens de validação ficam em
`lang/pt_BR/validation.php`, na chave `attributes`, incluindo os campos aninhados.

### Comandos úteis

Os testes usam o banco PostgreSQL separado `efomento_testing`, configurado em
`.env.testing` e fixado em `phpunit.xml`. Com o serviço `postgres` iniciado,
crie esse banco uma vez com `docker compose exec postgres createdb -U efomento efomento_testing`.
As migrations dos testes também habilitam a extensão `unaccent`, usada nas buscas.

```bash
# Migrations
docker compose exec app php artisan migrate

# Testes
docker compose exec app php artisan test

# Teste específico
docker compose exec app php artisan test --filter=NomeDoTeste

# Lint (code style)
docker compose exec app ./vendor/bin/pint

# Artisan / Composer / npm
docker compose exec app php artisan <comando>
docker compose exec app composer <comando>
docker compose exec app npm <comando>
docker exec efomento-app composer require laravel/breeze --dev
docker exec efomento-app php artisan migrate:fresh --seed
docker exec efomento-app php artisan db:seed --class=PermissionSeeder

# Forcar Sincronismo dos editais (obrigatório na implantação após a migration de `use_agent_relation_institution` para classificar editais existentes; editais fora da carga permanecem sem classificação)
docker compose exec app php artisan tinker  --execute="SyncNoticesJob::dispatch()"

# Importação de dados via Google Sheets (Abertura, Formalização, Orçamento, Pagamento)
docker compose exec app php artisan app:import-google-sheets <spreadsheet-id> --user-id=<user_id>
# Importar apenas a aba de Orçamento
docker compose exec app php artisan app:import-google-sheets <spreadsheet-id> --aba=Orçamento --user-id=<user_id>
```

O comando `php artisan db:seed` (inclusive via `migrate:fresh --seed`) respeita
`SEED_MODE`:

| Valor | Dados criados |
|-------|---------------|
| `none` | Nenhum (padrao) |
| `users` | Seeders comuns, permissoes, perfis e usuarios |
| `all` | Seeders comuns e todos os dados de desenvolvimento |

Os seeders comuns sao definidos em `config/seeding.php` (`common`) e incluem o catalogo de bancos. O modo `none` nao executa esses seeders.

Depois de alterar `SEED_MODE` em um ambiente com configuracao em cache, execute
`php artisan config:clear` antes de rodar o seeder.

### Acessos locais

| Serviço       | URL / Host             |
|---------------|------------------------|
| App           | http://localhost:8080  |
| Reverb        | ws://localhost:8081    |
| Vite HMR      | http://localhost:5173  |
| PostgreSQL    | localhost:5433         |
| Webmail       | http://localhost:8026  |

### Verificação de acesso por email

O login exige senha e um código de 6 dígitos enviado ao email da conta. O código expira em 5 minutos, é de uso único e fica armazenado como hash no cache. Há limite de 5 tentativas por conta em 10 minutos e intervalo de 60 segundos entre envios. Reenviar invalida o código anterior daquela sessão; alterar email ou senha também invalida a solicitação.

O envio reutiliza `config/mail.php` e as variáveis `MAIL_*` existentes, com jobs criptografados na fila `high`. Mantenha um worker consumindo essa fila (por exemplo, `php artisan queue:work --queue=high,medium,details,default`). O prazo começa na solicitação, não na entrega; monitore atrasos e falhas de envio. Configure um mailer que entregue emails no ambiente de produção; `log` e `array` não entregam mensagens. Localmente, a estrutura Greenmail/Roundcube existente pode receber os códigos.

Use cache persistente com suporte a locks (por exemplo, `database` ou `redis`), compartilhado entre instâncias, e sessões persistentes. Execute as migrations para criar a tabela `trusted_devices`. Não use sessões em cookies: as rotas de login usam bloqueio de sessão para serializar verificação, reenvio e cancelamento. Ao publicar, atualize o build do frontend e o cache de rotas com o fluxo habitual de deploy. Sessões já abertas continuam válidas; novos logins exigem o código e cookies antigos de “lembrar de mim” não permitem entrar pela interface web.

A opção “Confiar neste dispositivo” dispensa o código por 30 dias após uma verificação bem-sucedida, mas sempre exige a senha. A validade não se estende com o uso. O cookie é criptografado, HttpOnly, SameSite=Lax e Secure em produção; use HTTPS. Os tokens são vinculados ao email e à senha atuais. Trocas e redefinições de senha removem os dispositivos e registram a revogação na auditoria sem armazenar tokens ou senhas. Alterar a senha pelo perfil exige a senha atual.

Os parâmetros ficam em `config/two_factor.php`. Ao atualizar esta implementação, desafios pendentes antigos e cookies de confiança emitidos antes da vinculação às credenciais deixam de funcionar; o usuário deve entrar novamente e confirmar um novo código.

Validação automatizada: `php artisan test tests/Feature/Auth`.

## Arquitetura

### Duas camadas de interface
- **Vue.js + Vuetify + Tailwind** → interface do usuário final. Consome API RESTful.

### Padrões de Projeto
- **MVC** — Resource Controllers + Eloquent Models + Blade (Filament) / Vue (frontend)
- **Service Layer** — lógica de negócio isolada em Services
- **Observers** — cálculos automáticos e side effects
- **Form Requests** — validação centralizada
- **API Resources** — transformação de dados para o frontend Vue

## Licença

Projeto interno da SECULT-CE. Uso restrito.
