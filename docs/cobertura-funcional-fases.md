# Cobertura funcional do eFomento

Revisão de 14/12/2026 sobre `5437a9ef` e alterações locais, incluindo os novos testes de Parcela. Análise estática dos testes e das regras. Não houve execução das suítes nem verificação de testes manuais externos.

Cada linha representa um cenário ou uma família de variações, não a contagem de funções de teste. Os exemplos cobertos são uma seleção para orientar a regressão. Uma lacuna de tela pode ter cobertura no servidor. A coluna Camada indica onde o teste existe ou é proposto.

**Como atualizar** — Preserve o ID. Ao cobrir uma linha, registre o link do teste ou evidência manual, ajuste a camada, marque Coberto e indique se foi automatizado. Se só parte das variações estiver coberta, separe as restantes em novo ID. Em Bloqueado, registre a decisão pendente. Revise os totais após alterações.

**Prioridade sugerida** — P1 para risco de tramitação indevida, perda de dados ou impacto financeiro. P2 para consulta, edição e recuperação. Bloqueado indica dúvida sobre o resultado esperado, sem afirmar defeito. Pendente indica que não foi localizada uma asserção equivalente na camada proposta.

## Resumo

| Fase | Coberto | Pendente | Bloqueado | Total |
|---|---:|---:|---:|---:|
| Abertura | 7 | 5 | 0 | 12 |
| Análise Jurídica | 4 | 5 | 1 | 10 |
| Formalização | 6 | 5 | 0 | 11 |
| Parcela | 6 | 5 | 0 | 11 |
| Pagamento | 5 | 5 | 1 | 11 |
| Monitoramento | 4 | 6 | 0 | 10 |
| **Total** | 32 | 31 | 2 | 65 |

**Primeira sequência sugerida** — Começar por M02, P08, P09 e G08. Usar um edital com duas parcelas de valores distintos para detectar se uma parcela anterior libera a seguinte ou recebe alterações indevidas. Resolver G11 antes de fixar a regra de avanço desse fluxo.

## Abertura

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/OpeningTab.vue) · [Serviço](../app/Services/OpeningUpdateService.php)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| A01 | — | Gerar CI e termo de execução cultural e tramitar para Análise Jurídica. | Coberto | Sim | Cypress | [opening](../cypress/e2e/efomento/projects/opening.cy.js) |
| A02 | — | Bloquear sem documentos, só com CI ou só com TC. Liberar com ambos e cadastro completo. | Coberto | Sim | Cypress | [openingAdvanceDocuments](../cypress/e2e/efomento/projects/openingAdvanceDocuments.cy.js) |
| A03 | — | Buscar banco e manter a seleção ao salvar. | Coberto | Sim | Cypress | [bank](../cypress/e2e/efomento/projects/bank.cy.js) |
| A04 | — | Conferir inscrições inicial e complementar e fechar a janela por botão ou Esc. | Coberto | Sim | Cypress | [registrationPhases](../cypress/e2e/efomento/projects/registrationPhases.cy.js) |
| A05 | — | Testar ausência de titular e permitir avanço sem suplente quando há titular. | Coberto | Sim | PHP | [ProjectStageController](../tests/Feature/ProjectStageControllerTest.php) |
| A06 | — | Exigir natureza da despesa e orientar sobre planilha ausente. | Coberto | Sim | PHP | [OpeningAdvanceDocuments](../tests/Feature/OpeningAdvanceDocumentsTest.php) |
| A07 | — | Impedir troca incompatível com dotação já vinculada à parcela. | Coberto | Sim | PHP | [MassExpenseNatureAssignment](../tests/Feature/MassExpenseNatureAssignmentTest.php) |
| A08 | P1 | Na tela, tentar tramitar com NUP de 16 dígitos, corrigir para 17 com máscara e confirmar o avanço sem perder os dados bancários. | Pendente | Não | Cypress | — |
| A09 | P1 | Omitir separadamente credor, banco, tipo de conta, agência e conta. Identificar só o campo faltante e manter a fase até a correção. | Pendente | Não | Cypress | — |
| A10 | P2 | Com suplente definido, verificar que ele não aparece como opção de titular. Trocar o titular, salvar e conferir os dois vínculos após recarregar. | Pendente | Não | Cypress | — |
| A11 | P2 | Em edital CNPJ, verificar o aviso de pessoa jurídica e o atalho para inscrições. Sem inscrições, manter o atalho desabilitado. Em edital de pessoa física, ocultar o aviso. | Pendente | Não | Cypress | — |
| A12 | P1 | Na tela, começar sem planilha, importar a dotação e reabrir o projeto. Oferecer apenas naturezas importadas e permitir concluir a abertura após a escolha. | Pendente | Não | Cypress | — |

