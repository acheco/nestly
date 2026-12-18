# Spec 002 · Cuentas

- **Estado:** aprobada (2026-12-18).
- **Fecha:** 2026-12-18.
- **Referencias:** D-011 a D-017, D-022, D-052, D-071, D-073, D-074, D-078, D-079, D-080, D-084, D-091, D-098, D-099,
  D-106, D-108, D-109 a D-113; constitución §2, §3, §4 y §5; `specs/backlog.md` (sección «Spec `002-accounts`»).

## Objetivo

Que un team pueda gestionar sus cuentas de principio a fin: crearlas, editarlas, archivarlas, desarchivarlas y
eliminarlas, cada una con su propia moneda (D-084), respetando la privacidad de las cuentas privadas y los roles.

El inventario del 2026-12-18 muestra que hoy solo existen el esquema, `AccountPolicy`, `AccountResource` y la ruta
`accounts.index`, cuya página tiene la plantilla vacía. No hay actions, DTOs, Form Requests ni rutas de escritura de
cuentas. Esta spec construye esa parte del dominio y su interfaz.

## Alcance

### Incluye

- La configuración de monedas y la moneda por defecto del team (D-084, D-113).
- La moneda por cuenta, con su migración y las reglas de D-084.
- Crear, editar, archivar, desarchivar y eliminar cuentas: rutas, Form Requests, DTOs y actions (D-109, D-110, D-111).
- El bloqueo de escrituras sobre cuentas archivadas en las actions de transacciones y transferencias (D-109).
- Transferencias entre monedas (`to_amount`) y su efecto en la reconciliación (D-084).
- La moneda de los budgets en el dominio, sin rutas ni pantallas (D-084).
- La pantalla de cuentas: lista, totales por moneda (D-112), diálogos de crear y editar, y confirmaciones de archivar,
  desarchivar y eliminar.
- El campo de moneda en la pantalla de ajustes del team (D-113).
- El cierre de D-014: el 422 de cuenta privada en un team personal, cuyo test está hoy en `->todo()`.
- `DemoSeeder` y las notas en los docs que hablan de una moneda por team (D-071).

### No incluye

- Una página de detalle de cuenta con su lista de movimientos: va en la spec de transacciones, que es la que crea las
  pantallas de movimientos.
- Pantallas de transacciones, transferencias, budgets y recurrentes.
- Color o icono de cuenta (no existen en el esquema; se evalúan para v1.1).
- Conversión entre monedas y tasas de cambio (D-084: v1.1).
- La autorización en el controller de `dashboard` y `teams.edit` (backlog): no es de cuentas.
- El registro en `audit_logs` de los cambios de cuentas: sigue pendiente, como el `TODO(audit)` de
  `RemoveTeamMemberAction`.
- Tests de navegador nuevos (D-108).

## Requisitos

Cada criterio indica cómo se verifica: _(Pest feature)_, _(Vitest)_ o _(Manual)_, que va al checklist del resumen de
la tarea (D-108). Cada requisito declara su nivel de riesgo (D-106); el plan de cada tarea lo confirma.

### R1 · Configuración de monedas

**Nivel 2:** configuración y validación.

- `config/nestly.php` nuevo, con `currencies` (DOP, USD y EUR) y `default_currency`, que se lee de
  `NESTLY_DEFAULT_CURRENCY`. `.env.example` la fija en DOP.
- `default_currency` tiene que estar en `currencies`. Si no lo está, la app falla al arrancar con un mensaje claro, no
  en mitad de una request. _(Pest feature)_
- Solo se aceptan monedas de la lista, y se validan sin dependencias nuevas (D-072). _(Pest feature, en cada Form
  Request que reciba una moneda)_
- Ampliar la lista es añadir una línea al config. Quedan fuera las monedas con más de 2 decimales (D-084).

### R2 · Moneda del team

**Nivel 1:** autorización por rol.

