# Mobile é uma capacidade opcional, organizada por módulo, sobre REST

`--mobile` não é um módulo: cada módulo oferece a sua fatia de API (`routes/api.php`) e a sua fatia mobile (`Modules/<Nome>/mobile/`), e o casco `mobile/` as junta por glob, como o web faz com as páginas. A autenticação é por token pessoal do Sanctum (cookie não funciona nas origens de webview), a autorização reaproveita as Policies e as flags, e `GET /api/v1/me` devolve uma foto de sessão montada por contribuições de cada módulo, para o offline nunca misturar permissões de ontem com flags de hoje.

## Considered Options

- **Módulo `Mobile` único**: obrigaria cada módulo a ter uma pasta dentro dele ou o `Mobile` a conhecer todos; descartado.
- **GraphQL**: resolve a composição entre módulos, mas traz servidor de schema, autorização por campo e negação como 200; o primeiro corte são três leituras. Reavaliar se as telas passarem a precisar de consultas compostas.
- **Cookie de sessão (modo SPA do Sanctum)**: exige o mesmo site entre app e API; quebra em `tauri://localhost`.
- **Três endpoints de leitura**: cada módulo dono do seu dado, mas o cliente offline podia juntar permissões e flags de instantes diferentes.

## Consequences

- O core ganha a interface `MobileSessionContributor` e um `MeController`; o `uninstall.php` do `mobile/` os remove junto com `Modules/*/mobile/`, as rotas `/api/v1`, o `HasApiTokens`, a migration de tokens e o pacote `laravel/sanctum`.
- O offline é só de leitura (stale-while-revalidate com `@tanstack/vue-query`); a fila de escrita fica para quando existir um endpoint de escrita.
