# Mobile (BFF)

Linguagem do suporte a clientes empacotados (Tauri, Electron ou outro) que o
projeto ganha com a opção `--mobile`. O web continua sendo o primeiro cliente
do mesmo backend.

## Language

**Mobile**:
A opção do instalador (`--mobile`) que adiciona a API de tokens e o cliente `mobile/`. Não é um módulo: é uma capacidade que cada módulo estende com a sua fatia.
_Avoid_: módulo Mobile, app nativo

**BFF**:
O próprio backend do boilerplate, que responde ao web (Inertia) e aos shells (JSON em `/api/v1`) com o formato que cada cliente precisa.
_Avoid_: gateway, API pública

**Shell**:
O empacotador que o usuário escolhe para o cliente (Tauri, Electron ou outro). O boilerplate não o fornece nem depende dele.
_Avoid_: wrapper, container

**Casco**:
A pasta `mobile/` da raiz: Vite, router, boot, cache offline e componentes de UI compartilhados. Não conhece nenhum módulo; descobre as fatias por glob.
_Avoid_: app, host

**Fatia mobile**:
A pasta `Modules/<Nome>/mobile/` com as telas, as chamadas e as rotas que um módulo oferece ao cliente, ao lado da sua fatia de API (`routes/api.php`).
_Avoid_: módulo mobile, plugin

**Contribuição de sessão** (`MobileSessionContributor`):
O que um módulo acrescenta ao `GET /api/v1/me` (por exemplo `user`, `permissions`, `features`) sem importar outro módulo. O core só conhece a interface.
_Avoid_: provider de dados, hook

**Foto de sessão**:
A resposta de `GET /api/v1/me`: tudo que o cliente precisa saber sobre o usuário num mesmo instante, guardada offline como um bloco só.
_Avoid_: bootstrap, perfil

**Modo offline**:
O cliente abre sem rede com a última foto de sessão em cache, mostra que os dados são antigos e atualiza sozinho quando a rede volta. Hoje só de leitura.
_Avoid_: sincronização, PWA