- Los teams nuevos, incluido el personal del registro, toman `config('nestly.default_currency')`, no el
  `default('USD')` de la migración. _(Pest feature)_
- Owner y admin cambian la moneda del team desde `teams/Edit`, con los mismos permisos que para editar el team
  (`TeamPolicy::update`, D-113). Member y viewer no pueden. _(Pest feature, por rol)_
- `SaveTeamRequest` y `TeamController::update` aceptan `currency`, validada contra la lista (R1), como el resto de campos
  del team en el starter kit. _(Pest feature)_
- Cambiarla no modifica ninguna cuenta. _(Pest feature: las cuentas conservan su moneda.)_

### R3 · Moneda de la cuenta

**Nivel 1:** dinero.

- Migración: `accounts.currency char(3) NOT NULL` con `CHECK (currency ~ '^[A-Z]{3}$')`. Las filas que existen se
  rellenan con la moneda de su team. _(Pest feature de esquema)_
- La moneda es obligatoria al crear la cuenta. El formulario la rellena con la moneda del team (R4).
- Solo se puede cambiar mientras la cuenta no tiene movimientos. Después, la action responde 422 en el campo
  `currency` (D-084). _(Pest feature: el error deja intactas la cuenta, su moneda y sus saldos.)_
- «Movimientos» incluye las patas de transferencia. La comprobación se hace con la cuenta bloqueada (`lockForUpdate`),
  para que no se cuele un movimiento entre la comprobación y el cambio (ver Riesgos).
- La moneda de una cuenta privada la ve todo el team, igual que su nombre (D-084). `AccountResource` expone `currency`
  siempre. _(Pest feature: un miembro que no es el dueño recibe `currency` y no recibe saldos.)_

### R4 · Crear una cuenta

**Nivel 1:** autorización por rol, privacidad y dinero (saldo inicial).

- Campos: nombre, tipo, moneda (por defecto, la del team), saldo inicial (por defecto 0) y visibilidad. Sin color ni
  icono.
- La visibilidad solo se muestra en teams familiares, y la opción «privada» solo si el rol puede crearla
  (`can.createPrivateAccount`).
- Permisos (`AccountPolicy::create`): las cuentas de team, owner y admin; las privadas, cualquier rol menos viewer
  (D-011). Una privada queda con `owner_id` del usuario que la crea. _(Pest feature, por rol y visibilidad)_
- Una cuenta privada en un team personal se rechaza con 422 en la action, no en la policy (D-013, D-014). Este test
  sustituye al `->todo()` actual. _(Pest feature: no se crea ninguna fila.)_
- El saldo inicial admite valores negativos en cualquier tipo de cuenta (D-110). `current_balance` arranca igual que
  `initial_balance`. _(Pest feature)_
- El nombre es único en el team, sin distinguir mayúsculas y contando las archivadas (D-111). Si está repetido, la
  respuesta es 422 en el campo `name`, tanto si lo detecta el Form Request como si lo detecta el índice de PostgreSQL
  (`ConstraintViolations`). _(Pest feature, los dos caminos)_
- El tipo se valida contra `AccountType`. La violación de `accounts_type_valid` se traduce a 422 (D-018) con una
  entrada nueva en `ConstraintViolations::MAP`, que hoy no la tiene.
- El flujo sigue el de `CLAUDE.md`: Form Request → `Gate::authorize` → DTO → action.

### R5 · Editar una cuenta

**Nivel 1:** dinero, privacidad y autorización por rol.

- Permisos (`AccountPolicy::update`): una cuenta de team la editan owner y admin; una privada, solo su dueño mientras
  sea al menos member, ni siquiera el owner del team. _(Pest feature, por rol, con el owner como actor sobre una
  privada ajena)_
- Nombre y tipo se editan siempre (D-110).
- El saldo inicial solo se edita mientras la cuenta no tiene movimientos. Después, 422 en el campo `initial_balance`.
  Sin movimientos, el cambio actualiza `initial_balance` y `current_balance` en la misma escritura (D-110). _(Pest
  feature: con movimientos, el error deja los dos saldos intactos; sin movimientos, la reconciliación no reporta
  desviación.)_
