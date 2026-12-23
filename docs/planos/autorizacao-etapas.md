# Autorização nos Controllers de Etapa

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
class LegalAnalysisController extends Controller
{
    use AuthorizesStage;

    public function index(Project $project): Response
    {
        $this->authorizeStage($project, ProjectStageSlug::ANALISE_JURIDICA);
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
- [ ] `app/Http/Requests/Opening/OpeningUpdateRequest.php` → estender `StageFormRequest`, slug `ABERTURA`
- [ ] `app/Http/Requests/Monitoring/MonitoringStoreRequest.php` → estender `StageFormRequest`, slug `MONITORAMENTO`
- [ ] Form Requests de Payment, Formalization e LegalAnalysis — verificar existência e aplicar

### Passo 3 — Aplicar o trait nos controllers com ações de leitura
- [ ] `LegalAnalysisController::index()` e `serveFile()`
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

Como funciona hoje

canCreateCI (linha 47–49):                                            
const canCreateCI = computed(() => {                                  
return isSuperAdmin.value || canPerform('ci.create');             
});

canPerform('ci.create') em useAuth.js resolve assim:
1. Pega a rota atual (ex: projects.notices.opening.index)
2. Extrai phase = 'opening' (partes[2])
3. Checa se o usuário tem a permissão Spatie opening.ci.create

Portanto, o botão só fica habilitado para quem tem a permissão        
opening.ci.create no banco via Spatie — roles como                    
fomentation/coord_fomentation não recebem essa permissão              
automaticamente.
                                                                        
---                                                                   
Duas opções para corrigir

Opção A — Via banco de dados (Spatie / painel de Grupos)
