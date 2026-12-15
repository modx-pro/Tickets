# MODX 3 spike — inventory audit (Phase A input)

Status: audit only. No code converted yet. Branch base: `681b4aa` (post-1.15.0,
includes #277/#281). Epic: #262. Gate criteria for ending the spike: package
builds and installs on MODX 3.x, `TicketComments` works end-to-end (render +
create via processor) on pdoTools3.

Counts below were re-verified by grep on this branch (2026-12-15) and match
the #262 inventory, with deltas noted.

## Inventory (verified)

| Area | Count | Notes |
|---|---|---|
| Schema objects | 12 | `Ticket`, `TicketsSection` extend `modResource`; 4× `xPDOSimpleObject` (`TicketFile`, `TicketThread`, `TicketTotal`, `TicketView`); 6× `xPDOObject` (rest). 12 generated stubs under `model/tickets/mysql/` (+ maps). |
| Processors | 52 | 35 mgr + 17 web. Bases: 10× `modObjectUpdateProcessor`, 5× `modObjectCreateProcessor`, 3× `modObjectGetProcessor`, 2× `modObjectRemoveProcessor`, 8× `modProcessor`, rest via `require_once` of core resource processors. |
| Hard core requires | 10 files | mgr/web ticket+section create/update/delete/unpublish/undelete `require_once MODX_CORE_PATH . 'model/modx/processors/resource/*.class.php'` — resource-class coupling, highest-risk rewrite area (#262). |
| Mgr controllers | 7 | `controllers/home`, `section/{create,update,data}`, `ticket/{create,update,data}` — ExtJS hacks (`$this->head['html']`, `OnDocFormSave` flows). |
| Mgr ExtJS assets | 23 JS files | 21 reference `Ext.*` directly. MODX 3 manager is still ExtJS-based, but connector/controller APIs differ. |
| Snippets using pdoTools 2 `pdoFetch` directly | 6 | `TicketComments`, `getComments`, `getSections`/`getTickets`, `TicketLatest`, `TicketMeta`. Plus `TicketForm`/`subscribeAuthor` via `Tickets::getChunk()`. |
| `getService()` string paths | 53 call sites | All MODX 2 class-string style (`modX`, `Tickets`, `pdoFetch`, `mail.modPHPMailer`, processors…). |
| Resolvers / build transport | 8 resolvers | `resolve.{setup,tables,tables_values,settings,policy,sources,actionfields,upgrade}.php` on removed MODX 2 transport APIs. |
| Cron + bootstraps | 3 cron + 2 entry points | `cron/{mail_queue,rebuild_rating,remove_votes}.php`, `assets/.../action.php`, `assets/.../connector.php` — MODX 2 `index.php` bootstraps. |
| Chunk output modifiers | Fenom-incompatible | Chunks use MODX 2 parser modifiers (`[[+x:htmlent]]`, `[[+x:notempty]]`, `[[+modx.user.id:isloggedin...]]` in wrapper). MODX 3 renders chunks via Fenom: modifiers must be re-expressed; chunk **names** `tpl.Tickets.*` stay for BC per #262. |

## Conversion map (direction, not yet implemented)

1. **Model/schema** — regenerate from `tickets.mysql.schema.xml` with MODX 3
   xPDOManager (namespaced bases `MODX\Revolution\…`); keep table names
   (`modx_tickets_*`) identical so the 1.x→2.0 data-upgrade resolver is a
   straight table reuse. Reference layout: modx-pro/pdoTools3.
2. **Processors** — the 10 `require_once` resource processors are the risk
   core: MODX 3 resource processors are namespaced classes; subclassing vs
   composition decision needed per action (see Risks).
3. **Snippets** — port the 6 `pdoFetch` call sites to pdoTools3; watch API
   drift (`defineChunk`, `idx`, `fastMode` semantics per #262). `TicketComments`
   is the gate snippet: render + processor-create on pdoTools3.
4. **Controllers/mgr** — 7 controllers + ExtJS panel: MODX 3 controllers are
   namespaced classes rendered via manager templates; `data` controllers
   become plain processors.
5. **Build/CI** — MODX 3 transport vehicles (`xPDO\Transport\…` manifest
   format) instead of MODX 2 `modTransportProvider` vehicles; CI matrix
   PHP 8.2–8.5 × MODX 3.x modelled on pdoTools3 (install via setup.xml on
   MODX 3, package build, Integration/Smoke suites). Tests port mechanically
   (same layout; HTTP smoke needs the MODX 3 connector path verified).
6. **Front-end** — reuse 1.15.0 vanilla assets + `tickets-editor.js` as-is
   (no jQuery seams left except the optional host-page event shim).
7. **Mail/cron** — `modPHPMailer` service name/API differs in MODX 3;
   `TicketQueue::Send()` mailer calls need the MODX 3 mail service.
   Cron bootstrap: MODX 3 `index.php` API mode equivalent exists.
8. **Jevix boundary** — keep fail-closed contract; abstract sanitizer behind
   `Tickets::Jevix()` so a MODX 3 Jevix (or bundled alternative) slots in
   without touching processors. Availability/API on MODX 3 unverified.

## Decisions still needed from maintainers (from #262)

- Repository name (`Tickets3`?) and version (2.0.0 vs 1.0.0).
- Minimum MODX 3.x version.
- Jevix on MODX 3: availability and `process()` API.
- FormIt: no MODX 3 release — drop or reimplement validation?
- ms2Gallery integration: drop or adapt?

## Risks

- Resource-processor coupling (10 hard requires): permissions/tree behaviour
  can silently change in rewrite.
- pdoTools3 drift silently changing listing output (gate snippet covers
  `TicketComments` only; `getTickets`/`TicketLatest` need their own smokes).
- Fenom chunk rendering: modifier re-expression can change escaping
  (`htmlent` semantics) — security-sensitive in comment chunks.
- Data upgrade: 1.x tables must survive untouched; needs a dump-based
  resolver test before any schema "cleanup".

## Proposed next increments (after this audit)

1. Build skeleton: `build.transport.php` MODX 3 vehicles + CI install job
   (package installs on MODX 3.0.x, no runtime features yet).
2. Model regeneration + `Tickets` service namespace wiring; schema tests.
3. `TicketComments` gate: snippet port to pdoTools3 + comment/create
   processor + chunk Fenom pass; HTTP smoke against MODX 3.
4. Remaining snippets/processors in dependency order; mgr controllers last.

## Increment 1 (build skeleton) — assumptions and status

Implemented on `spike/modx3-build-skeleton` (PR into `modx3`):

- Repository/version assumptions (maintainer decisions still open in #262):
  package stays `Tickets`/`tickets` 2.0.0-pl in this repo for the spike;
  separate `Tickets3` repo can rename later. Target runtime: MODX 3.2.4,
  PHP 8.2 (CI job), `requires: php >=8.2.0, modx >=3.0.0`.
- `_build/build.config.php` — MODX 3 const style (mirrors pdoTools3).
- `_build/build.transport.php` — namespaced builders (`modPackageBuilder`,
  `modCategory::class`, `modTransportPackage::class`), error service via
  `$modx->services`, same vehicles as 1.x (settings/events/policies/
  policytemplates/category with snippets+chunks+plugins/resolvers).
  Menu vehicle dropped: MODX 3 removed `modAction`; mgr menu returns
  with the controllers increment.
- `_build/build.model.php` — MODX 3 bootstrap (`vendor/autoload.php`),
  generator via manager; generated output located recursively for the
  modUser composite append. Committed MODX 2 stubs deleted; the zip
  build regenerates the model (schema now `Tickets\Model` package,
  FQCN extends, explicit `class_key` defaults on resource classes).
- Data files + resolvers — core class literals ported to
  `MODX\Revolution\…` FQCNs, tickets classes to `Tickets\Model\…`,
  `addPackage(..., 'Tickets\\Model\\')`; `addExtensionPackage` calls
  removed (namespace vehicle covers registration); `resolve.upgrade`
  MODX 2 `modAction` cleanup dropped; `resolve.setup` Jevix/pdoTools
  dependency install ported mechanically but unverified on MODX 3
  (failures there are logged, install continues).
- CI: new `.github/workflows/modx3.yml` (MODX 3.2.4 zip + CLI setup +
  `ci-install-package.php` + `_build/ci-verify-modx3-install.php`
  artifact checks). `tests.yml` integration/package jobs are gated
  off for the `modx3` line; lint/unit still run.

Not yet converted (later increments): runtime classes under
`model/tickets/*.class.php` (still MODX 2 globals), processors,
controllers, snippets to pdoTools3, Fenom chunk pass, mail service,
cron/action bootstraps.

## Increment 2 (model classes) — status

- Generated model committed under `model/tickets/Model/` (namespace
  `tickets\Model`; lowercase first segment so the path is identical on
  case-insensitive and case-sensitive filesystems), with the 12
  hand-written entity classes merged into the generated subclasses
  (MODX 2 files under `model/tickets/*.class.php` removed; the
  `Tickets` service remains for increment 3).
- `build.model.php` now regenerates only when the committed metadata
  is absent — blind regeneration would overwrite merged methods.
  The MODX 2-style modUser `AuthorProfile` metadata append is not
  ported (v3 metadata format differs); revisit with the service port.
- CI verify adds a CRUD smoke (TicketThread + TicketQueue roundtrip)
  on the merged classes.

## Increment 3 (Tickets service) — status

- `Tickets` service ported to namespace `Tickets` (file stays at
  `model/tickets/tickets.class.php`): entity imports
  `tickets\Model\*`, core classes via `MODX\Revolution\…` literals,
  `addPackage('tickets\Model', …)`.
- Namespace bootstrap (`core/components/tickets/bootstrap.php`, loaded
  by MODX 3 `_initNamespaces`): requires the service class and
  registers a `tickets` service factory on `$modx->services`.
- CI installs pdoTools3 from source before Tickets (auto-install);
  verify instantiates the service, initializes `web`, and renders a
  comment node via `templateNode` + pdoTools3 `getChunk`.
- Not yet ported (increment 4): processors (`runProcessor('web/…')`
  names in the service), snippets to pdoTools3, MODX 2 `getService`
  multi-arg calls (ms2Gallery/FormIt), Fenom chunk pass.
