# Novo status "Processos formalizados" — regra, fluxo e plano de ação

> **Status:** implementado (#349), com teste em `tests/Feature/NoticeStatusTest.php`. A seção "Regra de negócio" descreve a regra vigente. O trecho de "Contexto" mostra o código anterior.

## Contexto

A listagem de editais (`resources/js/Pages/Notices/NoticesListPage.vue`) exibe um `status` por edital. Antes da mudança, ele era calculado em `app/Services/NoticeService.php` só com base no `nup` do edital:

```php
'status' => $notice->nup ? 'Em abertura de processo' : 'Pendente abertura de processo',
```

Esse `status` **não é uma coluna do banco**: é derivado na hora de montar a listagem.

Foi adicionado um terceiro estágio, **"Processos formalizados"**, para editais cujos projetos já concluíram o pagamento.

## Regra de negócio

O status de um `Notice` tem 3 valores possíveis, avaliados nesta ordem:

| # | Condição | Status |
|---|----------|--------|
| 1 | `notice.nup` vazio | **Pendente de abertura** |
| 2 | `notice.nup` preenchido, mas **nem todos** os projetos concluíram o pagamento (ou não há projetos) | **Processos em andamento** |
| 3 | `notice.nup` preenchido **e todos** os projetos (ao menos 1) concluíram o pagamento | **Processos formalizados** |

Pontos de atenção:
- É "**todos** os projetos", não "ao menos um". Com dois projetos, se só um concluiu o pagamento, o edital continua em "Processos em andamento".
- Edital **sem projetos** nunca fica em "Processos formalizados". `Collection::every()` retorna `true` em coleção vazia, por isso a checagem usa `isNotEmpty()` antes.
- **Pagamento concluído** é o critério de `Project::hasCompletedPayment()` (`app/Models/Project.php`). Um projeto conta como pago quando vale qualquer um destes casos:
  - `current_installment_cycle > 1`;
  - a etapa `pagamento` está `aprovado`;
  - a etapa `monitoramento` ou `prestacao_de_contas` está diferente de `pendente`.
- A etapa `pagamento` `em_andamento` **não formaliza** o edital.
- Reiniciar o ciclo de parcelas não desfaz a formalização.

## Fluxo

```
Notice sem nup
   → "Pendente de abertura"

Usuário preenche nup via NupDialog (PATCH /notices/{id})
   → "Processos em andamento"
   (enquanto nem todos os projetos tiverem concluído o pagamento)

Projetos do edital avançam as etapas até concluir o pagamento
   quando TODOS os projetos satisfazem Project::hasCompletedPayment()
   → "Processos formalizados"
```

## Modelo de dados envolvido (sem alterações de schema)

- `Notice::projects()` — `HasMany<Project>` (`app/Models/Notice.php`)
- `Project::stages()` — `HasMany<ProjectStage>` ordenado por `order` (`app/Models/Project.php`)
- `ProjectStage.slug` — enum `ProjectStageSlug` (`abertura`, `analise_juridica`, `formalizacao`, `orcamento`, `pagamento`, `monitoramento`, `prestacao_de_contas`)
- `ProjectStage.status` — enum `ProjectStageStatus` (`pendente`, `em_andamento`, `aprovado`, `rejeitado`, `bloqueado`)

A checagem usa `Project::hasCompletedPayment()`, não uma consulta direta ao status `em_andamento` da etapa.

## Plano de ação (histórico)

### 1. Backend — `app/Services/NoticeService.php`

- [ ] Em `getNoticesForDashboard()`, eager-load para evitar N+1:
  ```php
  Notice::query()
      ->with(['projects.stages'])
      ->when($search, ...)
  ```
- [ ] Método privado `resolveStatus(Notice $notice): string`:
  ```php
  private function resolveStatus(Notice $notice): string
  {
      if (! $notice->nup) {
          return 'Pendente de abertura';
      }

      $todosFormalizados = $notice->projects->isNotEmpty()
          && $notice->projects->every(fn (Project $project) => $project->hasCompletedPayment());

      return $todosFormalizados
          ? 'Processos formalizados'
          : 'Processos em andamento';
  }
  ```
- [ ] Substituir a linha do `map()` por `'status' => $this->resolveStatus($notice)`.

### 2. Frontend — `resources/js/Pages/Notices/NoticesListPage.vue`

- [ ] Adicionar `'Processos formalizados'` ao array `statusOptions` (linha ~64) para o filtro reconhecer o novo valor.
- [ ] (Opcional, avaliar com o usuário) Diferenciar visualmente o badge por status. Hoje `.status-badge`/`.status-dot` têm cor fixa (`#bbdefb`/`#1565c0`).
- [ ] Os mocks de exemplo (linhas ~28-56) são placeholders e não precisam de alteração.

### 3. Testes

- [ ] `tests/Feature/NoticeStatusTest.php`, cobrindo:
  - Edital sem `nup` → "Pendente de abertura"
  - Edital com `nup`, sem projetos → "Processos em andamento"
  - Edital com `nup`, 1 projeto com pagamento concluído → "Processos formalizados"
  - Edital com `nup`, 2 projetos, só 1 com pagamento concluído → "Processos em andamento"
  - Etapa `pagamento` `em_andamento` não formaliza
  - Reinício de ciclo de parcelas mantém o edital formalizado

### 4. Verificação manual

- [ ] `docker compose exec app php artisan test --filter=Notice`
- [ ] Rodar `docker compose exec app ./vendor/bin/pint` e `docker compose exec vite npx eslint resources/js --fix` nos arquivos alterados
- [ ] Testar na UI (`/editais`): conferir a exibição e o filtro dos 3 status
