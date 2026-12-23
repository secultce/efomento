# Novo documento "JR" — Parecer Jurídico Referencial (fase juridical)

## Contexto

Hoje `noStageSelected.vue` exibe, na seção "Ações disponíveis para você", um bloco de "pareceres orçamentários" (PI e PF) que criam documentos vinculados ao **edital** (PI, sem `project_id`) ou por projeto (PF). O usuário quer um novo botão, **acima** do "Criar parecer orçamentário inicial", chamado **"Parecer Jurídico Referencial"**, que siga a mesma lógica do PI (documento único por edital, editável, listável e baixável via `DocumentListDialog`), mas grave `type = 'jr'` e `phase = 'juridical'` (fase já existente em `DocumentPhase::JURIDICAL`).

Diferente do PI (fase orçamentária, permissão `canManageBudget`), o JR é um documento **jurídico**, então a permissão de criar/editar deve seguir `canManageLegalAnalysis` / `Role::legalAnalysisRoles()` (decisão confirmada com o usuário), mantendo o padrão de "conferir/baixar" liberado a qualquer um (igual PI hoje).

Toda a lógica de "documento em nível de edital" (sem `project_id`, único por `notice_id+type+phase`) já existe e é genérica o suficiente (índice único parcial no banco, `DocumentResource`, `DocumentPlaceholderResolver`) — só precisa deixar de estar hardcoded para `DocumentType::PI` e passar a reconhecer também `DocumentType::JR`. Não há necessidade de migration (colunas `type`/`phase` são `string` livres).

Foi confirmado também atualizar a rota de API paralela não usada pelo fluxo atual (`apiResource('documents')` → `DocumentStoreRequest`/`DocumentTypeRegistry`) para manter consistência, mesmo não sendo o caminho usado pelo botão.

## Backend

### 1. `app/Enums/DocumentType.php`
- Adicionar `case JR = 'jr';`
- `label()`: `self::JR => 'JR'`
- `fullLabel()`: `self::JR => 'Parecer Jurídico Referencial'`
- `phase()`: `self::JR => DocumentPhase::JURIDICAL`
- Adicionar `isNoticeLevel(): bool` (substitui as comparações hardcoded `=== DocumentType::PI` espalhadas no backend):
  ```php
  public function isNoticeLevel(): bool
  {
      return in_array($this, [self::PI, self::JR], true);
  }
  ```
- Adicionar `isJuridicalReference(): bool { return $this === self::JR; }` (usado só para o gate de permissão, espelhando `isBudgetOpinion()`).
- **Não** incluir JR em `isBudgetOpinion()` (continua só PI/PF).

### 2. `app/Http/Controllers/ProjectController.php`
- `index()` (linha ~68-73): trocar `->where('type', DocumentType::PI)` por `->whereIn('type', [DocumentType::PI, DocumentType::JR])`, para que `noticeDocuments` também traga o JR existente.
- `createDocument()` (linha ~200-258):
  - `'type' => 'required|in:ci,tc,pj,et,pi,pf,do,dp'` → incluir `jr`.
  - `'notice_id' => 'required_if:type,pi|...'` → `required_if:type,pi,jr`.
  - `'selected_projects' => 'required_unless:type,pi|...'` → `required_unless:type,pi,jr`.
  - Trocar `if ($type === DocumentType::PI)` por `if ($type->isNoticeLevel())` (mesmo branch chama `createNoticeDocument`).
  - Adicionar gate de permissão análogo ao de `isBudgetOpinion()`:
    ```php
    if ($type->isJuridicalReference()) {
        abort_unless($request->user()->hasAnyRole(Role::legalAnalysisRoles()), 403);
    }
    ```

### 3. `app/Services/ProjectDocumentService.php`
- `createNoticeDocument()`: trocar a guarda
  ```php
  if ($type !== DocumentType::PI) {
      throw new BusinessRuleException('Apenas o parecer orçamentário inicial pode ser vinculado diretamente ao edital.');
  }
  ```
  por
  ```php
  if (! $type->isNoticeLevel()) {
      throw new BusinessRuleException('Este tipo de documento não pode ser vinculado diretamente ao edital.');
  }
  ```
  (o resto do método já é genérico — usa `$type->phase()` para gravar `phase`).

### 4. `app/Services/Documents/DocumentTypeRegistry.php` (API paralela)
- Adicionar entrada:
  ```php
  'jr+juridical' => [
      'label' => 'Parecer Jurídico Referencial',
      'requires_sign' => true,
      'requires_legal' => true,
  ],
  ```

### 5. `app/Http/Requests/Document/DocumentStoreRequest.php` (API paralela)
- Generalizar as condições hardcoded para PI usando `DocumentType::isNoticeLevel()`, e parametrizar a checagem de unicidade por `type`/`phase` recebidos (hoje fixa em `PI`/`BUDGET`, o que já era um pequeno bug para outras combinações notice-level):
  ```php
  $type = DocumentType::tryFrom($this->input('type'));

  if ($type?->isNoticeLevel() && blank($this->input('project_id'))) {
      $noticeRules[] = Rule::unique('documents', 'notice_id')
          ->where(fn ($query) => $query
              ->where('type', $type->value)
              ->where('phase', $this->input('phase'))
              ->whereNull('project_id')
              ->whereNull('deleted_at'));
  }
  ```
  e
  ```php
  'project_id' => [
      Rule::requiredIf(fn () => ! (DocumentType::tryFrom($this->input('type'))?->isNoticeLevel() ?? false)),
      'nullable',
      'exists:projects,id',
  ],
  ```