## Análise Jurídica

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/LegalAnalysisTab.vue) · [Serviço](../app/Services/LegalAnalysisService.php) · [Avaliação dos arquivos](../resources/js/Composables/useLegalAnalysis.js)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| J01 | — | Avaliar os arquivos como de acordo e tramitar para Formalização. | Coberto | Sim | Cypress | [legalAnalisys](../cypress/e2e/efomento/projects/legalAnalisys.cy.js) |
| J02 | — | Devolver à Abertura com motivo e conferir a fase de destino. | Coberto | Sim | Cypress | [legalAnalisys](../cypress/e2e/efomento/projects/legalAnalisys.cy.js) |
| J03 | — | Agrupar arquivos por fase e preservar a avaliação ao eliminar duplicatas. | Coberto | Sim | PHP | [LegalAnalysisPhaseFiles](../tests/Feature/LegalAnalysisPhaseFilesTest.php) |
| J04 | — | Permitir consulta sem edição para outros perfis e impedir avaliação após aprovação. | Coberto | Sim | PHP | [LegalAnalysisPhaseFiles](../tests/Feature/LegalAnalysisPhaseFilesTest.php) |
| J05 | P1 | Em dois grupos, deixar um arquivo sem avaliação. Manter Tramitar desabilitado até o último receber “De acordo”. | Pendente | Não | Cypress | — |
| J06 | P1 | Marcar um arquivo como “Necessita de ajuste”. Mesmo com todos avaliados, impedir avanço na tela. Corrigir e verificar a liberação. | Pendente | Não | Cypress | — |
| J07 | P2 | Alterar a avaliação de um arquivo, sair e voltar pelo histórico do navegador. Conferir o novo estado após voltar e após recarregar, sem alterar os demais arquivos. | Pendente | Não | Cypress | — |
| J08 | P1 | Simular erro ao gravar a última avaliação. Manter a fase, não contabilizar o arquivo como válido e permitir nova tentativa. | Pendente | Não | Cypress | — |
| J09 | P2 | Abrir projeto sem grupos de documentos. Verificar que a tela não libera tramitação por ausência de itens a avaliar. | Pendente | Não | Cypress | — |
| J10 | P1 | Definir se o servidor deve rejeitar avanço com arquivo pendente ou inválido. A tela exige todos válidos, mas ProjectStageService não registra validador jurídico específico. Após decisão, testar a transição diretamente. | Bloqueado | Não | Ambos | — |

## Formalização

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/FormalizationTab.vue) · [Serviço](../app/Services/FormalizationService.php)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| F01 | — | Abrir a aba e tentar tramitar com os obrigatórios vazios. Exibir validação. | Coberto | Sim | Cypress | [formalization](../cypress/e2e/efomento/projects/formalization.cy.js) |
| F02 | — | Gerar termo de execução cultural, extrato e parecer jurídico. | Coberto | Sim | Cypress | [formalization](../cypress/e2e/efomento/projects/formalization.cy.js) |
| F03 | — | Devolver à Análise Jurídica e conferir a fase. | Coberto | Sim | Cypress | [formalization](../cypress/e2e/efomento/projects/formalization.cy.js) |
| F04 | — | Salvar rascunho, atualizar sem duplicar e rejeitar fim de vigência anterior ao início. | Coberto | Sim | PHP | [Formalization](../tests/Feature/FormalizationTest.php) |
| F05 | — | Listar só documentos ausentes, desconsiderar outras fases e dispensar anexo do diário oficial. | Coberto | Sim | PHP | [FormalizationService](../tests/Feature/FormalizationServiceTest.php) |
| F06 | — | Avançar com os requisitos cumpridos e bloquear sem dados ou documentos necessários. | Coberto | Sim | PHP | [ProjectStageController](../tests/Feature/ProjectStageControllerTest.php) |
| F07 | P1 | Na tela, preencher número do termo, assinatura pelo gabinete, SACC, publicação e início e fim da vigência. Gerar os três documentos e conferir Parcela ativa após recarregar. | Pendente | Não | Cypress | — |
| F08 | P1 | Na tela, omitir um documento por vez. Para o termo, manter o da Abertura. Exibir apenas a pendência da Formalização e liberar após gerar o item certo. | Pendente | Não | Cypress | — |
| F09 | P2 | Salvar só número do termo e SACC, recarregar e completar os demais campos. Verificar que o rascunho não tramitou nem perdeu os números. | Pendente | Não | Cypress | — |
| F10 | P2 | Na tela, inverter a vigência, conferir a mensagem e corrigir a data final. Salvar sem redigitar os outros dados e conferir as datas ao voltar. | Pendente | Não | Cypress | — |
| F11 | P1 | Forçar falha no salvamento durante a tramitação. Preservar os dados digitados e não enviar o avanço até a gravação ter sucesso. | Pendente | Não | Cypress | — |

