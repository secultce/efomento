# Tratamento de erros no e-Fomento

Guia de referência para o time técnico sobre como lançar, capturar e exibir erros no projeto. Documenta o padrão em vigor — não é um plano de implementação (esse é `docs/erros_plan.md`, mantido como registro histórico da decisão e checklist de migração).

## Visão geral

Duas fronteiras claras, sem uma classe de exceção por regra de negócio:

- **Erro de domínio** — o usuário entende a causa e pode agir (etapa bloqueada, limite atingido, permissão de negócio). Mensagem pronta em português para exibir direto na tela.
- **Erro técnico/de integração** — falha de infraestrutura ou serviço externo (Google Sheets, Mapas Cultural, qualquer chamada HTTP de terceiro). É logado com detalhe técnico, mas o usuário vê uma mensagem genérica.

`ValidationException` e `AuthorizationException` do Laravel **não fazem parte dessa hierarquia** — continuam com o comportamento nativo (`form.errors` do Inertia via `withErrors()`), porque os 22 `FormRequests` do projeto já dependem disso e o fluxo já é testado.

## Backend — hierarquia `App\Exceptions`

```
app/Exceptions/
├── AppException.php                      (abstract base)
├── Domain/
│   ├── BusinessRuleException.php         (regra de negócio genérica)
│   ├── StageTransitionException.php      (regra de tramitação de etapa)
│   └── DomainAuthorizationException.php  (autorização de negócio, distinta de Policy/Gate)
└── Integration/
    └── ExternalServiceException.php      (Google Sheets, Mapas Cultural, etc.)
```

### `AppException` (base)

```php
abstract class AppException extends \RuntimeException
{
    public function __construct(
        string $userMessage,
        private readonly int $httpStatus = 422,
        private readonly array $context = [],
        ?\Throwable $previous = null,
    ) {}

    public function getHttpStatus(): int;
    public function context(): array;      // dados extras para log/Sentry, não vão pro usuário
    public function shouldReport(): bool;  // true por padrão — override para false em erro de fluxo esperado
}
```

### Qual subclasse usar

| Subclasse | Quando usar | HTTP status |
|---|---|---|
| `Domain\BusinessRuleException` | Substituto direto de `\InvalidArgumentException` genérica. Regra de negócio sem necessidade de dados estruturados extras. | 422 (default) |
| `Domain\StageTransitionException` | Regra de tramitação de etapa (`ProjectStage`). Tem `shouldReport()` retornando `false` no caso `invalidStatus()` — erro de fluxo esperado, não deve virar ruído no Sentry. | 422 |
| `Domain\DomainAuthorizationException` | Autorização de **negócio** (ex.: "só o fiscal titular pode..."), diferente de Policy/Gate do Laravel. `httpStatus` fixo em 403 no construtor. | 403 |
| `Integration\ExternalServiceException` | Qualquer falha de serviço externo. Use `::unavailable($service, $previous)` quando há uma exception técnica original (Guzzle `RequestException`/`ConnectionException`) para envolver; use `::fromFailedResponse($service, $message, $context)` quando a falha vem de `$response->failed()` sem exception (ex.: API respondeu 4xx/5xx sem lançar). | 503 |

**Não criar subclasse nova por regra pequena.** PHP não tem checked exceptions, então granularidade por classe não compensa a manutenção — a granularidade real fica na mensagem e em `context()`.

### Exemplo real — `app/Services/ProjectStageService.php`

```php
public function advance(ProjectStage $stage, User $user): ?ProjectStage
{
    if ($stage->status !== ProjectStageStatus::EM_ANDAMENTO) {
        throw new StageTransitionException(
            'A etapa precisa estar em andamento para ser aprovada.'
        );
    }

    $this->ensureUserHasRole($stage, $user, 'Você não tem permissão para tramitar esta etapa.');
    // ...
}

private function ensureUserHasRole(ProjectStage $stage, User $user, string $message): void
{
    if (! $user->hasAnyRole($stage->responsible_sector)) {
        throw new DomainAuthorizationException($message);
    }
}
```

### Exemplo real — envolvendo falha de integração (`app/Services/GoogleSheetsService.php`)

```php
try {
    $response = Http::get($url);
} catch (RequestException|ConnectionException $e) {
    throw ExternalServiceException::unavailable('Google Sheets', $e);
}
```

A exception técnica original (`$e`) fica em `$previous` — aparece no Sentry com o stack trace completo, mas o usuário só vê "Não foi possível se comunicar com Google Sheets. Tente novamente em instantes."