- La moneda sigue R3.
- La visibilidad no se puede cambiar: la action la ignora o la rechaza, y el plan elige cuál de las dos (D-110). _(Pest
  feature: después de intentarlo, visibilidad y `owner_id` no cambian.)_
- El nombre sigue la unicidad de R4, excluyendo la propia cuenta. _(Pest feature)_
- Una cuenta archivada no se edita: hay que desarchivarla primero (D-109). _(Pest feature)_

### R6 · Archivar y desarchivar

**Nivel 1:** privacidad y autorización por rol.

- Archivar y desarchivar siguen la misma regla de permisos (`AccountPolicy::archive`, D-109): owner y admin para las
  cuentas de team, y solo el dueño, mientras sea al menos member, para las privadas. _(Pest feature, por rol y en los
  dos sentidos)_
- Una cuenta privada archivada por D-016 o D-017 la puede desarchivar su dueño cuando vuelve a ser member o más, y
  nadie más. _(Pest feature: el dueño que vuelve puede; el owner del team no.)_
- Se puede archivar con cualquier saldo (D-109). La confirmación muestra el saldo a quien lo puede ver y avisa de que
  queda congelado. _(Manual)_
- Archivar una cuenta con recurrentes los pausa (D-052). Si esa pausa todavía no está implementada, el plan lo dice y la
  tarea la incluye. Desarchivar no los reanuda solos. _(Pest feature)_
- El aviso de D-052 a owners y admins queda fuera: va a la spec de recurrentes, que decide el canal (backlog).
- El comentario de `RemoveTeamMemberAction` pasa a citar D-109.

### R7 · Eliminar una cuenta

**Nivel 1:** dinero (integridad del historial) y autorización por rol.

- Permisos (`AccountPolicy::delete`): los mismos que para editar (R5).
- Se elimina solo si no tiene movimientos (D-015) ni gastos recurrentes, activos o pausados (D-109). Si tiene alguno de
  los dos, la action responde 422 con un mensaje que explica por qué y propone archivarla. _(Pest feature, un test por
  motivo: la fila sigue existiendo.)_
- La comprobación se hace con la cuenta bloqueada, como en R3.
- Se puede eliminar una cuenta archivada que cumpla las condiciones.

### R8 · Las cuentas archivadas son de solo lectura

**Nivel 1:** dinero.

- Las actions de transacciones y transferencias rechazan con 422 cualquier escritura que toque una cuenta archivada:
  crear, editar o borrar un movimiento, incluida cualquiera de las dos patas de una transferencia, y también editar una
  transferencia para moverla a una cuenta archivada (D-109). _(Pest feature, un test por action; cada error deja
  intactos saldos y filas.)_
- El plan verifica, con archivo y línea, si alguna action lo comprueba ya. Las que lo hagan conservan su
  comportamiento; las que no, lo añaden en `Actions/Transactions/Support`.
- Límite aceptado (D-109): una transferencia entre una cuenta del team y una privada archivada cuyo dueño ya no es
  miembro no la puede borrar nadie. _(Pest feature que fija el límite: el admin recibe 422.)_

### R9 · Transferencias entre monedas

**Nivel 1:** dinero.

- `StoreTransferRequest`, `UpdateTransferRequest`, `CreateTransferData` y `UpdateTransferData` añaden `to_amount`
  opcional, con las mismas reglas que `amount`.
- Con la misma moneda: si se omite `to_amount`, se copia `amount`; si llega distinto, 422 (D-084). _(Pest feature)_
- Con monedas distintas: `to_amount` es obligatorio. _(Pest feature)_
- Al editar, la regla se valida contra las cuentas nuevas, porque cambiar una cuenta puede cambiar el par de monedas.
  _(Pest feature)_
