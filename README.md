# Laravel Boilerplate

Boilerplate para novos projetos Laravel com feature flags, RBAC, Redis, Horizon e RustFS já configurados.

## Stack

- **Laravel 13** (PHP 8.5+) servido por **Octane/Swoole**
- **Inertia.js** para o front-end (sem API separada)
- **PostgreSQL** como banco principal
- **Redis** para cache e sessão
- **Redis + Laravel Horizon** para filas — `high`, `medium` e `low`, cada uma com seu pool de workers (dashboard em `/horizon`)
- **Reverb** para broadcasting em tempo real
- **RustFS** (S3-compatível) para armazenamento de arquivos
- **Laravel Pennant** para feature flags
- **Spatie Permission** para RBAC
- **KSUIDs** como chave primária de todos os models (27 caracteres, ordenáveis por data de criação, seguros para expor em URLs — em vez de inteiros auto-incrementais)

Todos os serviços rodam via Docker Compose; nada disso precisa estar instalado localmente.

## Arquitetura

O código de domínio é organizado em módulos (`Modules/Identity`, `Profile`,
`Presence`, `FeatureFlags`, `Permissions`, mais os opcionais `Observability` e
`Ai`), não num `app/` único — cada domínio tem seus próprios controllers,
models, rotas, migrations e traduções, isolados dos demais. Para o mapa
completo, os diagramas e como criar um módulo novo, veja
[MODULES.md](MODULES.md).

Duas partes têm documentação própria: [QUEUES.md](QUEUES.md) para filas,
Horizon e progresso de jobs, e [AI.md](AI.md) para o assistente.

## Criando um novo projeto

O instalador precisa, no host, de PHP 8.5 ou superior, `composer` e `npm`, e
confere isso antes de baixar qualquer coisa. O projeto gerado, esse sim, roda em
Docker.

Instale o instalador uma vez por máquina:

```bash
composer global require ferrazrezende/boilerplate-installer
```

Depois, para cada novo projeto:

```bash
boilerplate new meu-app
```

Sem nenhuma flag, num terminal, ele abre um seletor para marcar o que incluir
(`--no-interaction` assume nada). Isso baixa este repositório, copia `.env.example` para `.env`, roda
`composer install`/`npm install` e remove os módulos opcionais que você não
pediu. Eles moram aqui ligados, para serem desenvolvidos, revisados e testados
como o resto — o instalador é quem tira.

| Flag | O que faz |
|------|-----------|
| `--obs` | Mantém o módulo **Observability**: progresso de job ao vivo e a tela `/system/jobs`, com as filas, a capacidade de cada uma e o que está rodando |
| `--ai` | Mantém o assistente: [Laravel AI SDK](https://laravel.com/docs/ai-sdk) com chat na landing page e dentro do app, falando o protocolo [AG-UI](https://docs.ag-ui.com) |
| `--mobile` | Mantém o app mobile (`mobile/`, Vue 3) e a API de tokens em `/api/v1`: login, registro, logout, `GET /api/v1/me`, dispositivos conectados (`/api/v1/tokens`), autorização de canais de broadcast por token e escritas offline idempotentes (`Idempotency-Key`). Sem a flag saem também o Sanctum e a API pública de features, que autenticava por token |
| `--mvc` | Gera no layout MVC plano do Laravel, sem a camada de módulos |
| `--ref` | Branch, tag ou commit do boilerplate a baixar (padrão: a tag igual à versão do instalador; num checkout do instalador, `main`) |
| `--force`, `-f` | Substitui o diretório de destino se ele já existir. O projeto antigo só sai do lugar quando o novo está pronto; `.`, `..`, a home e pastas que contêm o diretório atual são recusados |

As flags combinam:

```bash
boilerplate new meu-app --obs --ai
```

## Rodando localmente

```bash
make setup   # build + up + composer install + migrate + npm build
make up      # sobe os containers
make down    # derruba os containers
```

Veja `make help` para a lista completa de comandos (`shell`, `artisan`, `migrate`, `test`, `pint`, ...).

Como o app roda em Octane, alterações em PHP só valem depois de recarregar os workers:

```bash
make octane-reload
```

## Imagem de produção

O `docker compose` usa o estágio `dev` do `Dockerfile`, com Composer e Node
dentro e o projeto montado por cima. Para deploy, o estágio final é outro:

```bash
docker build -t meu-app \
  --build-arg VITE_APP_NAME="Meu App" \
  --build-arg VITE_REVERB_APP_KEY=<chave> \
  --build-arg VITE_REVERB_HOST=ws.meuapp.com \
  --build-arg VITE_REVERB_PORT=443 \
  --build-arg VITE_REVERB_SCHEME=https .   # estágio production
```

As `VITE_*` entram no bundle na hora do build (o `.env` não está no contexto),
então a chave e o endereço do Reverb têm de ser passados como `--build-arg`.

Ele leva só o código, o `vendor` sem pacotes de dev e os assets já
compilados, e roda como `www-data`, com OPcache sem revalidar arquivos e um
`HEALTHCHECK` em `/up`. O `.env` fica de fora pelo `.dockerignore` — a
configuração entra por variáveis de ambiente do orquestrador.

Ao subir, o entrypoint roda `migrate --force --isolated` e guarda em cache a
config, as rotas, os eventos e as views. **Nenhum seeder roda em produção**:
os papéis e permissões padrão vêm de uma migration. Se alguma credencial do
`.env.example` (`DB_PASSWORD=secret`, `REVERB_APP_SECRET`, ...) ou
`APP_DEBUG=true` estiver em uso, o entrypoint imprime um aviso vermelho e
grande; troque antes de publicar. Para criar o primeiro admin, use o tinker.

A mesma imagem roda os outros processos, trocando o comando. Eles não devem
migrar, então ponha `RUN_MIGRATIONS=false` neles:

```bash
php artisan horizon                          # filas
php artisan schedule:work                    # tarefas agendadas
php artisan reverb:start --host=0.0.0.0      # websocket
```

Sem o Horizon os jobs não rodam, sem o scheduler a limpeza diária não
acontece e sem o Reverb a presença e o progresso dos jobs ficam mudos.

## Atualizando um banco que já existia (Postgres 16 para 19)

A imagem do Postgres a partir da 18 guarda os dados em `/var/lib/postgresql`
(um subdiretório por versão), não mais em `/var/lib/postgresql/data`. Um
volume criado na 16 não é lido pela 19, e os dados não migram sozinhos. Para
quem já tem um volume:

```bash
docker compose exec -T postgres pg_dumpall -U "$DB_USERNAME" > dump.sql   # ainda na imagem antiga
docker compose down
docker volume rm <projeto>_postgres_data
docker compose up -d postgres                                               # já na imagem nova
docker compose exec -T postgres psql -U "$DB_USERNAME" -d postgres < dump.sql
```

Clone novo não precisa de nada disso.

## Testes

```bash
make test
```
