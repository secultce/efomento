# ProfileSnapshot — Arquitetura e Decisões de Design

## O que é

`ProfileSnapshot` é um registro imutável dos dados cadastrais de um agente (dados pessoais, contato, endereço) em um **ponto específico no tempo**. O sistema não cadastra agentes diretamente — eles vêm do Mapa Cultural — então o snapshot é a única fonte de verdade histórica sobre quais dados estavam vigentes em cada etapa do projeto.

O model usa relacionamento polimórfico: tanto `Agent` quanto `Project` podem ter snapshots associados.

---

## Princípio fundamental: append-only por padrão

**Um `ProfileSnapshot` nunca deve ser editado após criado**, exceto nos casos explicitamente descritos abaixo. Cada snapshot é uma fotografia do dado num instante real — alterá-lo retroativamente destrói a evidência e compromete a auditabilidade do sistema.

---

## Métodos do `ProfileSnapshotService`

### `record(Model $model, array $data, ProfileSnapshotSource $source)`

Grava um novo snapshot **sempre**, independente de o conteúdo ter mudado.

Use quando o evento em si é suficiente para justificar um novo registro, mesmo que os dados sejam iguais.

---

### `recordIfChanged(Model $model, array $data, ProfileSnapshotSource $source)`

Grava um novo snapshot **somente se** os dados forem diferentes do último snapshot existente para aquela `source`.

**Exceção:** quando a source é `PROJECT_REGISTRATION`, o snapshot é **sempre** gravado (sem comparação), pois representa um evento de inscrição com valor probatório máximo.

---

### `recordMapasAgentIfChanged(Model $model, array $mapasData, ProfileSnapshotSource $source)`

Atalho para dados vindos da API do Mapa Cultural. Normaliza os nomes de campos da API (`genero` → `gender`, `telefone1` → `phone`, etc.) e delega para `recordIfChanged`.

---

## Quando criar novo vs. atualizar — por source

| Source | Comportamento | Razão |
|---|---|---|
| `PROJECT_REGISTRATION` | **Sempre cria novo** | Evento de inscrição tem valor probatório máximo |
| `AGENT_UPDATE` | Append-only via `recordIfChanged` | Evento externo (Mapa Cultural) — imutável |
| `MONITORING` | Append-only via `recordIfChanged` | Cada ciclo de monitoramento é um evento autônomo |
| `PROJECT_UPDATE` | `updateOrCreate` por etapa | Edições manuais dentro da mesma etapa são um único evento editorial |

### Por que `PROJECT_UPDATE` é diferente?

Quando o coordenador preenche/corrige dados na aba Opening, cada `Ctrl+S` não deve gerar um novo snapshot — isso seria ruído sem valor histórico ("coordenador digitou o telefone", "coordenador corrigiu o telefone", "coordenador corrigiu o telefone de novo"). O `updateOrCreate` trata toda a sessão de edição daquela etapa como **um único evento editorial**.

A rastreabilidade de edições manuais granulares já está coberta pela tabela `audits` (OwenIt\Auditing), que registra cada campo alterado com timestamp.

> **Importante:** o `updateOrCreate` de `PROJECT_UPDATE` deve ser sempre escopo pela etapa — não deve sobrescrever snapshots de outras sources.

---

## Parâmetro `$model`

O primeiro parâmetro define **a quem o snapshot pertence**. O model passado deve ter o relacionamento `profileSnapshots()` declarado com `morphMany(ProfileSnapshot::class, 'object')`.

O campo `object_type` gravado no banco reflete o morph alias configurado em `AppServiceProvider`:

| Model     | `object_type` gravado |
|-----------|-----------------------|
| `Agent`   | `agent`               |
| `Project` | `project`             |
| `Notice`  | `notice`              |
| `Opening` | `opening`             |

---

## Campos rastreados

Apenas os campos abaixo são persistidos no snapshot (outros campos passados em `$data` são ignorados):

```
gender, sexual_orientation, race, education, has_disability,
phone, secondary_phone, email, secondary_email,
birth_date,
street, number, complement, postal_code, neighborhood, city, state
```

---

## Exemplos de uso

```php
// Importação de planilha — associa ao Project
$this->snapshotService->recordIfChanged(
    $project,
    $this->buildSnapshotData($row),
    ProfileSnapshotSource::PROJECT_REGISTRATION,
);

// Sync do Mapa Cultural — associa ao Agent
$this->snapshotService->recordMapasAgentIfChanged(
    $agent,
    $mapasAgentData,
    ProfileSnapshotSource::AGENT_UPDATE,
);

// Sync de monitoramento — associa ao Project
$this->snapshotService->recordMapasAgentIfChanged(
    $project,
    $mapasAgentData,
    ProfileSnapshotSource::MONITORING,
);
```

---

## Como consumir o snapshot mais recente

```php
// No model (já declarado em Agent e Project):
$agent->latestSnapshot;         // MorphOne com latestOfMany('recorded_at')
$project->monitoringSnapshot;   // Filtrado por source = MONITORING

// Via scope:
ProfileSnapshot::query()->latestSnapshot()->first();

// Lookup de agente por CPF histórico:
$agentId = ProfileSnapshot::query()
    ->where('cpf_cnpj', $cpf)
    ->where('object_type', 'agent')
    ->orderByDesc('recorded_at')
    ->value('object_id');
```

---

## O que NÃO fazer

```php
// NUNCA edite um snapshot de evento externo
$snapshot->update(['phone' => '...']);  // ❌ destrói a trilha de auditoria

// NUNCA use updateOrCreate para sources que devem ser append-only
ProfileSnapshot::updateOrCreate(
    ['object_id' => $agent->id, 'source' => 'agent_update'],
    $data
); // ❌ apaga evidência histórica
```
