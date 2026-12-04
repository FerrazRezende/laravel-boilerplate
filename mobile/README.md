# mobile

App Vue 3 (Vite, TypeScript, vue-router) que fala com a API de tokens em
`/api/v1`. É agnóstico de shell: o build gera um `dist/` estático que você
embrulha com Tauri, Electron ou o que preferir.

```bash
npm install
npm run dev      # servidor de desenvolvimento
npm run build    # gera dist/
npm test         # vitest: cliente da API, cache e estado offline
```

## Como o app encontra as telas

Cada módulo traz a sua fatia: `Modules/<Nome>/mobile/routes.ts` (ou
`mobile/src/features/<nome>/routes.ts` no layout `--mvc`) exporta as rotas, e o
casco as descobre por glob. Um módulo novo entra só com a sua pasta, sem editar
o casco. Uma rota com `meta: { auth: true }` exige token; quem não tem é levado
à rota chamada `login`.

## Configuração

- `VITE_API_URL` — origem da API (ex.: `https://api.exemplo.com`). Vazio usa a
  mesma origem, bom para `npm run dev` atrás de um proxy.
- A API só aceita as origens listadas em `CORS_ALLOWED_ORIGINS` no `.env` do
  Laravel. O padrão cobre as origens do webview do Tauri
  (`tauri://localhost`, `http://tauri.localhost`, `https://tauri.localhost`);
  acrescente a origem do seu shell se for outra.
- O token fica no `localStorage`. Em um shell nativo, troque as três funções de
  `src/lib/token.ts` pelo keychain do sistema.

## Offline

A foto de sessão (`GET /api/v1/me`) é guardada com `@tanstack/vue-query` e
persistida no `localStorage` por até 7 dias. Sem rede, a tela abre com a última
foto e avisa que são dados salvos; ao voltar a rede, ela se atualiza sozinha. Um
401 com rede (token revogado ou expirado) apaga o token e esse cache e leva ao
login. O offline é só de leitura.

## Dispositivos, realtime e escritas na fila

- `GET /api/v1/tokens` lista os dispositivos da conta (o atual vem com
  `current: true`); `DELETE /api/v1/tokens/{id}` revoga um e `DELETE /api/v1/tokens`
  revoga todos os outros. O servidor guarda no máximo 10 tokens por usuário e
  apaga os mais antigos no login.
- Canais privados e de presença se autorizam em `POST /api/v1/broadcasting/auth`
  com o token no `Authorization: Bearer`, não com cookie.
- Uma escrita enfileirada offline deve mandar um `Idempotency-Key` novo por
  operação (um UUID) e reaproveitá-lo só ao repetir a mesma requisição: o servidor
  responde a repetição com a primeira resposta, sem aplicar de novo. Hoje vale
  para `PUT /api/v1/presence/status`.

## Empacotando com Tauri

```bash
npm run build
npm create tauri-app@latest   # ou `npx tauri init` num projeto existente
```

No `tauri.conf.json`, aponte o frontend para o build (os assets são relativos,
então abrem de qualquer origem):

```json
{ "build": { "frontendDist": "../dist" } }
```

Electron segue a mesma ideia: carregue o `dist/index.html` na janela
(`win.loadFile('dist/index.html')`). O router usa hash history justamente
porque um shell empacotado não tem servidor para responder links diretos.
