# API de Gerenciamento de Tarefas (To-Do) — Laravel + Docker + PostgreSQL

API RESTful para gerenciamento de tarefas pessoais desenvolvida em **Laravel 13**, **PHP 8.4**, **Laravel Sanctum**, **PostgreSQL 16** e **Docker** (PHP-FPM + Nginx), com foco em segurança, isolamento estrito de dados entre usuários, arquitetura idiomática e testes automatizados.

---

## Stack e Arquitetura

- **Linguagem / Framework:** PHP 8.4 + Laravel 13
- **Autenticação:** Laravel Sanctum (Personal Access Tokens — Bearer Token)
- **Banco de Dados:** PostgreSQL 16 (container dedicado + banco isolado `todo_api_test` para testes)
- **Infraestrutura:** Docker (`Dockerfile` com PHP 8.4-FPM + Nginx 1.27-alpine + PostgreSQL 16-alpine)
- **Qualidade e Testes:** PHPUnit 12 (Feature Tests rodando contra PostgreSQL 16) + Laravel Pint (PSR-12)

### Diferenciais e Decisões Técnicas Implementadas

- **PostgreSQL 16 via Docker:** Substituição completa do SQLite (tanto na aplicação quanto na suíte de testes), com `healthcheck` (`pg_isready`), volume persistente e script de inicialização automática (`docker/postgres/init-testing-db.sql`) para o banco de testes.
- **Gestão de `.env`:** `.env.example` totalmente documentado servindo como fonte única de verdade para o Laravel e o `docker-compose.yml` (`DB_HOST=postgres`, portas configuráveis e alinhamento de `UID`/`GID` no Linux).
- **Validação em Form Requests:** Classes dedicadas em `app/Http/Requests/Auth/` e `app/Http/Requests/Task/` (`RegisterRequest`, `LoginRequest`, `StoreTaskRequest`, `UpdateTaskRequest`) usando `Rule::enum(TaskStatus::class)` e normalização de e-mail em `prepareForValidation()`.
- **Isolamento de Dados (Anti-BOLA / IDOR) em 2 Camadas:**
  - Coleções e criações sempre partem do relacionamento `$request->user()->tasks()` (e `user_id` fica fora de `#[Fillable]` contra *Ownership Spoofing*).
  - Operações por ID (`show`, `update`, `destroy`) são protegidas pela `TaskPolicy` (`$task->user_id === $user->id`), retornando `403 Forbidden` em tentativas de acesso cruzado.
- **Privacidade e Segurança Adicionais:**
  - **Criptografia de e-mail em repouso (*Blind Index*):** A coluna `users.email` (`TEXT`) usa o cast `encrypted` (AES-256), enquanto unicidade e busca rápida no PostgreSQL acontecem via `users.email_hash` (`VARCHAR(64) UNIQUE`) calculado com HMAC-SHA256 (`User::hashEmail()`).
  - **UUIDv7 nas chaves primárias (`HasUuids`):** `users` e `tasks` usam tipo nativo `uuid` do PostgreSQL (com `uuidMorphs` no Sanctum e `->whereUuid('task')` nas rotas para devolver `404` em IDs malformados), evitando enumeração sequencial sem fragmentar índices B-Tree.
  - **Prevenção de *User Enumeration*:** O login retorna sempre `401 Unauthorized` com mensagem genérica idêntica para senha incorreta ou e-mail inexistente.
  - **Respostas JSON garantidas em `/api/*`:** `redirectGuestsTo` + `shouldRenderJsonWhen` em `bootstrap/app.php` asseguram `401` em JSON mesmo se o cliente omitir `Accept: application/json`.
- **Fluxo Idiomático Laravel (`FormRequest → Controller → Model/Policy → JsonResource`):** Em vez de introduzir DTOs de entrada e camadas artificiais de Service/Repository para um CRUD de ponto de entrada único (evitando *overengineering* / KISS), `FormRequest` assume o contrato de entrada e `API Resource` (`UserResource`, `TaskResource`) assume o DTO de saída.

---

## 1. Como Subir o Projeto (Passo a Passo)

### Pré-requisitos
- Docker e Docker Compose v2 instalados

### Passos

