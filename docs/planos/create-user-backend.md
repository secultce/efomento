# Plano — Backend de cadastro de usuário (com upload de avatar)

## Contexto

O dialog `CreateUserDialog.vue` (já implementado e testado visualmente) coleta nome, email, senha, papel/função, CPF, matrícula e foto, mas o `submit()` hoje é só um placeholder client-side — não existe nenhuma rota, controller, service ou form request de backend para efetivamente criar o usuário. O objetivo deste plano é fechar esse ciclo: persistir o usuário (incluindo papel via Spatie e avatar via o sistema de arquivos já existente no projeto), com o mínimo de código novo possível, reaproveitando padrões já estabelecidos (`NoticeController`/`NoticeService`/`NoticeStoreRequest` como modelo de Controller fino + Service + FormRequest; `FileService`/`HasFiles`/morph map como modelo de upload de arquivo).

Confirmado por leitura direta do código — **nenhuma migration nova é necessária**: `users.cpf` e `users.registration_number` já existem (`2026_03_20_000001_add_supervisor_fields_to_users_table.php`, ambos `unique`+`nullable`), a tabela `files` já é genérica e suporta qualquer `grp` novo, e roles já são geridas via Spatie Permission.

Decisões já validadas:
- **CPF e matrícula ficam opcionais (`nullable`) no backend**, espelhando o schema — o frontend continua exigindo por UX, mas a API aceita omissão.
- **Se o upload da foto falhar, o cadastro do usuário NÃO é revertido** (comportamento tolerante): o usuário é sempre criado; falha de upload apenas é logada (`report()`), o usuário fica sem avatar.
- Coluna legada `profile_picture` (não usada em lugar nenhum do código) é **deliberadamente ignorada** — o avatar usa o pipeline `File`/`grp='avatar'`, não essa coluna.

## Implementação

> **Atualização pós-implementação**: o passo original "1. Morph map" foi **descartado** — ver seção "Desvios do plano original" no final deste documento. `User` **não** foi registrado no morph map global, e o model não usa a trait `HasFiles`.

### 1. Model — `app/Models/User.php`
Adicionar um método de conveniência que consulta `File` diretamente com o alias `'user'` fixo (mesmo valor que `FileService` já gera via fallback, sem depender do morph map global):
```php
public function avatarFile(): ?File
{
    return File::query()
        ->where('object_type', 'user')
        ->where('object_id', $this->getKey())
        ->where('grp', 'avatar')
        ->latest()
        ->first();
}
```
(`File` está no mesmo namespace `App\Models`, não precisa de `use` explícito)

### 3. FormRequest — `app/Http/Requests/User/StoreUserRequest.php` (novo)
- `authorize()`: `true` (rota já gateada por `middleware('role:super_admin')`).
- `rules()`:
```php
[
    'name' => ['required', 'string', 'max:255'],
    'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
    'password' => ['required', Password::defaults(), 'confirmed'],
    'cpf' => ['nullable', 'string', 'max:14', Rule::unique('users', 'cpf')],
    'registration_number' => ['nullable', 'string', 'max:30', Rule::unique('users', 'registration_number')],
    'role' => ['required', 'string', Rule::in(\App\Enums\Role::values())],
    'photo' => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
]
```
- `messages()`: mensagens em PT-BR (name/email obrigatórios, email/cpf/registration_number únicos, password confirmed, role inválida, photo image/mimes/max) — seguir o estilo de `NoticeUpdateRequest`.