## Parcela

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/BudgetTab.vue) · [Serviço](../app/Services/BudgetService.php) · [Limites de preenchimento](../app/Http/Requests/Budget/)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| P01 | — | Bloquear formulário vazio e ausência isolada de despacho, número ou valor. Corrigir os campos e avançar. | Coberto | Sim | Cypress | [budget](../cypress/e2e/efomento/projects/budget.cy.js) |
| P02 | — | Salvar sem avançar, recarregar e persistir edição de número, valor e data de solicitação. | Coberto | Sim | Cypress | [budget](../cypress/e2e/efomento/projects/budget.cy.js) |
| P03 | — | Conferir em Pagamento os dados transferidos e restringir edição de Parcela pelo Financeiro. | Coberto | Sim | Cypress | [budget](../cypress/e2e/efomento/projects/budget.cy.js) |
| P04 | — | Gerar despacho orçamentário, avançar para Pagamento e devolver à Formalização em fluxo separado. | Coberto | Sim | Cypress | [budget](../cypress/e2e/efomento/projects/budget.cy.js) |
| P05 | — | Criar, atualizar ou restaurar a parcela do ciclo e preservar datas orçamentárias após o primeiro ciclo. | Coberto | Sim | PHP | [Controllers/BudgetController](../tests/Feature/Controllers/BudgetControllerTest.php) |
| P06 | — | Resolver dotação por macrorregião e natureza sem substituir por natureza diferente. | Coberto | Sim | PHP | [BudgetAllocationResolver](../tests/Feature/BudgetAllocationResolverTest.php) |
| P07 | P1 | Testar valores em reais de 0,00, 0,01, 99.999.999,99 e 100.000.000,00. Aceitar só os dois limites inclusivos e confirmar os centavos após recarregar. | Pendente | Não | Cypress | — |
| P08 | P1 | No ciclo 2, manter a parcela 1 completa e tentar avançar sem dados da 2 pelo servidor. Rejeitar sem ativar Pagamento, mesmo com despacho existente. | Pendente | Não | PHP | — |
| P09 | P1 | Na tela do ciclo 2, conferir datas CODIP e COAFI bloqueadas. Salvar outro valor e data de solicitação e conferir em Pagamento que a parcela 1 permaneceu intacta. | Pendente | Não | Cypress | — |
| P10 | P2 | Preencher observações da parcela, salvar e editar apenas o texto. Conferir após recarregar que número, valor e data não mudaram. | Pendente | Não | Cypress | — |
| P11 | P1 | Simular falha ao salvar antes de tramitar. Verificar ausência de avanço, corrigir e repetir sem duplicar a parcela do ciclo. | Pendente | Não | Cypress | — |

