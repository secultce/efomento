# Botão "Criar CI" — permissão por role

Seção separada do plano de autorização (`docs/planos/autorizacao-etapas.md`) por tratar de outro problema: o botão de criação de CI só habilita para quem tem a permissão Spatie `<fase>.ci.create`.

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