1. **Clone o repositório e acesse a pasta do projeto:**
   ```bash
   git clone https://github.com/Marllon-Wendel2/Aurah-Test.git
   cd Aurah-Test
   ```

2. **Crie o arquivo `.env` a partir do modelo documentado:**
   ```bash
   cp .env.example .env
   ```
   > **Nota de portas locais:** Por padrão, a API responde em `http://localhost:8000` (`APP_PORT=8000`) e o PostgreSQL é exposto na porta `5432` (`FORWARD_DB_PORT=5432`). Se você já tiver um PostgreSQL rodando localmente na porta `5432`, basta alterar `FORWARD_DB_PORT=5433` no `.env` (mantenha `DB_PORT=5432`, que é a porta interna da rede Docker).

3. **Suba os containers (`postgres`, `app` e `nginx`):**
   ```bash
   docker compose up -d --build
   ```

4. **Instale as dependências PHP via Composer dentro do container:**
   ```bash
   docker compose exec app composer install
   ```

5. **Gere a chave criptográfica da aplicação (`APP_KEY`):**
   ```bash
   docker compose exec app php artisan key:generate
   ```

---

## 2. Como Rodar as Migrations

Com os containers rodando, execute exatamente este comando para criar todas as tabelas no PostgreSQL:

```bash
docker compose exec app php artisan migrate
```

Para conferir se a aplicação está no ar (healthcheck):
- `GET http://localhost:8000/up` → retorna `200 OK`.

---

## 3. Como Rodar os Testes Automatizados

A suíte conta com **18 testes automatizados (92 asserções)**, sendo 16 Feature Tests (`AuthTest` e `TaskTest`) executados diretamente contra o banco dedicado **`todo_api_test`** no PostgreSQL 16:

```bash
docker compose exec app php artisan test
```

> **Observação:** Em um clone novo, o container `postgres` cria o banco `todo_api_test` automaticamente na primeira inicialização via `docker/postgres/init-testing-db.sql`. Caso já exista um volume antigo sem esse banco, crie-o uma única vez com:
> ```bash
> docker compose exec postgres psql -U laravel -d todo_api -c "CREATE DATABASE todo_api_test;"
> ```

---

## 4. Documentação da API (Endpoints e Exemplos)

URL Base: `http://localhost:8000/api`

> **Headers recomendados (Postman / Insomnia / HTTP Client):**
> - `Accept: application/json`
> - `Content-Type: application/json` (em requisições com body JSON)
> - `Authorization: Bearer {SEU_TOKEN}` (nas rotas protegidas)

### Visão Geral das Rotas

| Método | Endpoint | Autenticação | Descrição | Status de Sucesso |
|---|---|---|---|---|
| `POST` | `/api/register` | Pública | Registra usuário e retorna Bearer Token | `201 Created` |
| `POST` | `/api/login` | Pública | Autentica usuário e retorna Bearer Token | `200 OK` |
| `POST` | `/api/logout` | Bearer Token | Revoga apenas o Bearer Token atual | `200 OK` |
| `GET` | `/api/user` | Bearer Token | Retorna dados do usuário autenticado | `200 OK` |
| `GET` | `/api/tasks` | Bearer Token | Lista tarefas do usuário (paginadas; aceita `?status=pending\|completed`) | `200 OK` |
| `POST` | `/api/tasks` | Bearer Token | Cria tarefa vinculada ao usuário autenticado | `201 Created` |
| `GET` | `/api/tasks/{task}` | Bearer Token | Exibe uma tarefa específica do usuário | `200 OK` |
| `PUT/PATCH` | `/api/tasks/{task}` | Bearer Token | Atualiza parcial ou completamente uma tarefa do usuário | `200 OK` |
| `DELETE` | `/api/tasks/{task}` | Bearer Token | Remove uma tarefa do usuário | `204 No Content` |

---

### Autenticação

#### 1. Registro — `POST /api/register`
**Body (JSON):**
```json
{
    "name": "Alice Silva",
    "email": "alice@example.com",
    "password": "password123"
}
```

**Resposta (`201 Created`):**
```json
{
    "user": {
        "id": "019b0a1c-4d2e-7b1a-9c3d-123456789abc",
        "name": "Alice Silva",
        "email": "alice@example.com",
        "created_at": "2026-12-10T18:00:00.000000Z"
    },
    "token": "1|plainTextSanctumToken...",
    "token_type": "Bearer"
}
```

