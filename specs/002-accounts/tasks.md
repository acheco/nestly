# Tasks 002 · Cuentas

- **Estado:** aprobado (2026-12-18).
- **Fecha:** 2026-12-18.
- **Spec:** `spec.md` (aprobada). **Plan:** `plan.md` (aprobado). Decisiones D-084 y D-109 a D-113.

## Reglas

- **Ramas y PRs:** una fase es una rama y un PR a `main`, en secuencia estricta: 1 → 2 → 3 → 4 → 5a → 5b → 6. Cada rama
  sale de `main` actualizado, después del merge de la fase anterior.
- **Commits:** una tarea es un commit que cita la spec (`feat(002): ...`, `test(002): ...`, `chore(002): ...`) y marca
  su casilla en este archivo. Las correcciones de la tarea se hacen con un amend mientras la rama no esté subida.
- **Plan de cada tarea:** cada tarea empieza con su plan en plan mode. El plan declara el nivel de la tarea (D-106) con
  una línea de justificación. Normalmente es el de su fase, pero el plan lo confirma.
- **Flujo de cada tarea (D-100, D-101):**
    1. Tests primero, y el `test-runner` en rojo, por el motivo que el test comprueba.
    2. La implementación.
    3. El `test-runner` en verde, con los tests afectados y las guardas relacionadas.
    4. El `reviewer`.
    5. `composer ci:check` corre en el pre-push, nunca con `--no-verify`.

    Una tarea sin tests nuevos (5b.1, 5b.3, 5b.4, 6.1 y 6.2) no tiene rojo. Un test que pasa desde el principio (el de
    la 4.1) tampoco: en su lugar lleva su mutation check.

- **Mutation checks:** los de cada tarea son los del plan, con el número de su fase (por ejemplo, «MC 2.3» es el
  mutation check 3 de la fase 2). Consisten en romper a propósito el código protegido, confirmar que el test falla,
  revertir y mostrar el diff vacío. Se aplican según el nivel que declare el plan de cada tarea (D-106): en el nivel 1,
  siempre; en el nivel 2, solo para un test nuevo que pasa desde el principio; en el nivel 3, ninguno.
- **Mensajes de error:** los errores de las actions y de los Form Requests se comprueban en su campo, y cada error deja
  intactos los saldos y las filas (`CLAUDE.md`, Testing conventions).
- **Tests entre teams:** usan como actor al owner del otro team (D-073).
- **Textos:** van en `lang/es.json`, tratando de usted (D-098) y con el glosario (D-099).
- **Tests de navegador:** ninguna tarea los añade (D-108). Las tareas visibles terminan con un checklist manual en
  español.
- **Decisiones:** las notas de estado de las decisiones se proponen y esperan aprobación; ninguna tarea edita
  `decisions.md` por su cuenta.

## Fase 1 · Monedas (R1, R2, R3, R11). Nivel 1

Rama: `feat/002-currencies`.

1. [x] **Configuración de monedas (R1).**
    - **Test (Pest feature):** con `nestly.default_currency` fuera de `nestly.currencies`, la comprobación del arranque
      lanza un `RuntimeException` con un mensaje claro; con la configuración por defecto, no.
    - **Después:**
        - `config/nestly.php` (DOP, USD, EUR);
        - `NESTLY_DEFAULT_CURRENCY=DOP` en `.env.example`;
        - un método propio en `AppServiceProvider`, llamado desde `boot`.
2. [x] **Moneda por defecto del team (R2).**
    - **Tests:** un team creado con `CreateTeam`, y el team personal del registro, toman
      `config('nestly.default_currency')`.
    - **Después:** `CreateTeam` fija `currency`, y `TeamFactory` usa el mismo valor.
    - **Mutation check:** MC 1.1.