### Handler central — `bootstrap/app.php`

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->reportable(fn (AppException $e) => $e->shouldReport());

    $exceptions->render(function (AppException $e, Request $request) {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => class_basename($e),
            ], $e->getHttpStatus());
        }

        return back()->withErrors(['message' => $e->getMessage()]);
    });

    Integration::handles($exceptions); // Sentry — cobre tudo que não for AppException
})
```

Qualquer `AppException` lançada em um Service ou Controller é resolvida automaticamente aqui — **não é preciso capturar de novo no Controller**. `reportable()` chama `shouldReport()` de cada instância, então uma `StageTransitionException::invalidStatus()` não polui o Sentry, mas uma `ExternalServiceException` sim (herda o `shouldReport() = true` da base).

### Controllers ficam finos

Antes (padrão antigo, não usar mais):

```php
public function advance(Request $request, Project $project, ProjectStage $stage)
{
    try {
        $nextStage = $this->stageService->advance($stage, $request->user());
        // ...
    } catch (ValidationException $e) { /* ... */
    } catch (AuthorizationException $e) { /* ... */
    } catch (\InvalidArgumentException $e) { report($e); /* ... */
    } catch (\Throwable $e) { /* ... */ }
}
```

Depois (padrão atual — `app/Http/Controllers/ProjectStageController.php::advance`):

```php
public function advance(Request $request, Project $project, ProjectStage $stage)
{
    $stage->load('project');

    $nextStage = $this->stageService->advance($stage, $request->user());

    $this->notificationService->notifyStageAdvanced($stage, $nextStage, $request->user());

    return back()->with('success', 'Processo tramitado com sucesso!');
}
```

Nenhum `try/catch`. O Handler central resolve. `ValidationException` continua propagando nativamente (Inertia já trata).

**Exceção documentada a essa regra**: `ProjectStageController::return()` mantém um `catch (AppException $e)` próprio, porque `ReturnProcessModal.vue` no frontend já depende do contrato `back()->with('error', ...)` (flash de sessão), não de `withErrors()`. Só replique esse padrão se a tela de destino já tiver essa mesma dependência — não é o padrão default.

```php
public function return(ReturnStageRequest $request, Project $project, ProjectStage $stage)
{
    try {
        $this->stageService->returnStage($stage, $request->validated('reason'), $request->user());
        // ...
        return back()->with('success', 'O processo foi devolvido aos responsáveis!');
    } catch (AppException $e) {
        if ($e->shouldReport()) {
            report($e);
        }

        return back()->with('error', $e->getMessage());
    }
}
```

### Checklist ao adicionar uma regra que pode falhar

1. A falha é regra de negócio ou autorização de negócio? → `BusinessRuleException`, `StageTransitionException` ou `DomainAuthorizationException`.
2. A falha vem de uma integração externa (HTTP, API de terceiro)? → capturar a exception técnica e envolver em `ExternalServiceException`.
3. Nunca lançar `\InvalidArgumentException`/`\Exception`/`\RuntimeException` genérica para um erro que o usuário vai ver.
4. Não adicionar `try/catch` no Controller — deixe o Handler central resolver.
5. `shouldReport()` só deve ser `false` para erro de fluxo esperado (usuário tentou algo fora de ordem), nunca para esconder um bug real.

## Frontend

### Estado atual

Ainda não existe um composable central de tratamento de erro. Cada Tab trata o `onError` do Inertia inline, como em `resources/js/Pages/ProjectDetails/Partials/Tabs/FormalizationTab.vue`:

```js
onError: (errors) => {
    const details = Object.values(errors).flat().filter(Boolean).join(', ');

    const message = details
        ? `Ocorreu um erro ao salvar a formalização. ${details}`
        : 'Ocorreu um erro ao salvar a formalização.';

    showSnackbar(message, 'error');
},
```

Use esse padrão (extrair mensagem de `errors` + `showSnackbar`) em telas novas até o composable central existir.

### Padrão planejado — `useErrorHandler.js`

Definido em `docs/erros_plan.md` (seção 4), ainda **não implementado**. Quando existir, vai centralizar essa extração:

```js
// resources/js/Composables/useErrorHandler.js
export function useErrorHandler() {
    const { showSnackbar } = useSnackbar();

    function handleInertiaError(errors, fallback = 'Ocorreu um erro. Tente novamente.') { /* ... */ }
    function handleAxiosError(error, fallback = 'Ocorreu um erro. Tente novamente.') { /* ... */ }

    return { handleInertiaError, handleAxiosError };
}
```

- `handleInertiaError` — para `onError` de `useForm`/`router` do Inertia.
- `handleAxiosError` — para `catch` de chamada axios direta (ex.: `useLegalAnalysis.js`), também dispara `Sentry.captureException` em produção quando `@sentry/vue` estiver instalado.

Antes de criar esse composable numa tarefa isolada, confirme com `find resources/js/Composables -iname "*error*"` — se alguém já tiver implementado, use-o em vez de duplicar.

## Erros que ficam fora dessa hierarquia (intencional)

- `ValidationException`/`AuthorizationException` do Laravel — comportamento nativo do Inertia (`form.errors`), não mexer.
- Validação de campo (422) via `form.errors.<campo>` + `error-messages` do Vuetify — já funciona bem, fora de escopo.
- Sondas internas que engolem exceção por design (ex.: `PUMLGeneratorService::getModelRelations`, `SpreadsheetImportService::parseDate`) — comportamento interno, não relacionado a UX de erro do usuário.
- Degradação aceitável já reportada via `report($e)` sem bloquear o fluxo (ex.: falha de upload de avatar em `UserService::create`).

## Verificação ao mexer em tratamento de erro

```bash
docker compose exec app php artisan test --filter=ProjectStage
docker compose exec vite npx eslint resources/js --fix
```

- Testar manualmente um cenário de erro de tramitação (etapa bloqueada) e confirmar que a mensagem via `back()->withErrors()` é a esperada.
- Conferir no painel Sentry que a captura automática (`Integration::handles`) continua registrando erros técnicos, e que exceptions com `shouldReport() = false` não aparecem lá.

## Referências

- `docs/erros_plan.md` — diagnóstico original, decisão completa e checklist de migração (seção 3.2 tem o status real, controller a controller/service a service).
- `.claude/skills/tratamento-erros/SKILL.md` — versão operacional deste guia para uso com Claude Code.