- Ajustar a mensagem `notice_id.unique` para um texto genérico (ex.: "Já existe um documento deste tipo para este edital."), já que agora cobre PI e JR.

### 6. Testes a atualizar (quebram com a adição do case `JR`)
- `tests/Unit/DocumentTypeTest.php` — adicionar `jr` aos arrays `$expected` de `label()`, `fullLabel()`, `phase()`.
- `tests/Feature/Document/DocumentTest.php::test_document_type_enum_has_correct_values` — adicionar `assertSame('jr', DocumentType::JR->value)`.
- Adicionar um teste novo (mirror de `BudgetOpinionDocumentTest.php`, pode ser no mesmo arquivo ou em `tests/Feature/JuridicalReferenceDocumentTest.php`) cobrindo: criação de JR sem projeto via `projects.create-document` (`type=jr`, `notice_id` presente, `project_id` null, `phase=juridical`), rejeição de duplicado no mesmo edital, e que usuário sem role jurídica (`legalAnalysisRoles`) recebe 403.

## Frontend

### 7. `resources/js/Schemas/Config/documentConfig.js`
- `DOCUMENT_TYPES`: adicionar `JR: 'jr'`.
- `documentConfigs`: adicionar entrada reaproveitando `noticePlaceHoldersDocsSchema` (mesmos placeholders de nível de edital do PI, sem os específicos de orçamento):
  ```js
  [DOCUMENT_TYPES.JR]: {
      name: 'Parecer Jurídico Referencial',
      titleCreate: 'Criar parecer jurídico referencial (JR)',
      titleEdit: 'Editar parecer jurídico referencial (JR)',
      save: 'jr',
      placeholders: noticePlaceHoldersDocsSchema,
  },
  ```

### 8. `resources/js/Pages/Projects/Partials/Actions/noStageSelected.vue`
- `isNoticeLevelDocument(type)`: passar a reconhecer JR também: `[DOCUMENT_TYPES.PI, DOCUMENT_TYPES.JR].includes(type)`.
- Importar `canManageLegalAnalysis` de `usePermissions()` (além do `canManageBudget` já usado).
- Substituir o computed `budgetOpinionDocuments` por um novo computed `noticeOpinionDocuments` que renderiza JR **antes** de PI/PF, carregando a permissão correta por item:
  ```js
  const noticeOpinionDocuments = computed(() => [
      {
          type: DOCUMENT_TYPES.JR,
          name: documentConfigs[DOCUMENT_TYPES.JR].name,
          createLabel: documentConfigs[DOCUMENT_TYPES.JR].titleCreate,
          editLabel: documentConfigs[DOCUMENT_TYPES.JR].titleEdit,
          canManage: canManageLegalAnalysis,
      },
      ...[DOCUMENT_TYPES.PI, DOCUMENT_TYPES.PF].map((type) => ({
          type,
          name: documentConfigs[type].name,
          createLabel: documentConfigs[type].titleCreate,
          editLabel: documentConfigs[type].titleEdit,
          canManage: canManageBudget,
      })),
  ]);
  ```
- `openDocumentDialog(type)`: trocar a checagem fixa `!canManageBudget.value` por uma checagem por tipo (ex.: função `canManageDocument(type)` que retorna `canManageLegalAnalysis.value` se `type === DOCUMENT_TYPES.JR`, senão `canManageBudget.value`).
- Template (bloco `v-for="document in budgetOpinionDocuments"`, linhas ~346-409):
  - Trocar a fonte do `v-for` para `noticeOpinionDocuments`.
  - Trocar todas as referências a `canManageBudget` dentro do loop (no `v-permission="{ condition: ... }"` e nos `:disabled="... || !canManageBudget"`) por `document.canManage`.
  - Não mexer no bloco de upload de vinculação orçamentária (topo do card) nem nos botões de download/"Conferir documentos" — hoje não são restritos por permissão, e devem continuar assim para JR (mesmo comportamento do PI).

Nenhuma mudança é necessária em `DocumentListDialog.vue`, `HandleDocumentsDialog.vue`, `documentService.js` ou `DocumentResource.php` — todos já são genéricos por `type`/`documentConfigs` e vão funcionar automaticamente assim que JR existir nos enums/config.

## Verificação

1. **Lint/format**: `docker compose exec app ./vendor/bin/pint` e `docker compose exec vite npx eslint resources/js --fix`.
2. **Testes backend**:
   - `docker compose exec app php artisan test --filter=DocumentTypeTest`
   - `docker compose exec app php artisan test --filter=DocumentTest`
   - `docker compose exec app php artisan test --filter=BudgetOpinionDocumentTest`
   - `docker compose exec app php artisan test --filter=ProjectDocumentServiceTest`
   - `docker compose exec app php artisan test --filter=ProjectControllerTest`
   - Novo teste de JR (`--filter=JuridicalReferenceDocumentTest` ou equivalente).
   - `docker compose exec app php artisan test` (suíte completa) ao final.
3. **Manual/UI** (só quando solicitado explicitamente, conforme preferência já registrada): acessar `/notices/{id}/projects` sem projeto selecionado, confirmar que o botão "Parecer Jurídico Referencial" aparece acima de "Criar parecer orçamentário inicial", que só usuários com role jurídica conseguem criar/editar, que "Conferir documentos" abre o `DocumentListDialog` com o JR, e que o download funciona.