3. [x] **Moneda de la cuenta (R3, esquema).**
    - **Tests de esquema:**
        - `accounts_currency_format` rechaza `'usd'` y `'US'`;
        - el backfill, con el patrón de `DeleteOwnerInvitationsMigrationTest` (`down()`, crear filas, `up()`), rellena
          cada cuenta con la moneda de su team (un team en DOP y otro en USD).
    - **Test de props:** un miembro que no es el dueño recibe `currency` de una privada ajena, con los saldos a `null`.
    - **Después:**
        - la migración: columna nullable, `UPDATE … FROM teams`, `NOT NULL` y `CHECK`;
        - `Account` añade `currency` a `fillable`, y `AccountFactory` lo rellena;
        - `AccountResource` expone `currency`;
        - `DemoSeeder` da moneda a sus cuentas.
    - **Mutation check:** MC 1.4.
4. [x] **Editar la moneda del team (R2, D-113).**
    - **Tests**, en `PATCH settings/teams/{team}`:
        - owner y admin la cambian; member y viewer reciben 403;
        - una moneda que no está en la lista da 422 en `currency`;
        - cambiarla no cambia la moneda de ninguna cuenta;
        - editar solo el nombre conserva la moneda (un team en USD sigue en USD);
        - crear un team sin `currency` sigue funcionando.
    - **Después:**
        - una regla de moneda compartida, `Rule::in(config('nestly.currencies'))`, sin dependencias nuevas (D-072);
        - `currency` como `sometimes` en `SaveTeamRequest`;
        - `TeamController::update` la guarda dentro de su `DB::transaction`.
    - **Mutation checks:** MC 1.2 y MC 1.3 (quitar el `Gate::authorize` de `TeamController.php:108`).
5. [x] **Moneda de los budgets (R11).**
    - **Tests de esquema:**
        - el backfill rellena cada budget con la moneda de su team (un team en DOP y otro en USD);
        - dos budgets de la misma categoría y periodo en monedas distintas se aceptan;
        - en la misma moneda, `budgets_no_overlap` los rechaza;
        - un budget sin moneda lo rechaza la base de datos (23502);
        - `budgets_currency_format` rechaza `'usd'` y `'US'` (23514).
    - **Después:** la migración, que añade el CHECK `budgets_currency_format` y recrea la exclusión con
      `currency WITH =`. `Budget` añade `currency` a `fillable`, y su factory lo rellena. `DemoSeeder` da moneda a sus
      budgets.
    - **Mutation checks:** MC 1.4, también en este backfill, y MC 1.5.

**PR:**

- Las salidas del `test-runner` en rojo y en verde de cada tarea, y los diffs vacíos de los mutation checks.
- Paso manual: `php artisan migrate:fresh --seed` en local, porque el backfill cambia los datos de demo.

## Fase 2 · Crear y editar cuentas (R3, R4, R5). Nivel 1

Rama: `feat/002-account-create-edit`.

1. [x] **Nombre único por team (D-111).**
    - **Tests:**
        - de la migración: con dos cuentas del mismo team cuyo nombre solo cambia en las mayúsculas, aborta con
          `RuntimeException` citando D-111; sin duplicados, crea el índice;
        - en `ConstraintViolationsTest`: insertar un nombre repetido sin distinguir mayúsculas da 422 en `name`;
        - un slug de team repetido (índice único que no está en `MAP`) sigue dando `null`, es decir, 500.
    - **Después:**
        - la migración con el índice `accounts_team_name_unique` sobre `(team_id, lower(name))`;
        - `23505` en los códigos de `ConstraintViolations`, más la entrada en `MAP` y su mensaje traducido.
    - **Mutation checks:** MC 2.8 y MC 2.9.
2. [x] **`accounts_type_valid` (D-018).**
    - **Test:** en `ConstraintViolationsTest`, un tipo inválido da 422 en `type`.
    - **Después:** la entrada en `MAP` y su mensaje traducido.
