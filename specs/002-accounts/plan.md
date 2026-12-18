# Plan 002 · Cuentas

- **Estado:** aprobado (2026-12-18).
- **Fecha:** 2026-12-18.
- **Spec:** `specs/002-accounts/spec.md` (aprobada el 2026-12-18). Decisiones D-084 y D-109 a D-113.

Este plan dice cómo se implementa la spec: en qué orden, en qué archivos y con qué tests. No añade requisitos. Donde la
spec deja una elección técnica, el plan la toma y la justifica.

## Estado de partida

Verificado en `main` (`b937963`).

### a) Pausa de recurrentes de D-052: no está implementada

- `recurring_expenses.active boolean default true`
  (`database/migrations/2026_09_18_190956_create_recurring_expenses_table.php:28`). Es la única marca de pausa que hay.
- Nada pone `active = false`:
    - `RemoveTeamMemberAction.php:33-39` y `ChangeTeamMemberRoleAction.php:34-40` archivan con un
      `update(['archived' => true])` masivo y no tocan los recurrentes.
    - `RecurringExpensePolicy::pause` y `::resume` (`:37`, `:42`) existen, pero no tienen ni ruta ni action.
- No hay notificaciones de dominio. La única Notification es la invitación por correo
  (`app/Notifications/Teams/TeamInvitation.php`).
- **Consecuencia:** la fase 3 crea la pausa. El aviso a owners y admins va al backlog (decidido el 2026-12-18).

### b) Las cuentas archivadas ya se rechazan en las seis actions de movimientos

| Action                    | Comprobación                           | Test que la cubre                              |
| ------------------------- | -------------------------------------- | ---------------------------------------------- |
| `CreateTransactionAction` | `:30`                                  | `CreateTransactionActionTest.php:96`           |
| `UpdateTransactionAction` | `:71` vieja, `:77` nueva               | `UpdateTransactionActionTest.php:104` y `:116` |
| `DeleteTransactionAction` | `:28`                                  | `DeleteTransactionActionTest.php:96`           |
| `CreateTransferAction`    | `TransferRules.php:42` y `:46`         | `CreateTransferActionTest.php:205` y `:228`    |
| `UpdateTransferAction`    | `:77` y `:83` (viejas), `:87` (nuevas) | `UpdateTransferActionTest.php:160` y `:184`    |
| `DeleteTransferAction`    | `:63` origen, `:69` destino            | `DeleteTransferActionTest.php:107` y `:125`    |

`CreateTransferAction` comprueba las dos cuentas a través de `TransferRules::assertAccounts` (`:42` origen, `:46`
destino). `UpdateTransferAction` comprueba las cuentas viejas en `:77` y `:83`, y las nuevas pasan por
`assertAccounts` en `:87`.

Todas lanzan el 422 después de bloquear las cuentas y antes de tocar saldos. R8 no necesita código nuevo; lo único que
falta es el test que fija el límite aceptado de D-109 (fase 4).

### c) Cómo bloquean las cuentas las actions de movimientos (D-078)

- **Crear una transacción:** bloquea la cuenta con `lockForUpdate()->findOrFail` (`CreateTransactionAction.php:28`).
- **Editar o borrar una transacción o una transferencia:** bloquean primero las filas de `transactions` y después las
  cuentas, ordenadas por `id` cuando son varias (`UpdateTransactionAction.php:38` y `:54-58`,
  `DeleteTransactionAction.php:18` y `:26`, `UpdateTransferAction.php:30-56`, `DeleteTransferAction.php:28-48`).
- **Crear una transferencia:** bloquea las dos cuentas ordenadas por `id` (`CreateTransferAction.php:37-41`).

Ninguna inserta ni mueve un movimiento sobre una cuenta sin tener antes su fila bloqueada. La fase 2 se apoya en esto.

### Otras comprobaciones

- **No hay actions, DTOs ni rutas de escritura de cuentas.** De cuentas solo existen `BalanceReconciler` y sus DTOs de
  lectura (`app/DTOs/Accounts`), y la ruta `accounts.index` (`routes/web.php:44`).
- **`AccountPolicy`** tiene `archive`, `update` y `delete` sobre `canManage` (`AccountPolicy.php:49-79`). No tiene
  `unarchive`.
- **`AccountResource`** anula los saldos sin `viewBalance` y no expone `currency`.
- **`AccountController::index`** envía `currency => $current_team->currency` (`:29`).
- **`ConstraintViolations`:**
    - solo trata los códigos `23514` y `23P01` (`:24`), así que una violación de índice único (`23505`) da hoy un 500;
    - **`accounts_type_valid` no está en `MAP`**, aunque D-018 lo pide (premisa de R4, corregida en la spec).
