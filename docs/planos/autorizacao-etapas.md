# Autorização nos Controllers de Etapa

> **Acompanhamento:** este plano é referência para a issue [#314](https://github.com/secultce/efomento/issues/314) (Autorização dinâmica por etapa nos controllers, RBAC), atribuída a outro membro da equipe e em andamento. A implementação das permissões acontece na #314.

## Situação atual

O pacote `spatie/laravel-permission` já está instalado e configurado:

- `User` usa o trait `HasRoles`
- Papéis e permissões definidos em `database/seeders/PermissionSeeder.php`
- Cada `ProjectStage` tem o campo `responsible_sector` (JSON array de roles) que define quem pode agir naquela etapa
- `ProjectStageService` já valida `$user->hasAnyRole($stage->responsible_sector)` para tramitação (`advance`, `reject`, `return`)

**Lacuna:** os controllers de etapa (`BudgetController`, `PaymentController`, etc.) não têm nenhuma verificação de autorização — qualquer usuário autenticado pode criar/editar orçamentos, pagamentos etc.

---

## Mapeamento etapa → roles

Definido em `app/Observers/ProjectObserver.php` via `responsible_sector`:

| Etapa (slug)       | Controller               | Roles permitidas                                          |
|--------------------|--------------------------|-----------------------------------------------------------|
| `abertura`         | OpeningController        | fomentation, coord_fomentation, super_admin               |
| `analise_juridica` | LegalAnalysisController  | legal_analysis, coord_legal, coord_financial, super_admin |
| `formalizacao`     | FormalizationController  | legal_analysis, coord_legal, super_admin                  |
| `orcamento`        | BudgetController         | budgetary, coord_budgetary, super_admin                   |
| `pagamento`        | PaymentController        | financial, coord_financial, super_admin                   |
| `monitoramento`    | MonitoringController     | monitoring, coord_monitoring, super_admin                 |

---

## Abordagem recomendada: duas camadas

### Por que não middleware nas rotas?

O `responsible_sector` é dinâmico — fica no banco, por projeto. Adicionar `middleware('role:budgetary|coord_budgetary')` nas rotas duplicaria e desincronizaria essa lista. A verificação precisa acontecer **após** o model binding, com acesso ao `Project` da requisição.

---

### Camada 1 — `StageFormRequest` abstrato (cobre ações de escrita)

**Arquivo a criar:** `app/Http/Requests/StageFormRequest.php`

```php
abstract class StageFormRequest extends FormRequest
{
    abstract protected function stageSlug(): ProjectStageSlug;

    public function authorize(): bool
    {
        /** @var Project $project */
        $project = $this->route('project');
        $stage = $project->stages()->firstWhere('slug', $this->stageSlug()->value);

        if (! $stage) {
            return false;
        }

        return auth()->user()->hasAnyRole($stage->responsible_sector);
    }
}
```

> **Projeto sem a linha da etapa:** o acesso é negado de propósito (falha fechada), como já acontece em `ProjectController::userCanActOnStage()`. O repositório não tem migração de dados que crie as etapas de projetos antigos, e o `ProjectObserver` só cria as 7 etapas em projetos novos. Antes do deploy, conferir em homologação e produção:
> ```sql
> SELECT p.id FROM projects p LEFT JOIN project_stages s ON s.project_id = p.id
>   AND s.slug IN ('abertura','analise_juridica','formalizacao','orcamento','pagamento','monitoramento')
> GROUP BY p.id HAVING COUNT(s.id) < 6;
> ```
> Se retornar linhas, criar uma nova migration de dados (nunca editar a migration original).

Cada Form Request de escrita passa a estender `StageFormRequest` e só declara o slug:

```php
// app/Http/Requests/Budget/BudgetStoreRequest.php
class BudgetStoreRequest extends StageFormRequest
{
    protected function stageSlug(): ProjectStageSlug
    {
        return ProjectStageSlug::ORCAMENTO;
    }

    public function rules(): array
    {
        // ... regras de validação (sem alteração)
    }
}
```

---

### Camada 2 — Trait `AuthorizesStage` (cobre ações sem form request)

Para `index`, `show`, `serveFile` e similares que não passam por um Form Request.

**Arquivo a criar:** `app/Http/Controllers/Concerns/AuthorizesStage.php`

```php
trait AuthorizesStage
{
    protected function authorizeStage(Project $project, ProjectStageSlug $slug): void
    {
        $stage = $project->stages()->firstWhere('slug', $slug->value);

        abort_if(
            ! $stage || ! auth()->user()->hasAnyRole($stage->responsible_sector),
            403,
            'Você não tem permissão para acessar esta etapa.'
        );
    }
}
```

Uso no controller:

```php
class BudgetController extends Controller
{
    use AuthorizesStage;

    public function index(Project $project): Response
    {
        $this->authorizeStage($project, ProjectStageSlug::ORCAMENTO);
        // ...
    }
}
```

---

## Fluxo de autorização resultante

**Ações de escrita (store / update):**
```
auth middleware → Form Request authorize() → rules() → controller action
                         │
                   busca ProjectStage
                   hasAnyRole(responsible_sector)?
                   não → 403
```

**Ações de leitura (index / show / serveFile):**
```
auth middleware → controller → authorizeStage() → lógica do controller
                                    │
                              idem à camada 1
                              não → abort(403)
```

---

## Plano de ação

### Passo 1 — Criar as abstrações base
- [ ] Criar `app/Http/Requests/StageFormRequest.php`
- [ ] Criar `app/Http/Controllers/Concerns/AuthorizesStage.php`

### Passo 2 — Aplicar nos Form Requests de escrita
- [ ] `app/Http/Requests/Budget/BudgetStoreRequest.php` → estender `StageFormRequest`, slug `ORCAMENTO`
- [ ] `app/Http/Requests/Budget/BudgetUpdateRequest.php` → estender `StageFormRequest`, slug `ORCAMENTO`
- [ ] `app/Http/Requests/Opening/OpeningUpdateRequest.php` → estender `StageFormRequest`, slug `ABERTURA`, combinando `parent::authorize()` com a restrição atual de natureza da despesa (só Fomento). Hoje o `OpeningUpdateRequest` já restringe a natureza da despesa; sem essa combinação, a herança pode liberar a alteração dessa restrição. Testar as duas, e atualizar `test_opening_tab_requires_a_fomentation_role_only_to_change_the_nature`: hoje ele permite que usuário sem papel altere outros campos da etapa, e passaria a falhar com a mudança.
- [ ] `app/Http/Requests/Monitoring/MonitoringStoreRequest.php` → estender `StageFormRequest`, slug `MONITORAMENTO`
- [ ] Form Requests de Payment, Formalization e LegalAnalysis — verificar existência e aplicar
- [ ] `app/Http/Requests/Diligence/StoreDiligenceMessageRequest.php` → estender `StageFormRequest`; o slug vem do parâmetro `{stage}` (`ProjectStageSlug::tryFrom($this->route('stage'))`, 404 se inválido). Hoje só `monitoramento` tem resolver de etapa (`AppServiceProvider.php:39`); as demais etapas retornam 404. Confirmar com o usuário se algum fiscal sem papel de monitoramento envia diligência.

### Passo 3 — Aplicar o trait nos controllers com ações de leitura
- [ ] `LegalAnalysisController`: não restringir `serveFile()`, porque a visualização da Análise Jurídica é liberada a todos os perfis (`app/Enums/Role.php:37`, `docs/registration_file_extractor.md:11`). `updateFileStatus()` já é protegido no service (`LegalAnalysisService.php:21`).
- [ ] `FormalizationController::destroyFile()` → `AuthorizesStage` com slug `FORMALIZACAO` (ação de escrita sem Form Request)
- [ ] `PaymentController::index()` e `show()` (se existirem)
- [ ] Demais controllers que tiverem ações sem Form Request

### Passo 4 — Testes
```bash
# Rodar suite completa (não deve quebrar)
docker compose exec app php artisan test

# Validar manualmente: usuário sem role budgetary tenta POST /projetos/{id}/orcamento → 403
# Validar manualmente: usuário super_admin → passa normalmente
```

### Fora do escopo desta tarefa
- Mapear permissões granulares (`budget.create`, `budget.edit_own` etc.) para cada role no `PermissionSeeder` — envolve decisão de negócio sobre o que cada papel pode fazer.
