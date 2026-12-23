# Novo status "Processos formalizados" — regra, fluxo e plano de ação

## Contexto

A listagem de editais (`resources/js/Pages/Notices/NoticesListPage.vue`) exibe um `status` por edital, calculado hoje em `app/Services/NoticeService.php` com apenas dois valores, baseados unicamente na presença do `nup` do edital:

```php
'status' => $notice->nup ? 'Em abertura de processo' : 'Pendente abertura de processo',
```

Esse `status` **não é uma coluna do banco** — é derivado em tempo real na hora de montar a listagem (ver `docs/` histórico de investigação do fluxo de NUP, se existir, ou o próprio `NoticeService`).

Precisamos de um terceiro estágio: **"Processos formalizados"**, indicando que o(s) projeto(s) vinculados ao edital já avançaram até a etapa de pagamento.

## Regra de negócio

O status de um `Notice` passa a ter 3 valores possíveis, avaliados nesta ordem de precedência:

| # | Condição | Status |
|---|----------|--------|
| 1 | `notice.nup` vazio | **Pendente abertura de processo** |
| 2 | `notice.nup` preenchido, mas **nem todos** os projetos do edital têm a etapa `pagamento` com status `em_andamento` | **Em abertura de processo** |
| 3 | `notice.nup` preenchido **e todos** os projetos do edital (deve haver ao menos 1) têm a etapa `pagamento` com status `em_andamento` | **Processos formalizados** |

Pontos de atenção na regra:
- É "**todos** os projetos", não "ao menos um" — se dois projetos existem e só um está com `pagamento em_andamento`, o edital continua em "Em abertura de processo".
- Edital **sem nenhum projeto vinculado** nunca deve cair em "Processos formalizados" por vacuidade lógica (`Collection::every()` em coleção vazia retorna `true` — precisa ser tratado explicitamente).
- A etapa `pagamento` corresponde ao enum `App\Enums\ProjectStageSlug::PAGAMENTO`; o status `em_andamento` corresponde a `App\Enums\ProjectStageStatus::EM_ANDAMENTO`.

## Fluxo

```
Notice sem nup
   → status = "Pendente abertura de processo"

Usuário preenche nup via NupDialog (PATCH /notices/{id})
   → status = "Em abertura de processo"
   (mesmo que já existam projetos, enquanto a etapa "pagamento"
    de todos eles não estiver em_andamento)

Projeto(s) do edital avançam etapas: Abertura → Análise Jurídica →
Formalização → Orçamento → Pagamento
   quando TODOS os projetos do edital tiverem
   ProjectStage(slug=pagamento, status=em_andamento)
   → status = "Processos formalizados"
```

## Modelo de dados envolvido (já existente, sem alterações de schema)

- `Notice::projects()` — `HasMany<Project>` (`app/Models/Notice.php`)
- `Project::stages()` — `HasMany<ProjectStage>` ordenado por `order` (`app/Models/Project.php`)
- `ProjectStage.slug` — enum `ProjectStageSlug` (`abertura`, `analise_juridica`, `formalizacao`, `orcamento`, `pagamento`, `monitoramento`, `prestacao_de_contas`)
- `ProjectStage.status` — enum `ProjectStageStatus` (`pendente`, `em_andamento`, `aprovado`, `rejeitado`, `bloqueado`)

Padrão de consulta já usado no projeto para esse tipo de checagem (`app/Models/Project.php:90-106`, `scopeFilterPhase`, e `app/Http/Controllers/ProjectController.php:60-77`):

```php
$query->whereHas('stages', function ($q) use ($stage) {
    $q->where('slug', $stage)
        ->where('status', ProjectStageStatus::EM_ANDAMENTO);
});
```

Vamos reaproveitar essa mesma lógica de checagem de etapa/status, aplicada a partir do `Notice` (via `projects.stages`), em vez de criar uma abordagem nova.

## Plano de ação para implementação

### 1. Backend — `app/Services/NoticeService.php`

- [ ] Em `getNoticesForDashboard()`, eager-load a relação necessária para evitar N+1:
  ```php
  Notice::query()
      ->with(['projects.stages'])
      ->when($search, ...)
  ```
- [ ] Extrair o cálculo de status para um método privado `resolveStatus(Notice $notice): string`:
  ```php
  private function resolveStatus(Notice $notice): string
  {
      if (! $notice->nup) {
          return 'Pendente abertura de processo';
      }

      $todosEmPagamento = $notice->projects->isNotEmpty()
          && $notice->projects->every(
              fn (Project $project) => $project->stages->contains(
                  fn (ProjectStage $stage) => $stage->slug === ProjectStageSlug::PAGAMENTO
                      && $stage->status === ProjectStageStatus::EM_ANDAMENTO
              )
          );

      return $todosEmPagamento
          ? 'Processos formalizados'
          : 'Em abertura de processo';
  }
  ```
- [ ] Substituir a linha do `map()` por `'status' => $this->resolveStatus($notice)`.
- [ ] Importar `App\Enums\ProjectStageSlug`, `App\Enums\ProjectStageStatus`, `App\Models\Project`, `App\Models\ProjectStage`.

### 2. Frontend — `resources/js/Pages/Notices/NoticesListPage.vue`

- [ ] Adicionar `'Processos formalizados'` ao array `statusOptions` (linha ~64) para o filtro do dropdown reconhecer o novo valor.
- [ ] (Opcional, avaliar com o usuário) Diferenciar visualmente o badge por status — hoje `.status-badge`/`.status-dot` usam cor fixa (`#bbdefb`/`#1565c0`) independente do valor. Se desejado, aplicar `:class` condicional em `item.status`.
- [ ] Os mocks de exemplo (linhas ~28-56) usam status fixo — são apenas placeholders de demonstração, não requerem alteração salvo pedido explícito.

### 3. Testes

- [ ] Criar teste de feature, ex. `tests/Feature/NoticeStatusTest.php`, cobrindo:
  - Edital sem `nup` → "Pendente abertura de processo"
  - Edital com `nup`, sem projetos → "Em abertura de processo"
  - Edital com `nup`, 1 projeto com `pagamento` em `em_andamento` → "Processos formalizados"
  - Edital com `nup`, 2 projetos, só 1 com `pagamento em_andamento` → "Em abertura de processo"

### 4. Verificação manual

- [ ] `docker compose exec app php artisan test --filter=Notice`
- [ ] Rodar `docker compose exec app ./vendor/bin/pint` e `docker compose exec vite npx eslint resources/js --fix` nos arquivos alterados
- [ ] Testar na UI (`/editais`): criar cenários dos 3 status e confirmar exibição e filtro corretos