- **`Budget`** no tiene `spent` ni ninguna query de gasto (premisa de R11, corregida en la spec).
- **Equipos:**
    - **`TeamController::update`** guarda el nombre directamente, dentro de un `DB::transaction` con el team bloqueado
      (`:106-121`); no hay ninguna action. `SaveTeamRequest` valida `name` e `icon` y también lo usa `store`.
    - **`CreateTeam::handle`** (`app/Actions/Teams/CreateTeam.php`) no fija la moneda, así que el team toma el
      `default('USD')` de la migración (`2026_01_27_000001_create_teams_table.php:20`). El registro pasa por esta action
      (`CreateNewUser`).
    - **`TeamPermission::UpdateTeam`** la tienen owner y admin (`TeamRole.php:33-35`), como pide D-113.
- **`BalanceReconciler`:**
    - El saldo esperado es `initial_balance + Σ movimientos` (`:24`). Editar `initial_balance` y `current_balance` a la
      vez en una cuenta sin movimientos mantiene la igualdad, así que el reconciliador da la cuenta por coherente
      (D-110).
    - `brokenGroupsFor` (`:99-121`) marca un monto distinto con `COUNT(DISTINCT t.amount) <> 1`, sin mirar la moneda.
- **`DemoSeeder`:**
    - cambia `teams.currency` (`:44`) y crea las cuentas con factory;
    - graba la transferencia como dos transacciones sueltas (`:170-191`, con un `TODO` para usar
      `CreateTransferAction`);
    - ningún test lo ejecuta.
- **Glosario (D-099):** no tiene términos para archivar, desarchivar, los tipos de cuenta ni la visibilidad
  (equipo/privada). La fase 5 los propone antes de usarlos.

## Decisiones técnicas del plan

### Al editar, la visibilidad se ignora (R5, D-110)

`UpdateAccountRequest` no incluye `visibility` ni `owner_id` en sus reglas, y `UpdateAccountData` no tiene esos campos.
Si llegan en la petición, `validated()` los descarta, y la action no tiene forma de escribirlos.

**Por qué:** la regla se cumple por construcción. Ningún camino, ni el seeder ni un job ni un test, puede cambiar la
visibilidad a través de la action. Un 422 obligaría a mantener una regla de validación de un campo que la interfaz
nunca envía, porque lo muestra como de solo lectura (R13). El test envía `visibility: 'private'` y comprueba que
`visibility` y `owner_id` no cambian.

### `unarchive` es un método propio de `AccountPolicy`, con la regla de `canManage` (D-109)

**Por qué:**

- La ruta, el `Gate::authorize('unarchive', …)` y el flag `can.unarchive` de `AccountResource` dicen lo que hacen. Con
  `archive` cubriendo los dos sentidos, el flag `can.archive` de una cuenta archivada significaría «puede desarchivar».
- Si la regla de los dos sentidos se separa algún día, el cambio queda en un solo método.

`AccountPolicyTest` recorre `archive` y `unarchive` con el mismo dataset de roles.

### Bloqueo en las comprobaciones «sin movimientos» (R3, R5, R7, D-078)

`UpdateAccountAction` y `DeleteAccountAction` hacen esto, dentro de `DB::transaction`:

1. `$team->accounts()->lockForUpdate()->findOrFail($id)`, una sola fila.
2. Después, `transactions()->exists()`, y en el borrado también `RecurringExpense::where('account_id', …)->exists()`.
3. Escriben, o lanzan el 422.

Como toda action que crea o mueve un movimiento bloquea antes la fila de la cuenta (verificación c), ningún movimiento
puede entrar entre la comprobación y la escritura. Al bloquear una sola cuenta no hay orden de locks que respetar ni
riesgo de deadlock con las transferencias.

`ArchiveAccountAction` y `UnarchiveAccountAction` también bloquean la fila. Así un movimiento en curso termina antes
del archivado, o ve `archived = true` después del lock y responde 422.

La suite no cubre estos locks, como pasa con el orden de las transferencias. Cada action lleva el mismo comentario
«Not covered by tests» que `CreateTransferAction.php:33-35`.

**Límite:** los recurrentes no tienen action que los cree. Cuando exista, en la spec de recurrentes, tendrá que
bloquear la cuenta para que esta comprobación siga valiendo. El plan lo deja anotado en el comentario de
`DeleteAccountAction`.