### 4. Service — `app/Services/UserService.php` (novo)
```php
class UserService
{
    public function __construct(private readonly FileService $fileService) {}

    public function create(array $data, ?UploadedFile $photo = null): User
    {
        $role = $data['role'] ?? null;
        unset($data['role'], $data['photo'], $data['password_confirmation']);

        $user = DB::transaction(function () use ($data, $role) {
            $user = User::create($data);
            if ($role) {
                $user->assignRole($role);
            }
            return $user;
        });

        if ($photo) {
            try {
                $this->fileService->upload($user, $photo, 'avatar');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $user;
    }
}
```
Pontos-chave:
- `role`/`photo`/`password_confirmation` não são fillable — removidos do array antes do `User::create()`.
- `password` não precisa `Hash::make()` manual (cast `'password' => 'hashed'` do model já cuida disso).
- Transação cobre **apenas** criação do usuário + atribuição de papel (tudo-ou-nada nisso); upload da foto fica **fora** da transação e é tolerante a falha, conforme decidido.

### 5. Controller — `app/Http/Controllers/UserController.php`
- Injetar `UserService` via constructor promotion.
- Novo método:
```php
public function store(StoreUserRequest $request): RedirectResponse
{
    try {
        $this->userService->create($request->validated(), $request->file('photo'));
    } catch (Throwable $e) {
        report($e);
        return back()->withErrors(['general' => 'Não foi possível cadastrar o usuário. Tente novamente.']);
    }

    return redirect()->route('groups.index')->with('success', 'Usuário cadastrado com sucesso.');
}
```

### 6. Rota — `routes/web.php`
Dentro do grupo existente `Route::middleware('role:super_admin')->group(...)` (linhas 143-150, junto de `groups.index`/`groups.update`/`users.assign-role`/`users.remove-role`):
```php
Route::post('/usuarios', [UserController::class, 'store'])->name('users.store');
```

### 7. Frontend — `resources/js/Pages/Groups/CreateUserDialog.vue`
- Renomear a key do form `matricula` → `registration_number` (no `useForm({...})`, no `v-model` do campo "Matrícula" e adicionar `:error="form.errors.registration_number"` no `FormField`).
- Implementar `submit()` de verdade (troca o `TODO` atual):
```js
async function submit() {
    const { valid } = await formRef.value.validate();
    if (!valid || form.errors.password_confirmation) return;

    form.post(route('users.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showAlert({
                alertTitle: 'Usuário cadastrado',
                alertMessage: 'O usuário foi cadastrado com sucesso.',
                confirmText: 'Entendi',
            });
            close();
        },
    });
}
```
- Importar e usar `useAlert` (`import { useAlert } from '@/Composables/useAlert'; const { showAlert } = useAlert();`) — mesmo padrão já usado em `Groups/Users.vue` para ações de usuário/role, mantendo consistência dentro da mesma página (não introduzir `useSnackbar` aqui).
- Erros de validação do backend já aparecem automaticamente nos campos via `form.errors.*` (não precisa lógica extra no `onError`).
- Não mexer no campo "Setor" (confirmado fora de escopo).

### 8. Testes
Criar em `tests/Feature/User/`, seguindo o padrão de `tests/Feature/Notice/StoreValidationTest.php` (`RefreshDatabase`, `actingAs`, `post(route(...))`). Como a rota está atrás de `role:super_admin`, o `setUp()` de cada classe deve criar um usuário admin e atribuir a role antes de `actingAs`:
```php
$this->admin = User::factory()->create();
$this->admin->assignRole(\App\Enums\Role::SUPER_ADMIN->value);
```

**`StoreValidationTest.php`**: nome/email/senha obrigatórios, email único, senha confirmada, role obrigatória e deve existir, cpf/registration_number únicos quando informados, e um teste confirmando que cpf/registration_number são opcionais (submissão sem eles não gera erro de sessão).

**`StoreTest.php`**: criação com sucesso (`assertDatabaseHas('users', [...])`, `assertRedirect(route('groups.index'))`), role atribuída (`$user->hasRole(...)`), senha hasheada.

**`StoreAvatarTest.php`**: com `Storage::fake(config('efomento.file_disk', 'public'))`:
- foto enviada → `assertDatabaseHas('files', ['object_type' => 'user', 'object_id' => $user->id, 'grp' => 'avatar'])` + `Storage::disk(...)->assertExists(...)`.
- sem foto → usuário criado, nenhum registro em `files` para esse `object_id`.
- arquivo não-imagem (`UploadedFile::fake()->create('doc.pdf')`) → `assertSessionHasErrors('photo')`.
- arquivo maior que 5MB → `assertSessionHasErrors('photo')`.