3. [x] **Crear una cuenta (R4).**
    - **Tests**, en `POST accounts`:
        - por rol y visibilidad: las cuentas de team, owner y admin; las privadas, todos menos viewer; una privada queda
          con `owner_id` del usuario que la crea;
        - una privada en un team personal da 422 y no crea ninguna fila. Este test sustituye al `->todo()` de
          `AccountControllerTest.php:152-153`;
        - un saldo inicial negativo se acepta, y `current_balance` arranca igual que `initial_balance`;
        - la moneda es obligatoria y tiene que estar en la lista;
        - un nombre repetido da 422 en `name`, también con otras mayúsculas y si la otra cuenta está archivada;
        - el camino del índice: `CreateAccountAction`, llamada directamente con un nombre repetido, lanza la violación
          que `ConstraintViolations` traduce a `name`.
    - **Después:**
        - `StoreAccountRequest`, `CreateAccountData`, `CreateAccountAction` y la ruta `accounts.store`;
        - `AccountController::store`: Form Request → `Gate::authorize` → DTO → action, con un toast de éxito por flash.
    - **Mutation checks:** MC 2.1 y MC 2.7. Para que MC 2.7 no sobreviva (sin la regla del Form Request, el índice da
      el mismo 422 en `name`), el test de ese camino prueba la regla del Form Request de forma aislada, o distingue los
      dos caminos por algo observable. El plan de la tarea lo concreta.
    - **Al cerrar la tarea**, se propone la nota de estado de D-014 («implementada…», que sustituye a la línea de
      `decisions.md:99`) y se espera aprobación.
4. [x] **Editar una cuenta (R3, R5).**
    - **Tests**, en `PATCH accounts/{account}`:
        - por rol: una cuenta de team la editan owner y admin; una privada, solo su dueño; el owner del team recibe 403
          sobre una privada ajena;
        - nombre y tipo se editan siempre;
        - con movimientos, contando también una pata de transferencia, `initial_balance` da 422 en `initial_balance` y
          `currency` da 422 en `currency`, con los saldos, la moneda y la fila intactos;
        - sin movimientos, el saldo inicial actualiza los dos saldos, y `BalanceReconciler` no reporta nada;
        - enviar `visibility: 'private'` no cambia ni `visibility` ni `owner_id`;
        - una cuenta archivada da 422;
        - la cuenta conserva su propio nombre sin chocar consigo misma, y renombrarla con el nombre de otra cuenta del
          team da 422 en `name`;
        - una moneda que no está en la lista da 422 en `currency`;
        - una cuenta de otro team da 404.
    - **Después:** `UpdateAccountRequest` (sin `visibility` ni `owner_id`), `UpdateAccountData`, `UpdateAccountAction`
      con la cuenta bloqueada y su comentario «Not covered by tests», la ruta `accounts.update` con `scopeBindings()`, y
      `AccountController::update`, con un toast de éxito por flash.
    - **Mutation checks:** MC 2.2, MC 2.3, MC 2.4, MC 2.5 y MC 2.6.

**PR:**

- Las salidas del `test-runner` y los diffs vacíos de los mutation checks.
- Paso manual: `php artisan migrate:fresh --seed`, si la migración del índice aborta en local.

## Fase 3 · Archivar, desarchivar y eliminar (R6, R7). Nivel 1

Rama: `feat/002-account-archive-delete`.

1. [ ] **`AccountPolicy::unarchive` (D-109).**
    - **Test:** `AccountPolicyTest` recorre `archive` y `unarchive` con el mismo dataset de roles y visibilidades.
    - **Después:** el método, con la regla de `canManage`.
    - **Mutation check:** MC 3.1.
2. [ ] **Archivar y desarchivar (R6, D-052).**
    - **Tests**, en `POST` y `DELETE accounts/{account}/archive`:
        - por rol, en los dos sentidos;
        - una privada archivada por D-016: su dueño vuelve como member y la desarchiva; el owner del team recibe 403;
        - una privada archivada por D-017: su dueño pasa de viewer a member y la desarchiva; el owner del team recibe
          403;
        - se archiva con un saldo distinto de cero;
        - archivar pausa sus recurrentes, y desarchivar no los reanuda;
        - una cuenta de otro team da 404 en cada ruta.
    - **Después:**
        - `ArchiveAccountAction`, que bloquea la cuenta, la archiva y pausa sus recurrentes;
        - `UnarchiveAccountAction`, que también la bloquea;
        - las rutas `accounts.archive` y `accounts.unarchive`, y los métodos del controller con su toast;
        - el comentario de `RemoveTeamMemberAction` cita D-109.
    - **Mutation checks:** MC 3.1 por HTTP, MC 3.4, MC 3.5 y MC 3.6.