### Otras elecciones

- **Arranque:** `AppServiceProvider::boot` comprueba que `nestly.default_currency` esté en `nestly.currencies` y, si no,
  lanza un `RuntimeException` con un mensaje claro. La comprobación va en un método propio, para poder probarlo.
- **Validación de moneda:** una regla `Rule::in(config('nestly.currencies'))`, en un trait o helper compartido de los
  Form Requests de team y de cuenta (D-072).
- **Moneda del team al editar:** `currency` entra en `SaveTeamRequest` como `sometimes`, para que `store` no la exija.
  `TeamController::store` la ignora, porque `CreateTeam` toma la del config. `TeamController::update` la guarda dentro
  del mismo `DB::transaction`. No se crea ninguna action, porque guardar la moneda no tiene ninguna regla de dominio
  (D-113: no toca las cuentas).
- **Nombre único (D-111):**
    - Índice `accounts_team_name_unique` sobre `(team_id, lower(name))`.
    - La migración aborta con `RuntimeException("D-111: …")` si encuentra duplicados, como `2026_11_03_120000…:68`.
    - El Form Request valida con una query `lower(name) = lower(?)` dentro del team, que al editar excluye la propia
      cuenta.
    - `ConstraintViolations` añade `23505` a sus códigos, y `MAP` la entrada `accounts_team_name_unique => 'name'`
      con su mensaje. Los demás índices únicos siguen dando 500, porque no están en `MAP`. Un test lo fija (fase 2).
- **`budgets_no_overlap`:** la exclusión se recrea con `currency WITH =`. Su entrada en `MAP` no cambia, ni el nombre ni
  el campo. El mensaje se revisa en la spec de budgets, porque hoy ningún usuario puede provocarlo: no hay rutas.
- **`to_amount` (R9):**
    - Los Form Requests solo validan el formato, con las mismas reglas que `amount` más `nullable`.
    - Las monedas se comparan en `TransferRules::resolveToAmount($from, $to, $amount, $toAmount)`, con las cuentas ya
      bloqueadas. Devuelve el monto de la pata de ingreso, o lanza 422 en `to_amount`.
    - `UpdateTransferAction` lo llama con las cuentas nuevas.
- **Rutas nuevas**, en el grupo de team y con `->scopeBindings()`, como `transactions.destroy`:
    - `accounts.store` (`POST accounts`)
    - `accounts.update` (`PATCH accounts/{account}`)
    - `accounts.archive` (`POST accounts/{account}/archive`)
    - `accounts.unarchive` (`DELETE accounts/{account}/archive`)
    - `accounts.destroy` (`DELETE accounts/{account}`)
- **Pausa de recurrentes (D-052):** solo en `ArchiveAccountAction`, con un `update` de `active = false` sobre los
  recurrentes de la cuenta. Los archivados masivos de D-016 y D-017 solo tocan cuentas privadas, que no pueden tener
  recurrentes: un recurrente es un gasto, y D-011 no admite gastos en cuentas privadas. La spec de recurrentes tendrá
  que rechazarlos (backlog).

## Fases

Cada fase es una rama y un PR a `main`, con un commit por tarea (las tareas van en `tasks.md`, que se escribe después de
aprobar este plan). Cada PR pasa `composer ci:check`, y el seeder sigue funcionando al final de cada fase.

Las fases van en secuencia estricta: cada una empieza cuando la anterior está mergeada.

| Fase | Contenido                                       | Requisitos                                   | Nivel |
| ---- | ----------------------------------------------- | -------------------------------------------- | ----- |
| 1    | Monedas: config, team, cuenta y budget          | R1, R2 (dominio), R3 (esquema), R11          | 1     |
| 2    | Crear y editar cuentas                          | R3 (reglas), R4, R5                          | 1     |
| 3    | Archivar, desarchivar y eliminar                | R6, R7                                       | 1     |
| 4    | Transferencias entre monedas y reconciliación   | R8, R9, R10                                  | 1     |
| 5a   | Pantalla de cuentas: servidor                   | R12 (props y totales), R13 (flag)            | 1     |
| 5b   | Pantalla de cuentas y moneda del team: interfaz | R12 (vista), R13, R2 (campo en `teams/Edit`) | 3     |
| 6    | Seeder y docs                                   | R14                                          | 3     |

### Fase 1 · Monedas (R1, R2, R3, R11). Nivel 1: dinero y autorización por rol