`UserFactory` não precisa ser alterada (não popula `cpf`/`registration_number`, o que é compatível com ambos serem `nullable`/`unique` — múltiplos `null` não colidem).

## Ordem de implementação
1. Morph map (`AppServiceProvider`)
2. `User` model (`HasFiles` + `avatarFile()`)
3. `StoreUserRequest`
4. `UserService`
5. `UserController::store`
6. Rota `users.store`
7. Testes backend (`php artisan test --filter=User`)
8. Frontend (`CreateUserDialog.vue`)
9. Verificação manual end-to-end no navegador

## Verificação
- `docker compose exec app php artisan route:list --name=users` — confirmar `users.store` registrada com método POST.
- `docker compose exec app php artisan test --filter=User` — todos os testes novos passando.
- `docker compose exec app ./vendor/bin/pint` — formatação PHP.
- `docker compose exec vite npx eslint resources/js/Pages/Groups/CreateUserDialog.vue --fix` — lint do frontend.
- Teste manual no navegador (fluxo já usado nesta sessão): abrir `/grupos`, clicar "cadastrar novo usuário", preencher todos os campos incluindo uma foto, submeter, confirmar que o alert de sucesso aparece, o dialog fecha, o novo usuário aparece na lista (aba "Todos os usuários"), e que existe um arquivo em `storage/app/public/user/{id}/...` e um registro correspondente na tabela `files` com `grp=avatar`.
- Teste manual de caso de erro: tentar cadastrar com email já existente, confirmar mensagem de erro no campo correto.

## Desvios do plano original (descobertos durante a implementação)

1. **`User` não foi adicionado ao morph map global.** Ao implementar o passo 1 (morph map), a suíte de testes revelou que `Illuminate\Notifications\HasDatabaseNotifications` (usado pelo trait `Notifiable`, já presente em `User`) também depende do morph map global para resolver `notifiable_type` via `getMorphClass()`. Registrar `'user' => User::class` fez `User::getMorphClass()` passar a retornar `'user'` em vez de `App\Models\User`, quebrando `NotificationServiceTest` (6 testes), que cria notificações com `notifiable_type` gravado como classe literal. Como não era do escopo mexer no sistema de notificações, a solução foi **não registrar `User` no morph map** e, em vez de usar a trait `HasFiles` (que depende do morph map via `getMorphClass()`), o método `avatarFile()` consulta `File` diretamente com o alias fixo `'user'` — o mesmo valor que `FileService::getMorphAlias()` já gera via fallback (`Str::snake(class_basename($entity))`) quando a classe não está no morph map. O resultado funcional é idêntico (registros em `files` com `object_type='user'`), só não passa pela trait genérica.

2. **Bug pré-existente corrigido**: `App\Services\FileService::getMorphAlias()` e `App\Http\Controllers\FileController::store()` chamavam `Relation::getMorphMap()`, método que não existe no Laravel 13 instalado (o correto é `Relation::morphMap()`, que retorna o mapa atual quando chamado sem argumentos). Esse código nunca havia sido exercitado por um teste antes; foi corrigido nos dois arquivos como parte desta implementação (bug em código compartilhado, não relacionado à feature de usuário em si, mas bloqueava qualquer chamada real a `FileService::upload()`).

## Status

Implementado e testado (2026-07-21): migração de rota/controller/service/request criados, avatar funcionando via `FileService`, 3 arquivos de teste novos (`tests/Feature/User/{StoreValidationTest,StoreTest,StoreAvatarTest}.php`), suíte completa (398 testes) passando, Pint e ESLint limpos. Falta apenas a verificação manual end-to-end no navegador (ver checklist de Verificação acima).