## Pagamento

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/PaymentTab.vue) · [Serviço](../app/Services/ProjectStageService.php) · [Importação](../tests/Feature/InstallmentImportServiceTest.php)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| G01 | — | Gerar ordem de pagamento e tramitar para Monitoramento no cenário preparado. | Coberto | Sim | Cypress | [payment](../cypress/e2e/efomento/projects/payment.cy.js) |
| G02 | — | Atualizar e limpar observações e rejeitar parcela inexistente. | Coberto | Sim | PHP | [InstallmentService](../tests/Feature/InstallmentServiceTest.php) |
| G03 | — | Preservar o número da parcela no edital ao editar observações. | Coberto | Sim | PHP | [Controllers/InstallmentController](../tests/Feature/Controllers/InstallmentControllerTest.php) |
| G04 | — | Respeitar NUP, ordem de pagamento das parcelas e reimportação sem novo evento de quitação. | Coberto | Sim | PHP | [InstallmentImportService](../tests/Feature/InstallmentImportServiceTest.php) |
| G05 | — | Enviar e auditar uma vez, usar contato alternativo e registrar ausência de endereço. | Coberto | Sim | PHP | [InstallmentPaidEmail](../tests/Feature/InstallmentPaidEmailTest.php) |
| G06 | P1 | Selecionar parcela sem data, número de ordem ou valor pago positivo. Impedir tramitação na tela, mesmo com observação preenchida. | Pendente | Não | Cypress | — |
| G07 | P1 | Isolar data, número de ordem e valor pago positivo em três casos. Conferir que cada um habilita o fluxo atual da tela para o Financeiro e que valor zero isolado não habilita. | Pendente | Não | Cypress | — |
| G08 | P1 | Alternar duas parcelas com valores e observações distintos. Editar a segunda, recarregar e confirmar que a primeira manteve seus dados. | Pendente | Não | Cypress | — |
| G09 | P1 | Falhar a gravação da observação ao tramitar. Exibir erro e não avançar. Repetir com sucesso e conferir texto persistido e Monitoramento ativo. | Pendente | Não | Cypress | — |
| G10 | P2 | Devolver Pagamento para Parcela com justificativa. Conferir a fase reaberta e a preservação do número e valor que precisam de revisão. | Pendente | Não | Cypress | — |
| G11 | P1 | Definir se uma parcela anterior paga pode liberar o ciclo atual sem pagamento. A tela verifica a parcela selecionada e inicia no primeiro item. Fixar o resultado esperado para tela e servidor antes de automatizar. | Bloqueado | Não | Ambos | — |

## Monitoramento

[Regras da tela](../resources/js/Pages/ProjectDetails/Partials/Tabs/MonitoringTab.vue) · [Serviço](../app/Services/ProjectStageService.php)

| ID | Prioridade | Contexto, ação e resultado esperado | Status | Automatizado | Camada | Evidência |
|---|---|---|---|---|---|---|
| M01 | — | Criar e atualizar acompanhamento sem duplicar, aceitar parecer sem número SUITE e servir arquivos do acompanhamento correto. | Coberto | Sim | PHP | [Project/MonitoringController](../tests/Feature/Project/MonitoringControllerTest.php) |
| M02 | — | Permitir avanço do fiscal titular e recusar usuário que não é titular. | Coberto | Sim | PHP | [ProjectStageController](../tests/Feature/ProjectStageControllerTest.php) |
| M03 | — | Restringir nova parcela por titular, fase ativa e ciclos restantes. Incrementar ciclo, reabrir Parcela e bloquear Pagamento. | Coberto | Sim | PHP | [ProjectStageFlow](../tests/Feature/ProjectStageFlowTest.php) |
| M04 | — | Enviar diligência, copiar e-mail secundário e isolar conversas por projeto. | Coberto | Sim | PHP | [DiligenceMessageController](../tests/Feature/DiligenceMessageControllerTest.php) |
| M05 | P1 | Na tela, comparar titular e outro fiscal no mesmo projeto ativo. Apenas o titular pode tramitar ou solicitar nova parcela quando houver saldo de ciclos. | Pendente | Não | Cypress | — |
| M06 | P1 | Percorrer dois ciclos pelo navegador. Solicitar nova parcela, preencher a segunda, passar por Pagamento e voltar a Monitoramento. Conferir histórico da primeira e ausência de terceira solicitação. | Pendente | Não | Cypress | — |
| M07 | P2 | Incluir três pareceres com datas distintas, remover o intermediário e salvar. Conferir após recarregar os pares SUITE e data restantes e as observações. | Pendente | Não | Cypress | — |
| M08 | P2 | Sem dados de monitoramento disponíveis para consulta, conferir ação de visualizar a ficha desabilitada. Com ficha e arquivo válido, abrir e verificar o documento do projeto. | Pendente | Não | Cypress | — |
| M09 | P1 | Enviar diligência pela tela com anexo e registrar resposta de teste. Reabrir a conversa, conferir ordem, remetentes e anexo e verificar ausência em outro projeto. | Pendente | Não | Cypress | — |
| M10 | P1 | Simular falha na solicitação da próxima parcela. Manter Monitoramento ativo e o ciclo inalterado. Repetir e conferir incremento único. | Pendente | Não | Cypress | — |