- `config/nestly.php`, `NESTLY_DEFAULT_CURRENCY=DOP` en `.env.example` y la comprobación al arrancar.
- `CreateTeam` fija `currency` desde el config. `TeamFactory` usa el mismo valor.
- `SaveTeamRequest` acepta `currency` y `TeamController::update` la guarda.
- Migración de `accounts.currency`, en este orden:
    1. columna `char(3)` nullable;
    2. `UPDATE … FROM teams` para el backfill;
    3. `NOT NULL`;
    4. `CHECK accounts_currency_format`.
- `Account` añade `currency` a `fillable` y `AccountFactory` lo rellena.
- `AccountResource` expone `currency`.
- Migración de `budgets.currency`, con el mismo backfill, y la exclusión `budgets_no_overlap` recreada con
  `currency WITH =`.
- `DemoSeeder` asigna `currency` a sus cuentas, para que siga sembrando.
- **Tests:**
    - el config inválido falla al arrancar;
    - un team nuevo y el team personal del registro toman el config;
    - `currency` en `PATCH settings/teams/{team}` (`teams.update`) por rol: owner y admin pueden, member y viewer
      reciben 403;
    - una moneda que no está en la lista da 422;
    - cambiar la moneda del team no toca las cuentas;
    - esquema: CHECK, backfill con un team en DOP, y la exclusión, que admite dos budgets de la misma categoría en
      monedas distintas y rechaza dos en la misma;
    - un miembro que no es el dueño recibe `currency` de una privada ajena, sin saldos.
- **Mutation checks:**
    1. Quitar `currency` de `CreateTeam` → falla el test del team nuevo.
    2. Quitar `Rule::in` de la moneda → falla el test de la moneda inválida.
    3. `TeamController::update` autoriza con `Gate::authorize('update', $team)` (`TeamController.php:108`), que llega a
       `TeamPolicy::update` (`TeamPolicy.php:40-43`, permiso `UpdateTeam` de `TeamRole.php:33-35`). `SaveTeamRequest`
       no tiene `authorize()`. Mutante: quitar el `Gate::authorize` de `TeamController.php:108` → fallan los tests de
       member y viewer cambiando la moneda.
    4. Rellenar el backfill con `'USD'` fijo → falla el test de esquema.
    5. Quitar `currency WITH =` → falla el test de los dos budgets en monedas distintas.

### Fase 2 · Crear y editar cuentas (R3, R4, R5). Nivel 1: dinero, privacidad y autorización

- `StoreAccountRequest`, `UpdateAccountRequest`, `CreateAccountData`, `UpdateAccountData`, `CreateAccountAction`,
  `UpdateAccountAction`, las rutas `accounts.store` y `accounts.update`, y los métodos del controller con
  `Gate::authorize`.
- **Crear:**
    - D-013 da 422 en la action, y su test sustituye al `->todo()` de `AccountControllerTest.php:152-153`.
    - **D-014:** la tarea propone su nota de estado para `decisions.md`, en su formato («**Estado:** implementada. El
      422 de cuenta privada en un team personal lo lanza `CreateAccountAction` (spec 002, fase 2).»), que sustituye
      a la línea «**Estado:** parcial…» actual (`decisions.md:99`). No se añade sin aprobación.
    - `owner_id` es el usuario que crea la cuenta privada.
    - Se admite un saldo negativo.
- **Editar:**
    - nombre y tipo, siempre;
    - `initial_balance` y `currency`, solo sin movimientos (bloqueo de arriba). Sin movimientos, el saldo inicial
      actualiza los dos saldos en la misma escritura;
    - la visibilidad se ignora;
    - una cuenta archivada da 422.
- D-111: el índice, su migración con aborto, la validación y la entrada en `MAP`.
- D-018: la entrada `accounts_type_valid => 'type'` en `MAP`, con su mensaje traducido.
- **Tests:**
    - por rol y visibilidad, con el owner como actor sobre una privada ajena;
    - D-013;
    - saldo negativo;
    - moneda y saldo inicial con movimientos, contando también una pata de transferencia: 422 con saldos y fila
      intactos;
    - saldo inicial sin movimientos: la reconciliación no reporta nada;
    - visibilidad ignorada;
    - nombre repetido por los dos caminos: Form Request, y `ConstraintViolations` con la action llamada directamente;
    - nombre repetido con otra combinación de mayúsculas, y con una archivada;
    - al editar, el propio nombre no choca;
    - `accounts_type_valid` en `ConstraintViolationsTest`;
    - una violación única que no está en `MAP` (el slug repetido de `teams`) sigue sin traducirse:
      `toValidationException` devuelve `null` y la respuesta es 500;
    - 404 entre teams en `update`, con el owner del otro team. `store` no tiene cuenta en la ruta: un no-miembro que
      publica en el slug de otro team ya recibe 404 por `EnsureTeamMembership` (D-105).
