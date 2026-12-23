# Plano de ação: Integração com Sentry.io (Issue #162)

## Contexto

A [issue #162](https://github.com/secultce/efomento/issues/162) pede a instalação e configuração do
`sentry/sentry-laravel` para capturar automaticamente exceções não tratadas em produção e, com
contexto adicional, capturar manualmente as `InvalidArgumentException` de negócio (ex.: combinação
inválida de `type`/`phase` em `POST /api/documents`).

Hoje o único tratamento de exceção existe em `bootstrap/app.php`, que apenas converte
`InvalidArgumentException` em resposta HTTP 422 via `$exceptions->render(...)` — não há nenhum
`report()` registrado, nem qualquer integração de monitoramento. Isso deixa o time sem visibilidade
sobre falhas em produção (frequência, stack trace, usuário afetado).

O cenário descrito na issue já existe no código: `DocumentService::create()`
(`app/Services/Documents/DocumentService.php:20`) chama `DocumentTypeRegistry::resolve()`, que lança
`\InvalidArgumentException` quando a combinação `type`/`phase` é inválida
(`app/Services/Documents/DocumentTypeRegistry.php:48`). Essa exceção **não é capturada localmente**
no controller de documentos, então propaga até o handler global em `bootstrap/app.php` — é
exatamente o caminho que o `report()` callback precisa interceptar. Já existe teste cobrindo o 422
(`tests/Feature/Document/DocumentTest.php:311`), que servirá de base para o novo teste de captura no
Sentry.

**Nota à parte** (fora do escopo desta issue, registrada para referência futura): `ProjectStageController`
e `InstallmentController` capturam `InvalidArgumentException` localmente em `try/catch` e nunca deixam
a exceção chegar ao handler global — logo, essas não serão reportadas ao Sentry por este mecanismo.
A issue não pede isso, portanto esses controllers não devem ser alterados nesta implementação.

## Abordagem

### 1. Instalação

```bash
docker compose exec app composer require sentry/sentry-laravel
docker compose exec app php artisan sentry:publish --dsn=<placeholder>
```

O comando `sentry:publish` publica `config/sentry.php` e tenta configurar `bootstrap/app.php`
automaticamente. O resultado deve ser revisado e ajustado manualmente conforme os pontos abaixo, em
vez de confiar cegamente na automação do publish.

### 2. `bootstrap/app.php`

Adicionar a integração do Sentry ao bloco `withExceptions`, mantendo o `render()` já existente:

```php
use Sentry\Laravel\Integration;

->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (InvalidArgumentException $e, Request $request) {
        if ($request->expectsJson()) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    });

    $exceptions->report(function (InvalidArgumentException $e): void {
        \Sentry\captureException($e);
    });

    Integration::handles($exceptions);
})
```

- `Integration::handles($exceptions)` registra a captura automática de qualquer exceção não tratada
  (Cenário 1 da issue), respeitando a lista `internalDontReport` do Laravel (que **já** exclui
  `AuthenticationException` e `ValidationException` por padrão — confirmado em
  `vendor/laravel/framework/.../Handler.php:150`), então não é necessário `dontReport()` extra para
  esses dois casos.
- O `$exceptions->report(...)` específico para `InvalidArgumentException` cobre o Cenário 2,
  permitindo anexar contexto adicional antes de `captureException` se necessário (ex.: tags
  customizadas).

### 3. `config/sentry.php`

- Confirmar/ajustar `dsn` via `env('SENTRY_LARAVEL_DSN')`.
- `send_default_pii => true` — necessário para o Sentry preencher `user.id` automaticamente do
  usuário autenticado (Cenário 3).
- `traces_sample_rate => env('SENTRY_TRACES_SAMPLE_RATE', 0)` — default 0, reforçando que
  `APP_ENV=local` não deve enviar eventos.
- Verificar se a chave `ignore_exceptions` existe na versão publicada do config, ou usar
  `$exceptions->dontReport()` em `bootstrap/app.php` para deixar explícito, conforme pedido nos
  critérios de aceitação da issue.

### 4. `.env.example`

Adicionar:

```
SENTRY_LARAVEL_DSN=
SENTRY_TRACES_SAMPLE_RATE=0
```

### 5. Testes

Escopo: testes de **config/wiring**, sem mock profundo do client Sentry (mais rápido e estável em
CI, sem depender de rede real). Local sugerido: `tests/Feature/Document/DocumentTest.php` (extensão)
ou novo arquivo `tests/Feature/SentryReportingTest.php`.

- `config/sentry.php` resolve `dsn` a partir de `SENTRY_LARAVEL_DSN` e `traces_sample_rate` a partir
  de `SENTRY_TRACES_SAMPLE_RATE` (teste de config, não de rede).
- O `report()` registrado em `bootstrap/app.php` está de fato associado a `InvalidArgumentException`
  — verificável indiretamente checando que a exceção ainda produz a resposta 422 esperada (teste já
  existente em `tests/Feature/Document/DocumentTest.php:311`) e, se o SDK expuser um hook de teste
  leve como `Sentry::getClient()` sem precisar mockar chamadas de rede, usá-lo para confirmar que o
  client foi inicializado quando o DSN está setado.
- Testar que, com `SENTRY_LARAVEL_DSN` vazio (como em `local`/testes), a config resultante não tenta
  enviar eventos, sem precisar simular a chamada HTTP real ao Sentry.

### 6. DSN de teste

Um DSN de teste do Sentry deve ser solicitado/obtido no início da execução (não deve ser versionado
por ser um dado sensível) para configurar o `.env` local e validar manualmente o fluxo de ponta a
ponta.

## Arquivos a alterar

- `composer.json` / `composer.lock` — nova dependência
- `bootstrap/app.php` — registrar `Integration::handles()` e `report()` para `InvalidArgumentException`
- `config/sentry.php` — novo (publicado pelo pacote)
- `.env.example` — novas variáveis
- `tests/Feature/...` — novo teste ou extensão de `DocumentTest.php`

## Verificação

1. `docker compose exec app composer require sentry/sentry-laravel` e conferir `composer.lock`
   atualizado.
2. `docker compose exec app php artisan test --filter=Document` — garantir que o 422 existente
   continua passando.
3. Rodar o(s) novo(s) teste(s) de captura Sentry.
4. `docker compose exec app ./vendor/bin/pint --test` para lint.
5. Validar manualmente: configurar `SENTRY_LARAVEL_DSN` local (apontando para um projeto de teste no
   Sentry) e disparar `POST /api/documents` com combinação inválida via
   `docker compose exec app php artisan tinker` ou pela UI, conferindo que o evento aparece no
   painel do Sentry com `user.id`, método HTTP e URL.