- La pata de ingreso guarda `to_amount` y lo aplica al saldo de la cuenta destino. `DeleteTransferAction` ya revierte
  cada pata con su monto. _(Pest feature: saldos de las dos cuentas después de crear, editar y borrar.)_
- No se guarda ni se consulta ninguna tasa (D-084).
- Los helpers `transferData` y `recordTransfer` de `tests/Pest.php` aceptan `to_amount`.

### R10 · Reconciliación con varias monedas

**Nivel 1:** dinero.

- `BalanceReconciler::brokenGroupsFor` solo marca `AmountMismatch` si las dos cuentas tienen la misma moneda (D-084).
  Sigue siendo SQL independiente de las actions (D-030). _(Pest feature: una transferencia entre monedas con montos
  distintos no se reporta, y una en la misma moneda con montos distintos sí.)_
- El cálculo de saldos no cambia: cada cuenta suma solo sus filas.

### R11 · Moneda de los budgets

**Nivel 1:** dinero (sin rutas todavía).

- `budgets.currency char(3) NOT NULL`, rellenada con la moneda del team en las filas que existen.
- La exclusión `budgets_no_overlap` añade `currency WITH =`: un budget por categoría, moneda y periodo (D-084). El plan
  revisa si su entrada en `ConstraintViolations::MAP` cambia. _(Pest feature de esquema)_
- `spent` (D-040) todavía no existe. La regla de que sume solo las transacciones en la moneda del budget queda en el
  backlog para la spec de budgets.

### R12 · Pantalla de cuentas

**Nivel 2:** respuestas HTTP y props; privacidad en el nivel 1.

- `accounts/Index.vue` muestra las cuentas activas y, aparte, las archivadas. Cada cuenta muestra nombre, tipo,
  moneda, saldo con `formatMoney` en su propia moneda (D-084, D-093) y, si es privada, su dueño.
- Una cuenta privada ajena muestra nombre, tipo, moneda y dueño, sin saldo. El servidor no envía sus saldos
  (`AccountResource`). _(Pest feature de props: `initialBalance` y `currentBalance` son `null`.)_
- Totales por moneda (D-112): suman solo las cuentas activas cuyo saldo ve el usuario. Se calculan en el servidor con
  la misma comprobación que `viewBalance`. _(Pest feature: el total de un miembro no cambia cuando cambia el saldo de
  una privada ajena, y las archivadas no suman.)_
- `AccountController::index` deja de enviar la moneda del team para formatear (D-084).
- Las acciones se muestran según los flags `can` de cada cuenta y de la página. Un viewer ve la lista, los saldos de las
  cuentas de team y las archivadas, sin acciones. _(Pest feature de props por rol)_
- Estado vacío, con la acción de crear si el rol puede.
- La página tiene un `<h1>` y su breadcrumb pasa por `t()` (dos entradas del backlog). _(Manual)_
- Los nombres de tipo (`AccountType::label()`) y de visibilidad se traducen con el glosario de D-099. Si falta un
  término, la tarea propone su traducción antes de usarlo.
- Una cuenta de otro team responde 404 en todas las rutas de esta spec, con el owner del otro team como actor (D-073).
  _(Pest feature, una por ruta)_

### R13 · Diálogos y confirmaciones

**Nivel 3:** maquetación y textos (la lógica la cubren R4 a R7).

- Crear y editar se hacen en un diálogo. Los errores de validación y los 422 de negocio se muestran en su campo
  (D-014).
- Al editar, los campos que no se pueden cambiar (visibilidad siempre; moneda y saldo inicial con movimientos) se
  muestran como de solo lectura y explican por qué. El servidor envía un flag por cuenta para saber si tiene
  movimientos. El flag solo lo recibe quien puede editar la cuenta (`can.update`); para el resto es `null` (D-080,
  D-112).
- Archivar, desarchivar y eliminar piden confirmación. La de archivar muestra el saldo, si el usuario lo ve, y avisa
  de que queda congelado. La de eliminar avisa de que no se puede deshacer.