3. [ ] **Eliminar una cuenta (R7).**
    - **Tests**, en `DELETE accounts/{account}`:
        - por rol;
        - con movimientos, contando también una pata de transferencia, da 422 con un mensaje que propone archivarla, y
          la fila sigue existiendo;
        - con un recurrente pausado, lo mismo;
        - una cuenta archivada y vacía se elimina;
        - una cuenta de otro team da 404.
    - **Después:** `DeleteAccountAction`, que bloquea la cuenta, con su comentario sobre el límite de los recurrentes,
      la ruta `accounts.destroy` y `AccountController::destroy`, con un toast de éxito por flash.
    - **Mutation checks:** MC 3.2, MC 3.3 y MC 3.6.

**PR:** las salidas del `test-runner` y los diffs vacíos de los mutation checks.

## Fase 4 · Transferencias entre monedas y reconciliación (R8, R9, R10). Nivel 1

Rama: `feat/002-multi-currency-transfers`.

1. [ ] **Límite de D-109 (R8).**
    - **Test:** hay una transferencia team → privada; la privada se archiva porque su dueño sale del team; un admin
      intenta borrarla y recibe 422, con saldos y filas intactos.
    - Pasa desde el principio, porque protege `DeleteTransferAction.php:69`.
    - **Mutation check:** MC 4.6.
2. [ ] **`to_amount` al crear (R9).**
    - **Tests:**
        - en la misma moneda, sin `to_amount`, se copia `amount`;
        - en la misma moneda, con `to_amount` distinto, da 422 en `to_amount`;
        - entre monedas, sin `to_amount`, da 422 en `to_amount`;
        - entre monedas, los saldos de las dos cuentas reflejan `amount` y `to_amount`.
    - **Después:**
        - `to_amount` en `StoreTransferRequest` y `CreateTransferData`;
        - `TransferRules::resolveToAmount`;
        - `CreateTransferAction` escribe la pata de ingreso con su monto;
        - los helpers `transferData` y `recordTransfer` aceptan `to_amount`.
    - **Mutation checks:** MC 4.1, MC 4.2 y MC 4.3.
3. [ ] **`to_amount` al editar (R9).**
    - **Tests:**
        - cambiar una cuenta por otra de otra moneda exige `to_amount`;
        - los saldos son correctos después de editar una transferencia entre monedas y de borrarla.
    - **Después:** `to_amount` en `UpdateTransferRequest` y `UpdateTransferData`. `UpdateTransferAction` valida contra
      las cuentas nuevas, escribe el monto de la pata de ingreso y lo aplica a la cuenta destino.
    - **Mutation check:** MC 4.4.
4. [ ] **Reconciliación con varias monedas (R10).**
    - **Tests:** una transferencia entre monedas con montos distintos no se reporta; una en la misma moneda con montos
      distintos sí (`AmountMismatch`).
    - **Después:** `brokenGroupsFor` y `reasonsFor` tienen en cuenta la moneda.
    - **Mutation check:** MC 4.5.

**PR:** las salidas del `test-runner` y los diffs vacíos de los mutation checks.

## Fase 5a · Pantalla de cuentas: servidor (R12, R13). Nivel 1

Rama: `feat/002-accounts-props`. No toca Vue.

1. [ ] **Props por cuenta.**
    - **Tests** de props de `accounts.index`:
        - por rol, también para el viewer;
        - `initialBalance` y `currentBalance` son `null` en una privada ajena;
        - `hasMovements` es `null` en una privada ajena, y el dueño recibe el valor real;
        - `can.unarchive`;
        - `currencies` (la lista del config) para el diálogo de crear;
        - el número de queries no crece con el número de cuentas.
    - **Después:** `withExists('transactions')` y la prop `currencies` en `AccountController::index`, y `hasMovements`
      y `can.unarchive` en `AccountResource`.
    - **Mutation check:** MC 5a.3.