#### 2. Login — `POST /api/login`
**Body (JSON):**
```json
{
    "email": "alice@example.com",
    "password": "password123"
}
```

**Resposta (`200 OK`):** Retorna a mesma estrutura JSON com `user`, `token` e `token_type`.  
**Credenciais inválidas (`401 Unauthorized`):**
```json
{
    "message": "Invalid credentials."
}
```

#### 3. Logout — `POST /api/logout`
**Header obrigatório:** `Authorization: Bearer {SEU_TOKEN}`

**Resposta (`200 OK`):**
```json
{
    "message": "Logged out successfully."
}
```

---

### Tarefas (CRUD Protegido)

Todas as rotas abaixo exigem o header `Authorization: Bearer {SEU_TOKEN}`.

#### 1. Criar Tarefa — `POST /api/tasks`
**Body (JSON)** *(o campo `status` é opcional e assume `"pending"` por padrão; valores aceitos: `"pending"` ou `"completed"`)*:
```json
{
    "title": "Estudar Laravel Sanctum",
    "description": "Revisar tokens pessoais e Policies de autorização"
}
```

**Resposta (`201 Created`):**
```json
{
    "data": {
        "id": "019b0a20-8f41-7e90-a123-abcdef123456",
        "title": "Estudar Laravel Sanctum",
        "description": "Revisar tokens pessoais e Policies de autorização",
        "status": "pending",
        "status_label": "Pendente",
        "user_id": "019b0a1c-4d2e-7b1a-9c3d-123456789abc",
        "created_at": "2026-12-10T18:05:00.000000Z",
        "updated_at": "2026-12-10T18:05:00.000000Z"
    }
}
```

#### 2. Listar Tarefas — `GET /api/tasks`
- Retorna apenas as tarefas do usuário autenticado, ordenadas da mais recente para a mais antiga e paginadas (15 por página).
- Suporta filtro opcional por status:
  - `GET /api/tasks?status=pending`
  - `GET /api/tasks?status=completed`

#### 3. Visualizar Tarefa — `GET /api/tasks/{task}`
- Retorna `200 OK` com a tarefa caso pertença ao usuário autenticado.
- Retorna **`403 Forbidden`** caso a tarefa pertença a outro usuário.
- Retorna **`404 Not Found`** caso o UUID não exista ou esteja fora do formato UUID.

#### 4. Atualizar Tarefa — `PATCH /api/tasks/{task}` (ou `PUT`)
Suporta atualização parcial (por exemplo, enviar apenas o status para concluir a tarefa):

**Body (JSON):**
```json
{
    "status": "completed"
}
```

**Resposta (`200 OK`):** Retorna a tarefa atualizada com `"status": "completed"` e `"status_label": "Concluída"`.  
Retorna **`403 Forbidden`** se outro usuário tentar editá-la.

#### 5. Deletar Tarefa — `DELETE /api/tasks/{task}`
- Retorna **`204 No Content`** (corpo vazio) ao excluir com sucesso.
- Retorna **`403 Forbidden`** se outro usuário tentar excluí-la.

---

## 5. Transparência no Uso de IA

- **Você utilizou IA durante o desenvolvimento deste teste?** Sim.
- **Divisão de esforço no planejamento e raciocínio lógico:** Eu 70% / IA 30%.
- **Divisão no esforço de escrita de código:** Eu 60% / IA 40%.
- **Como utilizei a IA:** Como este foi meu primeiro projeto prático com Laravel, utilizei a IA como mentoria técnica para aprender as convenções do framework, discutir trade-offs arquiteturais (como *Blind Index* para criptografia de e-mail, UUIDv7 no PostgreSQL, `FormRequest`/`API Resource` vs. DTOs extras e PostgreSQL nos testes), pesquisar documentação, revisar meu código e organizar o desenvolvimento em tarefas passo a passo com registro estruturado de decisões técnicas — aplicando uma versão simplificada do fluxo de trabalho inspirado em [marciobarruda/oagente.esquece](https://github.com/marciobarruda/oagente.esquece).