- Después de cada acción, toast de éxito (D-104).
- Todos los textos con `t()`, tratando de usted (D-098). _(Vitest: las guardas de traducciones existentes.)_
- Accesibilidad: recorrido con teclado de la lista y los diálogos, foco devuelto al cerrar, y axe DevTools en claro y
  en oscuro, a 375 px y a 1280 px (D-095, D-108). _(Manual)_

### R14 · Seeders y docs

**Nivel 3.**

- `DemoSeeder` asigna la moneda de cada cuenta en vez de cambiar `teams.currency`. Incluye al menos una cuenta en USD
  y una transferencia entre DOP y USD, a través de las actions reales.
- Notas en ERD, TRD y PRD donde hablan de una moneda por team, remitiendo a D-084 (D-071).
- La sección «Spec `002-accounts`» del backlog remite a esta spec.

## Decisiones

Las decisiones de esta spec se aprobaron el 2026-12-18. Su texto está en `specs/foundation/decisions.md`:

- D-109 · Archivar, desarchivar y eliminar cuentas.
- D-110 · Qué se puede editar de una cuenta.
- D-111 · Nombre de cuenta único por team.
- D-112 · Totales en la lista de cuentas.
- D-113 · Quién edita la moneda del team.

La spec implementa además D-084 (moneda por cuenta) y cierra D-014, que pasa de «parcial» a «implementada».

## Preguntas abiertas

Ninguna. Si aparece alguna al planificar, se marcará como [NEEDS CLARIFICATION].

## Riesgos

- **Carreras en las comprobaciones «sin movimientos»:** cambiar la moneda o el saldo inicial y eliminar dependen de
  que la cuenta no tenga movimientos. Si la comprobación no se hace con la cuenta bloqueada, una transacción simultánea
  puede colarse entre la comprobación y la escritura. Las actions de movimientos ya bloquean las cuentas (D-078), así
  que basta con que estas actions bloqueen también. La suite no lo cubre, como pasa con el orden de los locks
  (backlog, Concurrencia).
- **Backfill de monedas:** la migración rellena `accounts.currency` y `budgets.currency` con la moneda del team. En
  local, los datos de demo cambian; hay que volver a sembrar.
- **Índice único de nombres:** si hay nombres duplicados en local, la migración aborta (D-111). Se arregla volviendo a
  sembrar.
- **Pausa de recurrentes (D-052):** puede que no esté implementada. Si no lo está, R6 crece; el plan lo confirma.
- **Tamaño:** la spec toca dominio de dinero (R3, R8 a R11) e interfaz (R12, R13). El plan la divide en fases
  revisables, con el dominio antes que la interfaz.

## Resumen

### Decisiones y su efecto en la constitución

| Decisión | Cambio en la constitución                                                 |
| -------- | ------------------------------------------------------------------------- |
| D-109    | §4: la fila «Gestionar cuentas del team» incluye desarchivar y cita D-109 |
| D-110    | Ninguno                                                                   |
| D-111    | Ninguno                                                                   |
| D-112    | Ninguno                                                                   |
| D-113    | §4: la nota de la fila que edita el team, si existe, cita D-113           |

### Lo que se añade a `specs/backlog.md`

- **Detalle de cuenta con movimientos:** en la spec de transacciones.
- **Color e icono de cuenta:** a evaluar para v1.1.
- **Auditoría de cuentas:** registrar en `audit_logs` crear, editar, archivar, desarchivar y eliminar, junto con el
  `TODO(audit)` de `RemoveTeamMemberAction`.
- **Aviso de recurrentes pausados (D-052):** en la spec de recurrentes, que decide el canal.
- **Moneda en el gasto de los budgets (D-040, D-084):** en la spec de budgets.

### Lo que se cierra en `specs/backlog.md`

- La sección «Spec `002-accounts`», que pasa a esta spec.
- El breadcrumb de `pages/accounts/Index.vue` sin `t()` y la falta de `<h1>` en `accounts/Index.vue` (R12).
