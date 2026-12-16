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

## Increment 4 (TicketComments gate) — green (PR #287)

- Web comment processors ported (`Tickets\Processors\Web\Comment\{Create,Update,Get}`
  on MODX 3 Model processor bases); service `runProcessor` calls for
  create/update/get now use processor FQCNs.
- `TicketComments` snippet ported (direct `Tickets` construction,
  `tickets\Model\*` class strings, pdoTools3 `pdoFetch` service, Fenom
  `fastMode=false`).
- `action.php` bootstraps MODX 3 (`index.php` API mode) and constructs
  the service directly.
- Namespace bootstrap registers both the `Tickets\Tickets` service
  factory (`tickets` in `$modx->services`) and a `Tickets\Processors\`
  autoloader mapping to `processors/<lowercase path>.class.php`.
- CI installs Jevix (`fix/modx3-support` branch) and runs
  `_build/ci-smoke-modx3-comments.php`: page render with a seeded
  comment over `php -S`, then a guest `comment/save` POST through
  `action.php` with DB persistence check. `MODX 3 spike` and `Tests`
  jobs are green (`SMOKE3_OK`).

### API drift found while porting the gate

- **Autoload order**: MODX 3's xPDO `loadClass()` consults Composer's
  classmap; a failed lookup is recorded in `ClassLoader::$missingClasses`
  for the whole request, so `addPackage('tickets\Model')` must run
  before the first `getObject()`/`getOne()`. `action.php` registers the
  package early from `tickets.core_path`; later PSR-4 registration
  cannot repair a poisoned lookup.
- **Query aliases**: `leftJoin`/`innerJoin` class arguments are FQCNs,
  but the alias argument must be the short relation alias
  (`TicketComment`, not `tickets\Model\TicketComment`) because
  conditions reference the short alias. `getOne()` likewise takes the
  relation alias (`getOne('Ticket')`), not a class name.
- **Unqualified names in namespaced classes**: generated stubs import
  `xPDO\xPDO` only; merged entity code needing PDO constants must import
  `PDO` (`use PDO;`). Legacy service lookups (`getService('Tickets')`,
  `getService('mail.modPHPMailer')`, `modContentType`) are replaced with
  the `tickets` service, MODX 3 FQCNs and `MODX\Revolution\*` classes.
- **ModelProcessor bases** read `validate`, `allowedFields`,
  `bypassFields` from `$config`; the service now defines defaults for
  all three. Null `properties` in `sendCommentMails()` are guarded
  before `array_key_exists()`.
- **`xPDOObject::getProperties()` is gone**: use `get('properties')`
  (returns the decoded array for `json` fields) instead of the removed
  method. `Tickets::$config` / processors share thread properties first
  for guest config resolution; processors currently obtain the
  `tickets` container service (empty config) via legacy `getService`
  and fall back to thread properties. Wiring request-scoped config into
  the container service is a follow-up for the service increment.
- **pdoTools3**: `pdoFetch` service class is `ModxPro\PdoTools\Fetch`
  (not global `pdoTools`/`pdoFetch`), so the service type check uses
  that FQCN. `fastMode=false` is required because Fenom does not
  process the `[[+placeholder]]` syntax in the snippet's intermediate
  templates.

### Study of `modxcms/revolution` `3.x` branch (2026-12-15)

- HEAD sampled: `d0f6874` (2026-12-08), `version.inc.php` = 3.3.0-dev.
  Compared with the CI target 3.2.4 release: requirements are PHP >= 8.1,
  `xpdo/xpdo ^3.2`, `league/flysystem ^3.0`, PHPMailer ^7.4, PSR-3
  logging (`setLogger`, `xPDOLogger`); session handling reworked
  (`startSession`, `anonymous_sessions`), legacy manager nav-parent
  settings removed; 3.2.4..3.x also includes modMediaSource
  `directoryExists` checks, TV output-modifier binding fixes and
  modOutputFilter fixes.
- Core conventions confirmed: `MODX\Revolution\*` PSR-4 classes;
  `modX::runProcessor()` resolves FQCNs, then
  `MODX\Revolution\Processors\{Action}`, then a custom processor
  file; classic manager controllers still extend `modManagerController`;
  mail service pattern is
  `$xpdo->getService('mail', modPHPMailer::class)` with
  `MODX\Revolution\Mail\modMail`/`modPHPMailer`; media sources live in
  `MODX\Revolution\Sources\modMediaSource`.
- Compatibility risk between 3.2.4 (CI) and 3.x for the current gate is
  low. Remaining port must use FQCN mail/media services (PHPMailer 7.4
  API) and the `runProcessor` FQCN route for the 49 remaining processors;
  minimum supported MODX 3.x version is still a maintainer decision in
  #262.

## Increment 5 (remaining web surface) — status

- Web processors ported: `Tickets\Processors\Web\Comment\{Star,Vote}`,
  `Web\Ticket\{Star,Vote,Delete,Undelete,GetList}`,
  `Web\Section\GetList`, `Web\Thread\Get`,
  `Web\File\{Upload,UploadComment,Delete,Desc,Sort}` on MODX 3
  Model/Resource processor bases. `web/file/upload.comment` file
  renamed to `uploadcomment.class.php` (`UploadComment extends
  Upload` via the namespace autoloader, no relative include).
  Service `runProcessor` calls use processor FQCNs; the POST guard
  now also matches the `Tickets\Processors\Web\` prefix and the
  read-only list uses FQCNs. `resource/create|update` still resolve
  through MODX 3's legacy-action mapping to core Resource processors.
- Upload accepts both legacy short class names and the FQCNs the
  service passes, normalizing to `tickets\Model\Ticket` /
  `tickets\Model\TicketComment` for `TicketFile.class`.
- Ticket Delete/Undelete keep the legacy author/deleter rule by
  overriding `checkPermissions()` + `initialize()`; the core
  processors' `delete_document`/`undelete_document` permissions and
  resource ACL policy checks would lock regular ticket authors out
  of the frontend flow. `process()` (locks, events, cache) stays in
  the core classes.
- Snippets ported: `getComments`, `getSections`, `getTickets`,
  `getStars`, `TicketLatest` (+ `ticketlatestqueries.inc.php`),
  `TicketMeta`, `TicketForm`, `subscribeAuthor` — direct `Tickets`
  construction, `tickets\Model\*` / `MODX\Revolution\*` class
  strings, FQCN `class`/`class_key` criteria, `fastMode=false`
  forced for pdoTools3/Fenom, `sessionid` excluded from every
  `modUserProfile` select (pdoTools3 sensitive-column check).
  `getStars` accepts short names and FQCNs and normalizes.
- Plugin ported to FQCN class strings (`class_key` checks,
  `instanceof \tickets\Model\Ticket`). The `AuthorProfile`
  relation on `modUser` is still not in the MODX 3 metadata
  (increment 2 note); plugin user-profile paths keep the legacy
  `getOne('AuthorProfile')` call until that lands.
- `Tickets` service: `instanceof \FormIt` (was unqualified inside
  the `Tickets` namespace, always false) and an ms2Gallery
  file-exists guard before the legacy `getService` call; both
  integrations stay no-ops when the extras are absent (#262
  decisions still open).
- CI adds `_build/ci-smoke-modx3-web.php`: seeds
  section/ticket/thread/comment/file, renders all ported snippets
  and runs every ported web processor by FQCN (vote/star/file
  desc-sort-delete/ticket delete-undelete), asserting DB state.
  `MODX 3 spike` and `Tests` jobs are green (`SMOKE3_WEB_OK`).

### API drift found while porting increment 5

- **ONLY_FULL_GROUP_BY on MySQL 8**: authenticated `getTickets` /
  `getComments` listings failed (`MAX(Star.id)` aggregate without
  GROUP BY, plus `Thread.id` not functionally dependent on
  `Ticket.id`). Fixed the same way `TicketComments` was: GROUP BY
  the main PK plus `MAX(Thread.id)` where the joined column is not
  PK-determined. MariaDB (MODX 2 CI) tolerated the old queries.
- **`getSelectColumns` fields argument is an include list** by
  default in xPDO (`$exclude = false`): `Thread\Get` passed
  `array('raw','email','ip')` expecting exclusion, so it selected
  ONLY those fields (the exact leak its comment warns about) and
  `ORDER BY id` became ambiguous across joins, returning empty.
  Fixed to exclude mode + qualified sortby. Latent legacy bug,
  now documented here.
- **Snippet delegation via scriptProperties**: `getStars` passed
  the user-supplied `class=Ticket` through, and the delegated
  snippet's `array_merge($default, $scriptProperties)` let it
  override the FQCN pdoFetch class with a nonexistent global
  class. The delegator now normalizes `class` to the FQCN.
- **Processor list results**: MODX 3 `outputArray()` returns a
  JSON string (`results`/`total`), so `ProcessorResponse::
  getObject()` is empty for GetList-style processors; callers
  must read `getResponse()` (the `TicketForm` snippet already did).
- **modResource::beforeSave** forces `createdby` to the current
  user on insert when empty; vote fixtures in smoke flip it after
  seeding (test-only concern).

Remaining for the spike: mgr processors (35), mgr controllers +
ExtJS, cron bootstraps, Fenom chunk pass, connector.php.

## Increment 6 (mgr processors) — status

- All 35 mgr processors ported to `Tickets\Processors\Mgr\*` on
  MODX 3 Model/Resource bases (`tickets\Model\*` FQCNs,
  `logManagerAction` unchanged). `multiple` dispatchers (comment,
  ticket, thread, subscribe) dispatch through an FQCN map with an
  explicit mgr-session guard (the `mgr/` string guard in
  `Tickets::runProcessor` does not match FQCN actions).
- **Derivative resource processor resolution**: MODX 3
  `Resource\Create::getInstance()` / `Resource\Update::getInstance()`
  rewrite the processor class to `{class_key}CreateProcessor` /
  `{class_key}UpdateProcessor` in the model namespace when the
  resource has a derivative class_key. Our processors live in
  `Tickets\Processors\Mgr\*`, so Ticket/Section Create+Update pin
  the instance via a `getInstance()` override returning
  `new static(...)`. Without it, mgr ticket/section updates
  silently ran the core processors (and fatally TypeError'd on a
  null `class_key` in `checkActionPermission()`).
- **class_key from the form**: MODX 3 Resource processors read the
  resource class from the `class_key` request property. The
  Create processors pin it via `setDefaultProperties()`; Update
  forms must still submit `class_key` (core mgr forms do — the
  future Tickets mgr controllers must include it too).
- **AuthorProfile relation**: there is no `modUser` →
  `TicketAuthor` composite in the MODX 3 metadata (increment 2
  note). `TicketAuthor.id` is the user id by design, so the
  rebuild processor and the plugin now look profiles up directly
  by id instead of `getOne('AuthorProfile')` / `addOne()`.
  `cron/rebuild_rating.php` still uses the relation (cron
  increment pending).
- CI adds `_build/ci-smoke-modx3-mgr.php`: runs every mgr
  processor by FQCN in the mgr context (section/ticket
  create-update-publish-delete cycles, comment CRUD + multiple,
  thread close/open/delete/remove cascade, author getlist +
  rebuild, subscribe getlist/unsubscribe/multiple), asserting DB
  state. `MODX 3 spike` and `Tests` jobs are green
  (`SMOKE3_MGR_OK`).

Remaining for the spike: mgr controllers + ExtJS + connector,
cron bootstraps, Fenom chunk pass.

## Increment 7 (mgr UI: controllers, connector, ExtJS, menu) — status

- Controllers ported: `home` extends
  `MODX\Revolution\modExtraManagerController`; ticket/section
  create/update/data keep their legacy global class names
  (`TicketCreateManagerController` etc.) and extend the MODX 3
  core `Resource*ManagerController` classes, with a load guard
  (`class_exists(..., false)` + require of the core controller
  file) for standalone includes. Derivative dispatch needs no
  routing changes: MODX 3 `ResourceManagerController::
  getInstance()` delegates by `class_key` to
  `{Alias}{Create,Update,Data}ManagerController` in the directory
  returned by the model classes' existing `getControllerPath()`.
  Home is reached as `?a=home&namespace=tickets` (legacy loader
  naming still supported).
- `assets/.../connector.php` rewritten for MODX 3: API-mode
  bootstrap, `initialize('mgr')`, `modConnectorRequest` forced via
  config, `handleRequest()` with the tickets processors path.
  Mgr JS now sends processor FQCNs (`Tickets\Processors\Mgr\*`)
  instead of legacy `mgr/...` action paths (the file-return
  convention no longer applies to namespaced processors), and
  `class_key` values (hidden fields + create-page URL) use
  `tickets\Model\Ticket` / `tickets\Model\TicketsSection`.
- Mgr menu vehicle restored: MODX 3 `modMenu` carries
  `action`/`namespace` directly (no `modAction` relation), unique
  key `(text, parent)`, gated by `BUILD_MENU_UPDATE`.
- **Model package registration**: `bootstrap.php` now calls
  `addPackage('tickets\Model', ...)` at namespace bootstrap time.
  Processor-only connector requests run before the `Tickets`
  service is ever constructed; without registration xPDO guesses
  the class path with wrong casing on Linux and model queries
  silently return nothing. (Previously masked by explicit
  `addPackage` in the service constructor and smoke scripts.)
- `Tickets::loadManagerFiles()` typehint now imports
  `MODX\Revolution\modManagerController` (was unqualified inside
  the `Tickets` namespace and would TypeError when called).
- CI adds `_build/ci-smoke-modx3-mgr-ui.php`: real manager login
  over HTTP, home controller render, connector dispatch
  (GetUnpublishedCount, Section GetList) with the scraped
  MODAUTH token (note: the token contains `.`/`_`, so the scrape
  regex must allow them), and derivative ticket/section
  create+update controller renders. Green locally via
  `_build/local-ci/run.sh` (`SMOKE3_MGR_UI_OK`).

## Local CI stand (tooling, this increment's base)

- `_build/local-ci/` mirrors `.github/workflows/modx3.yml` in
  Docker (PHP 8.2 + MySQL 8.0): MODX 3.2.4 CLI install, pdoTools3
  + Jevix source builds, Tickets package build/install, verify +
  all smokes, plus host lint/unit. Run it before pushing so
  GitHub Actions only sees green commits:
  `_build/local-ci/run.sh` (image/caches reused between runs).

Remaining for the spike: cron bootstraps, Fenom chunk pass.

## Increment 8 (cron + Fenom chunk pass) — status

- Cron bootstraps ported (`mail_queue`, `rebuild_rating`,
  `remove_votes`): MODX 3 API-mode bootstrap (error service via
  `$modx->services->add`, FQCN log constants), `tickets\Model\*` /
  `MODX\Revolution\*` class strings everywhere (including raw SQL
  `Vote.class` criteria, which now store FQCNs),
  `AuthorProfile` replaced by direct `TicketAuthor` id lookup in
  `rebuild_rating` (same as plugin/mgr rebuild). CI + local stand
  execute all three installed cron scripts after the smokes.
- Fenom chunk pass (partial, deliberate): simple flat placeholders
  (`[[+field]]` → `{$field}`, 218 occurrences) and
  `[[+field:htmlent]]` → `{$field|escape}` (21) converted in 30 of
  31 chunks. Remaining syntax stays on the MODX parser fallback
  (pdoTools3 `getChunk` runs Fenom first, then placeholder
  replacement, then the parser for leftovers when
  `fastMode=false`): dotted placeholders (`[[+ticket.title]]`,
  flat dotted row keys are not nested arrays for Fenom),
  `[[%lexicon]]` tags, `isloggedin`/`notempty` conditionals and the
  custom `userinfo` filter in the wrapper/subscribe/preview
  chunks. A full `fastMode=true` flip is blocked on restructuring
  rows into nested arrays and re-expressing those conditionals;
  parser mode is fully supported on MODX 3, so this is deferred
  rather than hacked. All smokes (comments gate, web lists, mgr
  forms) render the converted chunks green locally
  (`LOCAL_CI_ALL_OK`).

Remaining for the spike: none of the inventoried areas — next
step is the gate review against #262 (package installs,
`TicketComments` end-to-end) and the maintainer decisions
(repo name/version, minimum MODX 3.x).

## Gate review (Phase A exit criteria, #262 / #173) — 2026-12-16

Gate criteria from #262: (1) package builds and installs on
MODX 3.x; (2) `TicketComments` works end-to-end (render + create
via processor) on pdoTools3. Evidence on MODX 3.2.4 / PHP 8.2 /
MySQL 8.0 (CI job `MODX 3 spike` + `_build/local-ci/run.sh`):

| Criterion | Verdict | Evidence |
|---|---|---|
| Build + install on MODX 3.x | PASS (3.2.4) | Transport builds and auto-installs; verify script asserts namespace, snippets, settings, media source, 10 tables. Only 3.2.4 is CI-tested; the `3.x` branch (3.3.0-dev) was studied, not installed. |
| `TicketComments` render | PASS | HTTP smoke: seeded comment + guest form rendered over `php -S`. |
| Comment create via processor | PASS | Guest `comment/save` POST through `action.php` (CSRF token from render), row verified in DB. |
| pdoTools3 as snippet engine | PASS | `ModxPro\PdoTools\Fetch` service; `fastMode=false` forced (Fenom does not process `[[+...]]` intermediate templates). |

Inventory coverage vs the #262 audit (all counts re-verified):

- Schema objects (12): regenerated as `tickets\Model`, table
  names unchanged (`modx_tickets_*`); CRUD smoke in verify.
- Processors (52 = 17 web + 35 mgr): all ported to
  `Tickets\Processors\{Web,Mgr}\*`; the 10 hard `require_once`
  resource processors became inheritance from MODX 3
  `Resource\*` processors. Every processor is exercised by the
  web/mgr smokes (HTTP + FQCN runs with DB assertions).
- Mgr controllers (7): home + ticket/section create/update/data
  derivative controllers; renders verified over HTTP login.
- ExtJS assets (23 files): actions rewritten to processor FQCNs,
  `class_key` values to FQCNs. NOT browser-clicked through —
  panel rendering is smoke-verified, interactive QA is not.
- Snippets on pdoTools (6+): all ported and smoke-rendered.
- Resolvers (8): ported in increment 1. Dependency auto-install
  (pdoTools3/Jevix) is verified from source builds in CI, not
  through the MODX package manager.
- Cron + bootstraps: action.php, connector.php and all 3 cron
  scripts ported; cron scripts execute in CI after smokes.
- Chunks: simple/`htmlent` placeholders converted to Fenom;
  dotted/lexicon/conditional syntax remains on the parser
  fallback (supported on MODX 3, documented in increment 8).

Conditions and known gaps (do not block the gate, must be
tracked into extraction):

- Frontend ticket save (`TicketForm` → `action.php ticket/save`
  → core `resource/create|update` with server-set FQCN
  `class_key`): covered since increment 9 by
  `_build/ci-smoke-modx3-frontend-ticket.php` (web login, form
  render with `form_key`, create + update over HTTP, DB asserts).
- 1.x → 2.0 data upgrade: `resolve.upgrade` ACTION_UPGRADE now
  migrates legacy `class_key`/`class` values (`Ticket`,
  `TicketsSection`, `TicketComment` → FQCNs) in `site_content`
  and the tickets votes/stars/files tables; covered since
  increment 9 by `_build/ci-smoke-modx3-upgrade.php` with
  synthetic legacy rows. A real MODX 2 dump upgrade is still
  untested end-to-end.
- Jevix on MODX 3 comes from `modx-pro/modx-jevix`
  `fix/modx3-support` built from source in CI; a released
  MODX 3 Jevix package for end-user dependency resolution does
  not exist yet. `Tickets::Jevix()` stays fail-closed.
- FormIt validation (`validate=` config) is a no-op without a
  MODX 3 FormIt build (`instanceof \FormIt` guard); ms2Gallery
  file sync likewise no-ops without a MODX 3 ms2Gallery.
  Both need maintainer decisions (drop vs reimplement vs wait).
- No `AuthorProfile` relation on `modUser` in MODX 3 metadata;
  three call sites use direct `TicketAuthor` id lookup instead.
- Only_full_group_by fixes (GROUP BY PK / MAX wrappers) were
  needed on MySQL 8; MariaDB behaviour was the legacy baseline.

Verdict: Phase A gate criteria are met on the tested stack
(MODX 3.2.4, PHP 8.2, MySQL 8.0, pdoTools3 from source). The
spike branch `modx3` is a working full-surface port. Remaining
work is extraction-phase, owned by maintainer decisions in
#262: separate `Tickets3` repository or same-repo line,
version scheme, minimum supported MODX 3.x, FormIt/ms2Gallery
fate, and the full Fenom flip (blocked on nested-row
restructuring, see increment 8).

## Increment 10 (MODX 3.x compatibility run) — status

- Full local stand runs green against the MODX `3.x` branch
  (3.3.0-dev @ `d0f6874`) built from source:
  `_build/local-ci/run-modx33.sh` (sets `MODX_GIT_REF=3.x`).
  Git checkouts ship without `core/packages/core.transport.zip`,
  so the stand builds it via `_build/transport.core.php wc` +
  `fixzip.php` after `composer install`. All six smokes + cron
  pass (`LOCAL_CI_ALL_OK`).
- One upstream incompatibility found, not in Tickets code:
  MODX 3.x moved to Flysystem 3 and calls
  `Filesystem::directoryExists()` in media-source moves;
  pdoTools3 bundles Flysystem 2.5 (via its `modx/revolution`
  3.2.4 dev lock) and that copy shadows the core one, fataling
  `TicketFile::save()` path moves. pdoTools3 itself never calls
  Flysystem, so the stand drops its bundled copies in git mode
  only. pdoTools3 needs a Flysystem-3 release for MODX 3.3;
  the 3.2.4 zip path (official CI) is unaffected.
- Gate-review condition updated: tested stacks are now
  MODX 3.2.4 (CI, release zip) and MODX 3.x @ `d0f6874`
  (local stand, source build). No 3.3 release zip exists yet,
  so 3.x stays a local/manual check, not a CI job.

## Increment 11 (schema parity vs 1.15.0 + Gallery3x research)

- `_build/ci-check-schema-parity.php` compares the released
  1.15.0 (MODX 2) mysql maps against the MODX 3
  `tickets\Model` metaMaps: fields, fieldMeta and indexes are
  identical for all 12 classes except the explicit FQCN
  `class_key` defaults the MODX 3 generator emits on
  Ticket/TicketsSection maps (`SCHEMA-PARITY-OK`). The
  `modx_tickets_*` tables are therefore dump-compatible between
  the lines; the remaining upgrade surface is `site_content`
  row shape (MODX core's own 2→3 upgrade responsibility) plus
  the `class_key`/`class` value migration proven by the
  synthetic upgrade smoke. A full MODX 2 dump import remains
  unexecuted but no longer carries schema risk on our tables.
- Gallery3x (modstore, 3.8.0-pl, free) is the maintained
  MODX 3 successor to ms2Gallery, with its own CLI importer for
  legacy ms2Gallery data. Its programmatic sync API is not
  documented beyond the DB schema (`Gallery3x\Model\*`), and
  the package zip is not downloadable without a modstore/extras
  account (403), so a Tickets-side sync implementation cannot
  be verified against its thumbnail/`properties` format yet.
  Deferred until the package source is obtainable; the
  `ms2gallery_sync_tickets` setting remains a guarded no-op on
  the MODX 3 line in the meantime (decision recorded here for
  the extraction phase).

## Increment 12 (real MODX 2 dump upgrade) — status

- `_build/fixtures/legacy-1.15-dump.sql` is generated from a
  real MODX 2.8 + Tickets 1.15.0 install
  (`_build/local-ci/generate-legacy-dump.sh` +
  `legacy-gen-data.php`: PHP 7.4 + MariaDB containers, payload
  copied from the released transport zip, tables created from
  the 1.15.0 maps, rows seeded through the legacy models,
  ids remapped to 9001/9002). Data-only dump: all
  `modx_tickets_*` tables plus the section/ticket
  `site_content` rows.
- `ci-smoke-modx3-upgrade-dump.php` imports the fixture into a
  fresh MODX 3 database, runs `resolve.upgrade`
  ACTION_UPGRADE, and verifies the legacy ticket/section,
  vote/star/file class migration and `getTickets` rendering.
- Findings during generation: (1) MODX 3 dropped the
  `site_content` columns `donthit`/`privateweb`/`privatemgr`,
  so a raw MODX 2 dump of that table cannot be imported
  verbatim — the fixture emits MODX 3-whitelisted INSERTs
  (core's own 2→3 upgrade handles this for full-site upgrades;
  Tickets' resolver only owns class values). (2) Direct model
  saves in MODX 2 do not set `class_key` (processors do), so
  the generator sets it explicitly like the processors.
- With this, the data-upgrade condition from the gate review
  is closed end-to-end for Tickets-owned tables.

## Increment 13 (Fenom flip) — status

- Snippet flows (`TicketComments`, `getComments`,
  `getTicketsSections`, `getTickets`, `TicketLatest`) now run
  the pdoTools3 Fenom-first pipeline with `fastMode=true`
  instead of forcing the MODX parser fallback: converted
  `{$field}`/`|escape` tags render via Fenom, remaining MODX
  tags (dotted placeholders resolved by flat-key replacement,
  `[[%lexicon]]`, `isloggedin`/`userinfo`/`:default`/`:notempty`
  output filters, `[[~link]]` tags) resolve via `fastProcess`.
  The comments HTTP smoke additionally asserts no raw
  `[[+`/`[[%`/`{$` tags leak into the rendered page.
- Service-level `Tickets::getChunk()` keeps its parser fallback
  default (email chunks and other non-snippet renders keep
  legacy semantics); snippet-driven renders pass
  `fastMode=true` through config.
- Full local stand green (`LOCAL_CI_ALL_OK`); the deferred
  item from increments 8/12 is closed at pipeline level.
  Remaining MODX-syntax tags in chunks are intentional and
  handled by fastProcess, not by the full parser.

## Increment 14 (browser QA of mgr UI) — status

- Real-browser verification of the mgr ExtJS surface against
  the local stand (system Chrome via puppeteer-core;
  `_build/local-ci/browser-qa.js`): manager login, Tickets
  home controller (all grids load through the assets connector
  with FQCN actions, 11/11 successful), derivative ticket
  create/update and section update pages render. No page
  errors, no failed requests, no bad connector responses; the
  only console noise is Chrome's benign Permissions-Policy
  `unload` warning from core pages. Screenshots inspected via
  DOM text samples (panel/grids/tree present).
- The gate-review condition "browser QA not done" is closed.
  The script is manual tooling (not wired into CI): it needs a
  running stand server and a local Chrome; run it when mgr JS
  changes.