- **Mutation checks:**
    1. Quitar el 422 de D-013 → falla su test.
    2. Quitar la comprobación de movimientos de `initial_balance`, y aparte la de `currency` → falla cada test.
    3. Hacer que `canManage` acepte al owner del team sobre una privada ajena → falla el test del owner.
    4. Resolver la cuenta con `Account::findOrFail` en vez de hacerlo a través del team → fallan los tests de 404.
    5. Pasar `visibility` del request al update → falla el test de la visibilidad.
    6. Quitar el 422 de cuenta archivada → falla su test.
    7. Quitar la regla de nombre del Form Request → falla el test que prueba esa regla de forma aislada, o que distingue
       los dos caminos por algo observable (lo concreta el plan de la tarea). El test del índice sigue en verde.
    8. Quitar la entrada de `MAP` → falla el test del índice.
    9. Traducir cualquier `23505` sin mirar `MAP` (por ejemplo, devolver la excepción con el campo `name` cuando
       `constraintName()` da `null`) → falla el test del slug de `teams`.

### Fase 3 · Archivar, desarchivar y eliminar (R6, R7). Nivel 1: privacidad, autorización e integridad del historial

- `AccountPolicy::unarchive`, `ArchiveAccountAction`, `UnarchiveAccountAction`, `DeleteAccountAction`, sus rutas y los
  métodos del controller.
- **Archivar:** se admite con cualquier saldo, y pausa los recurrentes de la cuenta.
- **Desarchivar:** no reanuda los recurrentes.
- **Eliminar:** solo sin movimientos ni recurrentes (activos o pausados). Si no, 422 con un mensaje que propone
  archivar. Una cuenta archivada que cumpla las condiciones se puede eliminar.
- El comentario de `RemoveTeamMemberAction` pasa a citar D-109.
- **Tests:**
    - `archive` y `unarchive` por rol, en los dos sentidos;
    - una privada archivada por D-016 o D-017: el dueño que vuelve como member la desarchiva, y el owner del team recibe
      403;
    - archivar con saldo distinto de cero;
    - archivar pausa los recurrentes de la cuenta;
    - desarchivar no reanuda;
    - eliminar con movimientos, y aparte con un recurrente pausado: 422 y la fila sigue existiendo;
    - eliminar una archivada vacía;
    - 404 entre teams en las tres rutas.
- **Mutation checks:**
    1. Hacer que `unarchive` devuelva `true` → fallan los tests de rol.
    2. Quitar la comprobación de movimientos en el borrado → el test pasa a dar 500 por la FK y falla.
    3. Quitar la comprobación de recurrentes → falla su test.
    4. Quitar la pausa de `ArchiveAccountAction` → falla el test de la pausa.
    5. Reanudar los recurrentes al desarchivar → falla el test.
    6. Resolver la cuenta fuera del team → fallan los tests de 404.

### Fase 4 · Transferencias entre monedas y reconciliación (R8, R9, R10). Nivel 1: dinero

- `to_amount` en los dos Form Requests y los dos DTOs, y `TransferRules::resolveToAmount`.
    - `CreateTransferAction` y `UpdateTransferAction` escriben el monto de la pata de ingreso y lo aplican a la cuenta
      destino.
    - `DeleteTransferAction` no cambia.
- Los helpers `transferData` y `recordTransfer` aceptan `to_amount`. `transferLegs` solo lee las patas y no cambia.
- `brokenGroupsFor`:
    - añade `COUNT(DISTINCT a.currency) AS currencies`;
    - cambia la condición a `(COUNT(DISTINCT t.amount) <> 1 AND COUNT(DISTINCT a.currency) = 1)`;
    - `reasonsFor` aplica la misma regla.
- R8: un test fija el límite de D-109. Hay una transferencia team → privada, la privada se archiva porque su dueño sale
  del team, y un admin intenta borrarla: recibe 422 y saldos y filas quedan intactos.
- **Tests:**
    - misma moneda, sin `to_amount` → se copia `amount`;
    - misma moneda, con `to_amount` distinto → 422;
    - monedas distintas sin `to_amount` → 422;
    - saldos de las dos cuentas después de crear, editar y borrar una transferencia entre monedas;
    - al editar, cambiar a una cuenta de otra moneda exige `to_amount`;
    - reconciliación: entre monedas con montos distintos no se reporta; en la misma moneda sí.