2. [ ] **Totales por moneda (D-112).**
    - **Tests:**
        - un total por moneda;
        - el total de un miembro no cambia cuando cambia el saldo de una privada ajena;
        - las cuentas archivadas no suman.
    - **Después:** `AccountTotals`, con BCMath, y la prop en `AccountController::index`.
    - **Mutation checks:** MC 5a.1 y MC 5a.2.

**PR:** las salidas del `test-runner` y los diffs vacíos de los mutation checks.

## Fase 5b · Pantalla de cuentas y moneda del team: interfaz (R12, R13, R2). Nivel 3

Rama: `feat/002-accounts-ui`.

1. [ ] **Glosario (D-099).** Se proponen los términos que faltan: archivar/desarchivar, los cinco tipos de cuenta y los
       valores de la visibilidad (equipo/privada). «Moneda», «saldo inicial» y «visibilidad», con sus attributes de
       validación, ya se añadieron antes de la fase 2. Se espera aprobación de la decisión antes de usarlos. Después:
    - `AccountType::label()` pasa por `__()`, como `TeamRole::label()`, con sus textos en `lang/es.json`;
    - la visibilidad se traduce de la misma forma.
2. [ ] **Lista de cuentas.**
    - `AccountController::index` deja de usar la moneda del team para formatear (D-084): la prop `currency` pasa a
      `defaultCurrency`, que solo rellena el diálogo de crear. `AccountControllerTest` se ajusta.
    - `accounts/Index.vue` muestra:
        - las cuentas activas y, aparte, las archivadas, con `formatMoney` en la moneda de cada cuenta;
        - el dueño de las privadas;
        - los totales;
        - el estado vacío, con la acción de crear si el rol puede.
    - La página tiene un `<h1>` y su breadcrumb pasa por `t()`.
3. [ ] **Diálogos de crear y editar.**
    - Los errores de validación y los 422 de negocio se muestran en su campo.
    - El 422 de cuenta archivada llega en la clave `account`, que no es un campo del formulario: el diálogo lo muestra
      como error general.
    - La visibilidad solo aparece en teams familiares, y «privada» solo con `can.createPrivateAccount`.
    - Al editar, la visibilidad siempre, y la moneda y el saldo inicial cuando `hasMovements` es `true`, se muestran
      como de solo lectura y explican por qué.
4. [ ] **Confirmaciones.**
    - Archivar muestra el saldo, si el usuario lo ve, y avisa de que queda congelado.
    - Desarchivar pide confirmación.
    - Eliminar avisa de que no se puede deshacer.
    - Cada acción termina con su toast (D-104).
5. [ ] **Moneda en `teams/Edit.vue`.** `TeamController::edit` envía la prop `currencies`, con un test de props. El
       campo usa esa lista y solo lo ven quienes pueden editar el team.

Cada tarea pasa las guardas de traducciones (Vitest) y `npm run types:check`, y termina con su checklist manual en
español: claro y oscuro, 375 px y 1280 px, recorrido con teclado, foco devuelto al cerrar los diálogos, y axe DevTools
(D-095, D-108).

**PR:** el checklist manual de la fase, completo.

## Fase 6 · Seeder y docs (R14). Nivel 3

Rama: `chore/002-seeder-docs`.

1. [ ] **`DemoSeeder`.**
    - Deja de cambiar `teams.currency` y crea al menos una cuenta en USD.
    - La transferencia de `:170-191` pasa a `CreateTransferAction`, y se añade una entre DOP y USD con `to_amount`.
    - Verificación: `php artisan migrate:fresh --seed` y `php artisan nestly:reconcile` sin desviaciones, con su salida
      cruda en el resumen.
2. [ ] **Notas en los docs (D-071).** ERD, TRD y PRD reciben una nota que remite a D-084 donde hablan de una moneda
       por team. Commit `docs(002): ...`.

**PR:** la salida de `nestly:reconcile` después de sembrar.
