# Padrão Strategy — Ciclo de Parcelas do Monitoramento

## Resumo para gestão (sem jargão técnico)

O sistema e-Fomento gerencia projetos culturais que recebem **mais de uma parcela** de recursos ao longo do tempo. Após o pagamento de cada parcela, o projeto passa por uma etapa de **monitoramento** (prestação de contas parcial). Quando essa etapa é concluída, o sistema precisa **reiniciar automaticamente** o ciclo — abrindo orçamento, pagamento e monitoramento novamente para a parcela seguinte.

O desafio era: **como o sistema sabe quais etapas reiniciar?** Antes, essa lógica estava espalhada no código de forma rígida, o que tornava qualquer ajuste futuro arriscado (qualquer mudança exigia mexer em partes sensíveis do sistema).

A solução adotada foi criar uma **"regra de negócio separada"** — um componente isolado que contém apenas essa decisão: _quais etapas devem ser resetadas e qual etapa deve ser ativada_. Isso significa que, se a Secult decidir mudar as regras do ciclo (por exemplo, adicionar uma nova etapa intermediária), basta alterar esse componente, sem risco de afetar o restante do sistema.

---

## Por que o padrão Strategy foi escolhido

### O problema original

O serviço `ProjectStageService` precisava conhecer diretamente os nomes das etapas do ciclo (`ORCAMENTO`, `PAGAMENTO`, `MONITORAMENTO`). Isso criava dois problemas:

1. **Acoplamento**: qualquer mudança na sequência de etapas exigia alterar o serviço principal, que também cuida de avançar, reprovar e devolver etapas.
2. **Extensibilidade zero**: se no futuro houver editais com ciclos diferentes (ex.: com etapa de auditoria no meio), não haveria como variar o comportamento sem duplicar código.

### O que o padrão Strategy resolve

O padrão **Strategy** define uma interface (contrato) com o comportamento variável, e permite trocar a implementação concreta sem alterar quem a usa.

No e-Fomento, a interface é:

```php
interface InstallmentCycleStrategy {
    public function stagesToReset(): array;   // quais etapas voltam para BLOQUEADO
    public function activationStage(): ProjectStageSlug; // qual etapa abre em EM_ANDAMENTO
}
```

A implementação atual (`StandardInstallmentCycleStrategy`) encapsula as regras do ciclo padrão dos editais vigentes. O `ProjectStageService` não sabe qual implementação está usando — apenas chama o contrato.

---

## Motivação técnica

### Violação de OCP que motivou a mudança

A implementação original de `requestNextInstallment` no `ProjectStageService` continha blocos condicionais ou constantes inline que referenciavam diretamente os slugs `ORCAMENTO`, `PAGAMENTO` e `MONITORAMENTO`. Qualquer variação de ciclo (ex.: edital com etapa de auditoria intermediária) exigiria alterar esse método — violando o **Open/Closed Principle**: classes devem ser abertas para extensão, fechadas para modificação.

### Inversão de dependência (DIP)

Antes, `ProjectStageService` dependia de detalhes concretos (quais slugs resetar). Agora ele depende apenas da abstração `InstallmentCycleStrategy`. A implementação concreta (`StandardInstallmentCycleStrategy`) é injetada pelo container do Laravel via binding no `AppServiceProvider`:

```php
// AppServiceProvider::register()
$this->app->bind(InstallmentCycleStrategy::class, StandardInstallmentCycleStrategy::class);
```

Isso significa que `ProjectStageService` nunca faz `new StandardInstallmentCycleStrategy()` — o container resolve a dependência em runtime. Trocar a estratégia exige apenas alterar o binding, sem tocar no serviço.

### Testabilidade isolada

A separação em interface permite substituir a estratégia nos testes unitários por um dublê (stub/mock) com retornos controlados, sem precisar montar o ciclo completo de etapas. Os testes de integração em `ProjectStageFlowTest` testam o fluxo real com a implementação padrão; testes unitários do serviço podem usar uma estratégia fake que devolve arrays arbitrários, verificando apenas o comportamento do serviço em si.

### Por que não um enum ou constante de classe?

Enums e constantes são dados — não comportamento. Se a lógica fosse apenas "quais slugs?", um array de constantes bastaria. O padrão Strategy se justifica porque o contrato encapsula **dois comportamentos relacionados** (`stagesToReset` + `activationStage`) que variam juntos e de forma coesa. Separar em constantes individuais quebraria essa coesão e exigiria que o chamador conhecesse a relação entre elas.

---

## Como está implementado

### Estrutura de arquivos

```
app/
├── Contracts/
│   └── InstallmentCycleStrategy.php          ← interface (o contrato)
├── Services/
│   ├── ProjectStageService.php               ← usa a estratégia via injeção
│   └── Strategies/
│       └── StandardInstallmentCycleStrategy.php  ← implementação atual
└── Providers/
    └── AppServiceProvider.php                ← registra qual implementação usar
```

### O que a estratégia padrão define

| Método             | Valor                          | Significado                                                  |
|--------------------|--------------------------------|--------------------------------------------------------------|
| `stagesToReset()`  | `[PAGAMENTO]`                  | Etapa de Pagamento volta para **Bloqueado**                  |
| `activationStage()`| `ORCAMENTO`                    | Etapa de Orçamento abre em **Em Andamento**                  |

> **Por que MONITORAMENTO não está em `stagesToReset()`?**
> Porque o serviço já chama `markApproved()` nessa etapa antes de fazer o reset. Incluí-la na lista sobrescreveria o status `APROVADO` recém-gravado com `BLOQUEADO`.
>
> **Por que ORCAMENTO não está em `stagesToReset()`?**
> Porque ele é a etapa de ativação — seria bloqueado e desbloqueado na mesma operação, o que não faz sentido.

### Fluxo do método `requestNextInstallment`

```
1. Valida: edital tem mais de 1 parcela?
2. Valida: todos os ciclos já foram concluídos?
3. Valida: etapa de Monitoramento está em andamento?
4. Dentro de uma transação:
   a. Marca Monitoramento como APROVADO
   b. Incrementa current_installment_cycle no projeto
   c. Reseta as etapas de stagesToReset() → BLOQUEADO  (apenas status)
   d. Ativa activationStage() → EM_ANDAMENTO            (apenas status)
```

> Os campos `started_at` e `concluded_at` **não são alterados** pelo reset — apenas o `status`. Isso preserva o histórico de datas do ciclo anterior.

### Como adicionar um novo tipo de ciclo no futuro

1. Criar uma nova classe em `app/Services/Strategies/`, implementando `InstallmentCycleStrategy`.
2. No `AppServiceProvider`, alterar o binding para apontar para a nova classe (ou usar binding condicional por tipo de edital).
3. Nenhuma alteração necessária em `ProjectStageService` ou nos testes de fluxo.

---

## Cobertura de testes

Os cenários cobertos estão em `tests/Feature/ProjectStageFlowTest.php`:

| Teste | O que verifica |
|---|---|
| `test_request_next_installment_throws_when_notice_has_single_installment` | Rejeita se edital tem 1 parcela |
| `test_request_next_installment_throws_when_all_cycles_completed` | Rejeita se todos os ciclos já foram concluídos |
| `test_request_next_installment_throws_when_monitoring_not_em_andamento` | Rejeita se Monitoramento não está em andamento |
| `test_request_next_installment_increments_cycle_and_resets_stages` | Caminho feliz: ciclo incrementado, etapas no status correto |