- **Mutation checks:**
    1. Quitar el 422 de misma moneda con montos distintos → falla.
    2. Quitar la obligatoriedad entre monedas → falla.
    3. Aplicar `amount` en la pata de ingreso → falla el test de saldos.
    4. Validar contra las cuentas viejas al editar → falla.
    5. Quitar la condición de moneda del `HAVING` → falla el test entre monedas.
    6. Quitar el 422 de `DeleteTransferAction.php:69` → falla el test del límite. Es necesario porque el test pasa desde
       el principio.

### Fase 5a · Pantalla de cuentas: servidor (R12, R13). Nivel 1: privacidad

- `AccountController::index` carga `withExists('transactions')` y envía la prop `currencies` (la lista del config)
  para el diálogo de crear.
- `AccountResource` expone `can.unarchive` y `hasMovements`. `hasMovements` es `null` salvo que el usuario tenga
  `can.update` sobre la cuenta, para no filtrar la actividad de una privada ajena (D-080, D-112).
- Un `AccountTotals` calcula el total por moneda con BCMath, solo con las cuentas activas que pasan `viewBalance`. El
  controller lo envía como prop.
- La fase no toca Vue.
- **Tests (Pest feature):**
    - props por rol, también para el viewer;
    - `initialBalance` y `currentBalance` son `null` en una privada ajena;
    - un miembro recibe `hasMovements` `null` en una privada ajena, y el dueño recibe el valor real;
    - el total de un miembro no cambia al cambiar el saldo de una privada ajena;
    - las archivadas no suman;
    - el conteo de queries no crece con `hasMovements`.
- **Mutation checks:**
    1. Quitar el filtro `viewBalance` de los totales → falla el test de la privada ajena.
    2. Quitar el filtro de archivadas → falla.
    3. Exponer `hasMovements` siempre → falla el test de la privada ajena.

### Fase 5b · Pantalla de cuentas y moneda del team: interfaz (R12, R13, R2). Nivel 3

- **Glosario:** antes de escribir textos, la tarea propone los términos de D-099 que faltan: archivar/desarchivar, los
  cinco tipos de cuenta y la visibilidad.
- `AccountController::index` deja de usar la moneda del team para formatear (D-084), en la misma tarea que la vista: la
  prop `currency` pasa a `defaultCurrency`, que solo rellena el diálogo de crear (R4).
- **`accounts/Index.vue`:**
    - las cuentas activas y, aparte, las archivadas, con `formatMoney` en la moneda de cada cuenta;
    - los totales por moneda;
    - el estado vacío;
    - el `<h1>` y el breadcrumb con `t()`.
- Diálogos de crear y editar, con los campos de solo lectura explicados.
- Confirmaciones de archivar, desarchivar y eliminar, y toasts.
- Campo de moneda en `teams/Edit.vue`, con la lista que `TeamController::edit` envía como prop `currencies`.
- **Tests:** las guardas de traducciones. Sin tests de navegador (D-108).
- **Checklist manual** en el resumen (en español): claro y oscuro, 375 px y 1280 px, recorrido con teclado, foco al
  cerrar los diálogos, axe.

### Fase 6 · Seeder y docs (R14). Nivel 3

- `DemoSeeder` deja de cambiar `teams.currency`, crea al menos una cuenta en USD y registra con `CreateTransferAction`
  la transferencia que hoy son dos transacciones sueltas, más una entre DOP y USD.
- Notas en ERD, TRD y PRD que remiten a D-084 (D-071).
- `php artisan migrate:fresh --seed` en local, y `nestly:reconcile` sin desviaciones.

## Verificación de cada fase

- El `test-runner` en rojo con los tests nuevos, y en verde con los tests afectados y las guardas relacionadas.
- Los mutation checks de la fase, con el diff vacío después de revertir.
- El `reviewer`, y `composer ci:check` en el pre-push.
- La fase 6, además: `migrate:fresh --seed` y `php artisan nestly:reconcile` sin desviaciones.

## Riesgos

- **Locks no cubiertos por la suite** (bloqueo de arriba): van comentados en el código, como los que ya existen.
- **Backfill e índice único:** en local hay que volver a sembrar después de las fases 1 y 2.
- **Glosario:** la fase 5b depende de que se aprueben los términos nuevos antes de escribir sus textos.
