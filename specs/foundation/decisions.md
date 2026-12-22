# Decisiones de Nestly

Registro de decisiones de negocio y técnicas. **Este archivo, junto con el código, manda sobre el PRD, el TRD y el ERD** cuando haya contradicción.

Formato: cada decisión tiene ID, fecha, contexto breve, decisión y consecuencias. No se borran decisiones: si una cambia, se marca como `Reemplazada por D-XXX`.

---

## Teams y roles

### D-001 · Team personal por defecto
- **Fecha:** anterior a nov 2026 (PRD v2.5)
- **Decisión:** al registrarse se crea un Team con el usuario como owner y `is_personal = true`. `is_personal` se fija al crear el team y **no** se recalcula según la cantidad de miembros.
- **Consecuencia:** se descarta la idea de personal/family como estado derivado del conteo de miembros.

### D-002 · Naming: se mantiene `Team`
- **Decisión:** se conserva el modelo `Team` del starter kit y la columna `team_id`. No se renombra a `Workspace`.

### D-003 · Matriz de roles
- **Estado:** parcialmente reemplazada por D-077 en lo que el admin puede hacer con los miembros.
- **Decisión:**
    - **owner:** hace y ve todo.
    - **admin:** gestiona todo, excepto eliminar el team.
    - **member:** solo registra transacciones y edita las propias. No gestiona cuentas, budgets ni categorías.
    - **viewer:** solo lectura.

### D-004 · Eliminar un team usa soft delete
- **Fecha:** 2026-11-02
- **Contexto:** ERD §4.3.10 y PRD §1.6.4 hablan de cascade ("se elimina con todo su contenido"), pero el código usa soft delete y conserva cuentas y categorías.
- **Decisión:** se mantiene el soft delete. Son datos financieros y deben poder recuperarse y auditarse.
- **Consecuencia:** corregir ERD §4.3.10 y PRD §1.6.4. Una purga definitiva, si llega a hacer falta, será un proceso explícito aparte.

### D-077 · Qué puede hacer el admin con los miembros
- **Fecha:** 2026-11-05
- **Estado:** aprobada. Reemplaza en parte a D-003.
- **Contexto:** D-003 dice que el admin "gestiona todo, excepto eliminar el team", pero en el código el admin no gestiona miembros y puede invitar con cualquier rol, incluido owner. Eso permite dos bugs en `main`: un admin invita a alguien como owner y el team acaba con dos owners, y un owner se cambia el rol a sí mismo y el team se queda sin owner.
- **Decisión:**
    - El admin invita y elimina members y viewers, y cambia el rol entre esos dos.
    - El admin no actúa sobre otros admins ni sobre el owner, y no puede ascender a nadie a admin.
    - El admin solo cancela invitaciones de member y de viewer.
    - Hasta la spec `003`, nadie puede invitar como owner ni cambiar el rol de un owner, tampoco el propio owner.
- **Consecuencias:**
    - `TeamPolicy` recibe también al miembro afectado y el rol asignado.
    - Se mantiene el orden de D-073: primero el filtro por team (404), después el rol.
    - D-016 y D-017 se aplican también cuando actúa un admin.
    - Se ajustan los tests que esperan que el admin no pueda hacer esto, y se corrigen los dos bugs con tests primero.

### D-081 · El owner no puede salir de su team
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** `TeamPolicy::leave` ya lo aplica, pero no había decisión.
- **Decisión:** el owner no puede salir de su team. Hoy su única salida es eliminar el team.
- **Consecuencia:** se revisa cuando exista la transferencia de ownership (spec `003`).

### D-082 · Los teams personales no se eliminan ni se abandonan
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** `TeamPolicy` ya lo aplica, pero no había decisión.
- **Decisión:** un team con `is_personal = true` no se puede eliminar ni abandonar.
- **Consecuencia:** qué pasa con él cuando se borra el usuario se decide en la spec `003`.

### D-089 · Un team tiene exactamente un owner
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** la constitución dice que un team siempre tiene un único owner, pero ninguna decisión lo fijaba. Se deducía de D-077 (nadie invita como owner ni cambia el rol de un owner) y de D-081 (el owner no puede salir). `main` lo incumple de dos formas: un admin puede invitar a alguien como owner, y un owner puede bajarse a sí mismo de rol.
- **Decisión:** hasta la spec `003`, todo team tiene exactamente un owner: el usuario que lo creó. Ninguna operación puede dejarlo con cero owners ni con más de uno: invitar, aceptar una invitación, cambiar un rol, eliminar a un miembro o salir del team.
- **Consecuencias:**
    - Lo aplican las policies y las actions de miembros (D-077, D-081).
    - Los dos bugs de `main` se corrigen en `fix/d-077-member-management`, con los tests primero.
    - Ese fix añade un índice único parcial en la tabla de membresías, para que PostgreSQL impida dos owners, con un test de esquema. El índice no puede impedir que quede cero.
    - La spec `003` la revisa si permite varios owners o transferir el ownership.

---

## Cuentas

### D-010 · No hay finanzas privadas dentro de un team
- **Decisión:** los budgets y los datos financieros pertenecen al team. Quien quiera llevar finanzas propias crea un team aparte donde esté solo.

### D-011 · Cuentas privadas: solo para transferencias familiares
- **Decisión:** dentro de un team familiar puede haber cuentas privadas, pero **solo** para registrar transferencias. No admiten ingresos ni gastos sueltos.
- Su saldo solo lo ve su dueño, ni siquiera el owner del team.
- Las puede crear cualquier rol excepto viewer.

### D-012 · Dirección de las transferencias con cuentas privadas (14 oct 2026)
- **Decisión:** solo team → privada o privada → team. **Nunca** privada → privada.

### D-013 · No hay cuentas privadas en teams personales (14 oct 2026)
- **Decisión:** en un team con `is_personal = true` todas las cuentas son de tipo `team`.

### D-014 · Dónde se aplica D-013: action, no policy
- **Fecha:** 2026-11-02
- **Contexto:** los docs la ponían como 422 en la action, pero un test la exigía en `AccountPolicy::create`.
- **Decisión:** es una regla de negocio, no de autorización.
    - `AccountPolicy` **no** mira `is_personal`.
    - La action de crear cuenta rechaza con **422** una cuenta privada en un team personal.
    - El controller expone a la UI el flag `can.createPrivateAccount = ! $team->is_personal && Gate::allows(...)`.
- **Consecuencia:** el test "private accounts cannot be created in a personal team" comprueba el flag en false. El 422 se cubre con un test propio.
- **Estado:** implementada. El 422 de cuenta privada en un team personal lo lanza `CreateAccountAction` (spec 002, fase 2).

### D-015 · Eliminar o archivar cuentas (23 oct 2026)
- **Decisión:** una cuenta solo se elimina si no tiene movimientos. Si tiene, se archiva.

### D-016 · Cuentas privadas al salir del team (23 oct 2026)
- **Decisión:** al salir del team o ser removido, las cuentas privadas del miembro se archivan automáticamente.

### D-017 · Cuentas privadas al degradar un member a viewer
- **Fecha:** 2026-11-02
- **Contexto:** hoy el viewer sigue viendo el saldo, pero no puede gestionar la cuenta, y los docs no cubren el caso.
- **Decisión:** al degradar a viewer, sus cuentas privadas se archivan, igual que en D-016. Es consistente con D-011, porque un viewer no puede tener cuentas privadas.
- **Consecuencias:**
    - Si vuelve a member, puede reactivarlas.
    - El dueño sigue viendo el saldo y el historial de sus cuentas archivadas mientras sea miembro del team.

### D-018 · Validación de `accounts_type_valid`
- **Fecha:** 2026-11-02
- **Decisión:** la violación del CHECK `accounts_type_valid` se traduce a **422**, igual que `categories_kind_valid`.
- **Consecuencia:** documentar el CHECK en ERD §4.4.3.

### D-084 · Moneda por cuenta
- **Fecha:** 2026-11-05
- **Estado:** aprobada. Se implementa en la spec `002-accounts`; el detalle está en `specs/002-accounts/spec.md`.
- **Contexto:** `teams.currency` existe con USD por defecto, pero nadie la elige ni la valida, y solo el seeder la cambia. Una familia puede tener cuentas en varias monedas, por ejemplo DOP y USD, y una moneda por team no lo permite.
- **Decisión:**
    - **Moneda de la cuenta:** cada cuenta tiene una moneda ISO 4217, obligatoria al crearla. Solo se aceptan las de la lista `config('nestly.currencies')` (hoy DOP, USD y EUR), que se amplía añadiendo una línea. Quedan fuera las monedas con más de 2 decimales, porque los montos son `decimal(14,2)`.
    - **Inmutable con movimientos:** la moneda se puede cambiar mientras la cuenta no tenga movimientos. Después, la action rechaza el cambio con 422.
    - **Transferencias entre monedas:** cada pata guarda el monto en la moneda de su cuenta: `amount` en la de origen y `to_amount` en la de destino. La tasa queda implícita, no se guarda, y no se consulta ninguna API de cambio.
    - **Transferencias en la misma moneda:** `to_amount` es opcional. Si se omite, se copia `amount`; si llega distinto, la respuesta es 422.
    - **Sin conversión:** los KPIs y los presupuestos se agrupan por moneda. La conversión queda para v1.1.
    - **Presupuestos:** cada budget tiene moneda, y hay uno como máximo por categoría, moneda y periodo. `spent` suma solo las transacciones de cuentas en esa moneda.
    - **Cuentas privadas:** su moneda es visible para el team, como su nombre. No es un saldo (D-011).
    - **`teams.currency`:** se mantiene, sin renombrar, como moneda por defecto del team. Rellena la moneda al crear una cuenta y ordena los grupos de los KPIs. No es un invariante: se puede editar siempre y no afecta a las cuentas existentes. Los teams nuevos, incluido el personal, toman `config('nestly.default_currency')`.
- **Consecuencias:**
    - D-022 se lee así: en los KPIs cuenta el monto de la pata del lado team, en la moneda de su cuenta. Una transferencia team → team entre monedas sigue sin contar.
    - La reconciliación solo exige montos iguales en las dos patas si sus cuentas tienen la misma moneda.
    - `AccountController::index` deja de formatear todas las cuentas con la moneda del team.
    - ERD, TRD y PRD reciben una nota que remite aquí donde hablen de una moneda por team (D-071).

### D-109 · Archivar, desarchivar y eliminar cuentas
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** D-015 dice cuándo se elimina una cuenta y cuándo se archiva, pero no si se puede desarchivar ni qué admite una cuenta archivada. `RemoveTeamMemberAction` dice en un comentario que el dueño puede reactivar sus privadas si vuelve, y D-017 lo dice solo para el viewer que vuelve a member. Además, una cuenta sin movimientos puede tener gastos recurrentes que le apuntan con una FK `RESTRICT`.
- **Decisión:**
    - **Desarchivar:** lo puede hacer quien puede archivar (la misma regla que `AccountPolicy::archive`). Una cuenta privada solo la desarchiva su dueño, mientras sea al menos member del team. Esto amplía D-016 y D-017 a cualquier vuelta al team.
    - **Una cuenta archivada es de solo lectura:** no admite movimientos nuevos, y no se puede editar ni borrar ningún movimiento que la toque, tampoco una pata de transferencia. Para corregir algo, se desarchiva primero.
    - **Archivar con saldo:** se permite con cualquier saldo, también distinto de cero. La confirmación muestra el saldo a quien lo puede ver y avisa de que queda congelado.
    - **Eliminar:** además de lo que pide D-015 (sin movimientos), la cuenta no puede tener gastos recurrentes, ni activos ni pausados. Si los tiene, la action responde 422 y la salida es archivar (D-052 pausa el recurrente).
- **Consecuencias:**
    - Límite aceptado: una transferencia entre una cuenta del team y una privada archivada cuyo dueño ya no es miembro no la puede borrar nadie, tampoco el admin aunque D-021 se lo permita, porque solo su dueño la puede desarchivar. La transferencia sigue siendo historial del team.
    - Las actions de transacciones y transferencias rechazan con 422 cualquier escritura que toque una cuenta archivada. Hay que comprobar si alguna lo hace ya.
    - `AccountPolicy` gana `unarchive` con la misma regla que `archive`, o `archive` cubre los dos sentidos. Lo decide el plan.
    - El comentario de `RemoveTeamMemberAction` pasa a citar D-109.
    - Constitución §4: la fila «Gestionar cuentas del team» incluye desarchivar y remite a D-109.

### D-110 · Qué se puede editar de una cuenta
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** la spec 002 crea la edición de cuentas. D-084 ya fija que la moneda solo se cambia mientras la cuenta no tiene movimientos. Faltan el resto de campos.
- **Decisión:**
    - **Nombre y tipo:** se pueden editar siempre. No afectan al dinero.
    - **Saldo inicial:** solo se edita mientras la cuenta no tiene movimientos, igual que la moneda (D-084). Después, la action rechaza el cambio con 422. Para corregir el saldo, se registra un movimiento.
    - **Visibilidad (team ↔ privada):** no se puede cambiar después de crear la cuenta. Pasarla de team a privada ocultaría historial que el team ya veía, y al revés expondría movimientos privados (D-080).
    - **Signo del saldo:** se permite un saldo inicial o actual negativo en cualquier tipo de cuenta (sobregiro, tarjeta de crédito), sin validación de signo.
- **Consecuencias:**
    - D-078 no cambia: `current_balance` solo se mueve con `applyTransaction`. Editar `initial_balance` sin movimientos actualiza los dos saldos en la misma escritura, porque son iguales. El plan confirma que `BalanceReconciler` lo da por coherente.
    - La UI marca como de solo lectura los campos que no se pueden editar y explica por qué.
    - Constitución: sin cambios.
- **Nota (2026-12-22):** reenviar el mismo valor no es un cambio. Con transacciones, currency e initial_balance solo dan 422 si el valor cambia; los montos se comparan con BCMath (spec 002, R3 y R5).

### D-111 · Nombre de cuenta único por team
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** el nombre de todas las cuentas, también de las privadas, lo ve todo el team (D-011). Dos cuentas con el mismo nombre se confunden en las listas y en los formularios de transferencia.
- **Decisión:** el nombre de una cuenta es único dentro de su team, sin distinguir mayúsculas y contando las archivadas, para que desarchivar nunca cree un duplicado.
- **Consecuencias:**
    - Se aplica en dos capas: la validación del Form Request y un índice único en PostgreSQL sobre `(team_id, lower(name))`. Como un usuario puede violar la constraint, necesita su entrada en `ConstraintViolations::MAP` y su mensaje traducido.
    - Antes de crear el índice, la migración aborta si encuentra duplicados (mismo patrón que D-074).
    - Constitución: sin cambios.

### D-112 · Totales en la lista de cuentas
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** con moneda por cuenta (D-084) no hay un total único, y el saldo de las privadas ajenas no se puede ver (D-011).
- **Decisión:** la lista muestra un total por moneda, que suma solo las cuentas activas cuyo saldo puede ver el usuario. Las archivadas no suman. Las privadas ajenas no suman ni dejan pista de su existencia en el total.
- **Consecuencias:**
    - El total se calcula en el servidor con la misma comprobación que `viewBalance`, no en el cliente sumando lo que llega.
    - Un test comprueba que el total de un miembro no cambia cuando cambia el saldo de una privada ajena.
    - Constitución: sin cambios.

### D-113 · Quién edita la moneda del team
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** D-084 hace de `teams.currency` la moneda por defecto, editable siempre, pero no dice quién la edita. Hoy `SaveTeamRequest` no la acepta.
- **Decisión:** la editan los mismos roles que editan el team (owner y admin, según `TeamPolicy::update`), desde la pantalla de ajustes del team. La validación usa la lista de D-084.
- **Consecuencias:**
    - `SaveTeamRequest` y la action que guarda el team aceptan `currency`. `teams/Edit` añade el campo.
    - Nota (2026-12-18): el starter kit guarda el team en `TeamController::update`, sin action propia; la moneda se guarda ahí (spec 002, R2).
    - Cambiarla no toca ninguna cuenta (D-084).
    - Constitución: si la matriz tiene la fila «Editar el team», la nota remite a D-113.

---

## Transacciones y transferencias

### D-020 · No hay transferencias con fecha futura (9 oct 2026)
- **Decisión:** solo se permiten fechas de hoy o anteriores, porque un registro futuro no refleja la cuenta real y puede no ocurrir.
- "Hoy" es el día en la zona horaria del usuario que registra.

### D-021 · Quién edita o borra transferencias con cuenta privada (12 oct 2026)
- **Decisión:** la pueden editar o borrar el creador, el dueño de la cuenta privada y el admin, siempre que tengan el permiso correspondiente.

### D-022 · Las transferencias privadas cuentan en los KPIs (12 oct 2026)
- **Decisión:** las transferencias desde o hacia cuentas privadas **sí** cuentan como ingresos o gastos en los KPIs del team familiar. Team → team no cuenta.
- La pata del lado team lleva una categoría opcional.
- No se agrega `updated_by`; la trazabilidad se lleva en `audit_logs`.

### D-079 · Solo el dueño saca dinero de su cuenta privada
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** está en PRD §1.6.3 y en `TransferRules`, pero no había decisión.
- **Decisión:** solo el dueño de una cuenta privada crea transferencias que salen de ella. Cualquier rol que pueda crear transacciones puede transferir hacia ella.
- **Consecuencias:**
    - Las ediciones también cumplen esta regla: si después de editar la transferencia sale de una cuenta privada, solo puede hacer la edición su dueño, aunque D-021 permita editar a otros.
    - Borrar una transferencia que sale de una cuenta privada sigue D-021 (creador, dueño de la cuenta privada o admin), porque borrarla no saca dinero de la cuenta: se lo devuelve.

### D-080 · La pata privada solo la ve su dueño
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** D-011 protege el saldo, pero `TransactionPolicy::view` solo exige poder ver el nombre de la cuenta.
- **Decisión:** la fila de una transferencia en una cuenta privada solo la ve el dueño de la cuenta, ni siquiera el owner del team. La pata del lado team sigue visible para el team (D-022).
- **Límite aceptado:** la pata del team muestra su monto en la moneda de su cuenta (D-084). Si las dos cuentas tienen la misma moneda, es el mismo monto que la pata privada, y un miembro puede sumar lo que entró y salió de la cuenta privada a través del team. Con monedas distintas no puede deducirlo sin conocer la tasa. En ambos casos el saldo real sigue oculto, porque `initial_balance` no es visible.
- **Consecuencia:** cambiar `TransactionPolicy::view` antes de que exista cualquier ruta de lectura de transacciones (hoy no hay ninguna).

---

## Reconciliación

### D-030 · La reconciliación solo reporta (20 oct 2026)
- **Decisión:** el job de reconciliación de saldos solo reporta desviaciones. La corrección es un paso manual explícito (`nestly:reconcile --fix`), nunca automático.

---

## Categorías

### D-083 · Categorías de sistema
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** `CategoryPolicy` ya lo aplica, pero no había decisión.
- **Decisión:** las categorías con `is_system = true` se pueden archivar, pero nadie puede editarlas ni eliminarlas, tampoco el owner.
- **Consecuencia:** ninguna en el código actual.

---

## Presupuestos

### D-040 · `Budget.spent` se calcula al leer
- **Fecha:** 2026-11-02
- **Contexto:** TRD §3.8.1 lo recalcula y persiste, pero la columna no existe en el ERD y la API lo calcula al leer.
- **Decisión:** se calcula al leer, sin columna. Solo se optimiza (columna o cache) si una medición lo justifica.
- **Consecuencia:** corregir TRD §3.8.1.

---

## Gastos recurrentes

### D-050 · Zona horaria de los recurrentes
- **Fecha:** 2026-11-02
- **Contexto:** el recurrente es del team, pero la timezone es del usuario. No estaba definido qué zona marca el "hoy" de la ejecución.
- **Decisión:** el recurrente guarda su propia columna `timezone`, tomada del creador en el momento de crearlo. El job usa esa zona.

### D-051 · Recurrente cuando su creador sale del team
- **Fecha:** 2026-11-02
- **Decisión:** el recurrente pertenece al team y sigue ejecutándose. El creador queda solo como referencia histórica (ver anonimización).

### D-052 · Recurrente con cuenta archivada
- **Fecha:** 2026-11-02
- **Estado:** parcial. La pausa se implementa en la spec 002-accounts; el aviso a owners y admins, en la spec de recurrentes, que decide el canal.
- **Decisión:** si la cuenta del recurrente se archiva, el recurrente se **pausa** automáticamente y se notifica a los owners y admins del team.

### D-053 · Días de aviso de recurrentes
- **Contexto:** TRD §3.8.2 dice "config por usuario", pero la columna está en cada recurrente.
- **Decisión:** se configura por recurrente, como en el esquema actual.
- **Consecuencia:** corregir TRD §3.8.2.

---

## Usuarios

### D-060 · Borrar usuario = anonimizar (23 oct 2026)
- **Decisión:** borrar un usuario lo anonimiza en vez de eliminar su fila.
- **Estado:** pendiente de implementar (spec `003-user-anonymization`).
- **Mitigación temporal (2026-11-02):** mientras no exista la anonimización, el borrado de cuenta se bloquea con un mensaje claro si el usuario tiene cuentas privadas, recurrentes creados o es el único owner de un team compartido. Así se evitan el 500 y los teams sin owner.

### D-076 · Ampliación de la mitigación de D-060
- **Fecha:** 2026-11-04
- **Estado:** aprobada.
- **Contexto:** borrar un usuario deja su team personal sin miembros y pone `created_by` en `NULL` en sus transacciones, de forma irreversible.
- **Decisión:** mientras no exista la anonimización, el borrado también se bloquea si el usuario creó transacciones en cualquier team.
- **Consecuencias:**
    - No se pierde autoría ni quedan datos inaccesibles con movimientos.
    - Puede seguir quedando un team personal vacío, sin datos financieros que perder.
    - Se retira cuando se implemente `003-user-anonymization`.

---

## Transversal

### D-070 · Offline en el MVP es solo lectura
- **Fecha:** 2026-11-02
- **Contexto:** el PRD pide una cola de mutaciones offline y el TRD habla de "offline básico".
- **Decisión:** en el MVP no se encolan mutaciones offline. Encolar movimientos de dinero choca con los locks y con el saldo en tiempo real.
- **Consecuencia:** corregir el PRD. Una cola de mutaciones se reevaluaría en una versión futura.

### D-071 · Fuente de verdad de la documentación
- **Fecha:** 2026-11-02
- **Decisión:** si el código y este archivo contradicen al PRD, el TRD o el ERD, mandan el código y este archivo. Los docs no se reescriben completos: se marcan las secciones obsoletas con una nota que remite a la decisión correspondiente.

### D-072 · Dependencias del TRD no instaladas
- **Fecha:** 2026-11-02
- **Decisión:** Pinia, zod, la librería de gráficos y vite-plugin-pwa **no** se instalan por estar en el TRD. Cada una se añade solo cuando una spec la justifique.

### D-073 · Un recurso de otro team responde 404
- **Fecha:** 2026-11-03
- **Contexto:** la regla solo estaba en `CLAUDE.md`. Responder 403 confirmaría que el recurso existe en otro team.
- **Decisión:** todo id recibido en una request se resuelve a través del team de la ruta. Si no pertenece a ese team, la respuesta es **404**, sea cual sea el rol del actor.
    - Aplica al recurso de la URL y a los ids del cuerpo de la request (`account_id`, `category_id`, ...).
    - Aplica también a un usuario que no es miembro del team cuando se le gestiona como miembro.
    - El filtro por team se aplica antes de cualquier comprobación de rol o de autoría.
    - Un usuario que no es miembro del team de la URL sigue recibiendo **403** de `EnsureTeamMembership`.
- **Consecuencia:** corregir `TeamMemberController::destroy`, que hoy responde con éxito a un usuario ajeno al team. Los tests cross-team usan como actor el rol más privilegiado que puede hacer la acción.

### D-074 · PostgreSQL garantiza que las referencias no crucen de team
- **Fecha:** 2026-11-03
- **Estado:** implementada (migración `2026_11_03_120000_add_composite_team_foreign_keys`).
- **Contexto:** D-073 protege estas referencias solo en la aplicación. Una FK simple comprueba que la fila exista, no que sea del mismo team, así que un bug en una action podría escribir una referencia a otro team sin que la base lo impida.
- **Decisión:** toda referencia entre tablas con `team_id` usa una FK compuesta `(columna, team_id)` hacia `(id, team_id)`.
    - Tablas referenciadas, con un `UNIQUE (id, team_id)` nuevo: `accounts`, `categories`, `recurring_expenses`.
    - FKs que se reemplazan: `transactions` (`account_id`, `category_id`, `recurring_id`), `recurring_expenses` (`account_id`, `category_id`), `budgets` (`category_id`), `categories` (`parent_id`).
    - Se conserva `ON DELETE RESTRICT`. `transactions.recurring_id` usa `ON DELETE SET NULL (recurring_id)`, para no anular también `team_id`.
    - Los filtros de D-073 se mantienen: siguen dando el 404, y la FK es la última red.
- **Consecuencias:**
    - Una sola migración nueva, sin editar las existentes. Antes de cambiar nada, aborta si encuentra filas cruzadas.
    - `ConstraintViolations` no cambia: estas violaciones no las puede provocar un usuario, y si ocurren son un bug y deben dar 500.
    - Se añaden tests de esquema en `tests/Feature/Database` para las 7 relaciones.
    - Quedan fuera `owner_id` y `created_by`, que apuntan a `users`, no a una tabla con `team_id`, y `audit_logs.model_id`, que es polimórfico (`model_type` + `model_id`) y no admite FK.

### D-075 · PostgreSQL 18 en local y en CI
- **Fecha:** 2026-11-03
- **Estado:** aprobada.
- **Contexto:** el entorno local corre PostgreSQL 18 y el CI la 16, y los docs declaran la 16. Una prueba que pasa en local no demuestra el comportamiento en CI. P-001 lo dejó en evidencia: en local, un `RESTRICT` devuelve `23001`, mientras los docs dicen `23503`, y no hay una versión de referencia para resolverlo.
- **Decisión:** el proyecto usa PostgreSQL 18 en local y en CI. Cambiar de versión mayor requiere una decisión nueva.
- **Consecuencias:**
    - La imagen de CI pasa a `postgres:18`.
    - README y `CLAUDE.md` declaran la 18. El TRD conserva su texto con una nota que remite a esta decisión (D-071).
    - Los SQLSTATE se verifican contra la 18 antes de escribir cualquier traducción de errores.

### D-078 · Reglas de dinero
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** estas reglas solo estaban en `CLAUDE.md`.
- **Decisión:**
    - Los montos son `decimal(14,2)` y se manejan como strings numéricos con BCMath a `Money::SCALE`. Nunca con floats.
    - `accounts.current_balance` solo cambia con `Account::applyTransaction()` dentro de una action. Revertir es aplicar el tipo opuesto.
    - Toda escritura bloquea las cuentas afectadas con `lockForUpdate()` dentro de `DB::transaction`. Varias cuentas se bloquean en una sola consulta ordenada por `id`.
    - Una transferencia son dos filas que comparten `transfer_group_id`, y solo la cambian sus propias actions.
- **Consecuencias:**
    - Ningún cambio de código.
    - `CLAUDE.md` remite a esta decisión.
    - La suite no cubre el orden de los locks; está anotado en `specs/backlog.md` (Concurrencia).

### D-085 · Interfaz en español en el MVP
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** la app mezcla español e inglés, `APP_LOCALE` es `en` y los textos en español están escritos en el código con `TODO(i18n)`.
- **Decisión:**
    - Toda la interfaz está en español en el MVP: pantallas, correos, mensajes de validación, toasts y el nombre del team personal.
    - Los textos del backend van en archivos de traducción (`lang/es`) y se usan con `__()`, no escritos en el código.
    - Cómo se traduce el frontend se decide en la spec `001`.
    - El código, los comentarios y los commits siguen en inglés.
- **Consecuencias:**
    - `APP_LOCALE` pasa a `es`, y se traducen las pantallas y correos del starter kit.
    - Los textos marcados con `TODO(i18n)` pasan a `lang/es`.
    - El multiidioma queda fuera del MVP.

### D-086 · PHP 8.5
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** el entorno local usa PHP 8.5 y el CI la 8.3, así que el CI no prueba el mismo entorno. `composer.json` permite desde la 8.3.
- **Decisión:** el proyecto usa PHP 8.5 en local, en CI y en producción. `composer.json` exige `^8.5`.
- **Consecuencias:**
    - Cambiar `tests.yml`, `composer.json` y `composer.lock`.
    - El TRD conserva su texto con una nota que remite aquí (D-071).

### D-087 · Commits de solo documentación
- **Fecha:** 2026-11-05
- **Estado:** reemplazada por D-100.
- **Contexto:** `vp check` también revisa los archivos `.md`, y eso hizo fallar el CI en el PR #12.
- **Decisión:** los commits que solo tocan documentación no ejecutan `composer ci:check`, pero sí `npm run check`.
- **Consecuencia:** corregir `CLAUDE.md`.

### D-088 · Sin umbral de cobertura
- **Fecha:** 2026-11-05
- **Estado:** aprobada.
- **Contexto:** la cobertura no se mide.
- **Decisión:** no hay umbral de cobertura. La calidad se protege con tests primero, rutas de error que comprueban que nada cambió y mutation checks.
- **Consecuencia:** el CI sigue con `coverage: none`.

---

## Frontend

### D-090 · Identidad visual propia
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** `docs/Design_System_Tokens_CSS.md` define una paleta (azul `#4F7CFF`, oscuro por defecto, Inter y JetBrains Mono) que nunca se aplicó: el código usa los tokens neutros del starter kit. El usuario diseñó en Figma una identidad propia.
- **Decisión:** la identidad visual de Nestly es la de la spec 001 (tokens de R4, fuentes y radios), con las capturas de `specs/001-frontend-foundation/design/` como referencia visual. Reemplaza a `docs/Design_System_Tokens_CSS.md`. Cualquier color nuevo se añade como token con valor para los dos temas y su contraste calculado.
- **Consecuencias:**
    - `docs/Design_System_Tokens_CSS.md` recibe una nota que remite a esta decisión (D-071).
    - La apariencia por defecto sigue siendo la del sistema.

### D-091 · Traducción del frontend
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** D-085 deja a la spec 001 decidir cómo se traduce el frontend. Hay un solo idioma en el MVP.
- **Decisión:** el frontend traduce con un helper propio, `t()`, sobre `lang/es.json`, la misma fuente que `__()`. Las claves son el texto en inglés, los reemplazos siguen la sintaxis de Laravel y la firma es compatible con `trans()` de laravel-vue-i18n. No hay pluralización. Una clave sin traducir rompe el CI.
- **Consecuencias:**
    - No se añade ninguna librería de i18n (D-072). Si llega el multiidioma, migrar a laravel-vue-i18n es buscar y reemplazar.
    - La constitución, en §2 "Idioma", remite a esta decisión.

### D-092 · Textos de Laravel en español por copia única
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** los mensajes de validación, autenticación y correos de Laravel y Fortify suman cientos de líneas. `laravel-lang` los trae traducidos, pero `lang:update` sobrescribe las correcciones a mano y el paquete depende de dos paquetes abandonados.
- **Decisión:** `lang/es` se genera una vez con `laravel-lang/lang` y `laravel-lang/starter-kits`, que se desinstalan en el mismo commit. A partir de ahí los archivos se mantienen a mano. Un test de paridad avisa cuando el framework añade claves a `auth`, `pagination`, `passwords` o `validation`.
- **Consecuencias:**
    - No queda dependencia en `composer.json`.
    - `lang/` lleva una nota de procedencia con versiones y licencia MIT.

### D-093 · Formato regional es-DO
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** la moneda por defecto es DOP (D-084) y hacía falta fijar cómo se muestran dinero y fechas.
- **Decisión:** el dinero y las fechas se formatean con el locale `es-DO`. Los montos se pasan a `Intl` como string y con `currencyDisplay: 'symbol'`. Las fechas de movimientos son relativas hasta 6 días y absolutas desde 7.
- **Consecuencia:** ningún componente formatea dinero o fechas por su cuenta: usan los helpers de la spec 001.

### D-094 · Estrategia de tests de frontend y E2E
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** la constitución deja la estrategia de tests de frontend y E2E para la spec 001.
- **Decisión:** cada criterio se prueba en el nivel más barato: Vitest (incluido en vite-plus) para funciones puras, Pest feature para lo que es HTTP y `pestphp/pest-plugin-browser` con Playwright solo para lo que necesita layout o JavaScript. No hay tests de componentes Vue. En CI se instala solo el headless shell de Chromium.
- **Consecuencias:**
    - Dos dependencias de desarrollo nuevas: `pestphp/pest-plugin-browser` y `playwright`.
    - El CI tarda unos 30 s más por run (PR #17, una medición). Medido de nuevo en el PR #24 (3 runs contra la mediana de 5 de main): unos 16 s atribuibles al paso de Chromium; el resto queda dentro del ruido.
    - La constitución resume esta decisión en §5 "Frontend y E2E", que deja de remitir a la spec 001, y el punto se quita de su sección "Pendiente".
- **Nota (2026-12-18):** desde D-108 la suite de navegador solo corre en CI, y las tareas nuevas verifican el nivel «layout o JavaScript» con el checklist manual.

### D-095 · Accesibilidad WCAG 2.2 AA
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** los docs piden WCAG 2.1 AA, pero ninguna decisión lo fija ni dice cómo se verifica.
- **Decisión:** toda la UI cumple WCAG 2.2 AA. El contraste se calcula con números para los dos temas. Foco visible, movimiento reducido, foco no tapado (2.4.11) y tamaño de objetivos (2.5.8) se prueban en el navegador. axe complementa esos tests; no los sustituye.
- **Consecuencias:**
    - Cada token de color nuevo trae su contraste calculado.
    - La constitución la añade a §5 como criterio de calidad.
- **Nota (2026-12-18):** desde D-108, en las tareas nuevas foco visible, movimiento reducido, 2.4.11 y 2.5.8 se verifican con el checklist manual, no con tests de navegador. axe sigue siendo un complemento.

### D-096 · Entradas de navegación
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** el menú del starter kit enlaza a recursos externos, y las capturas de Figma muestran secciones que todavía no existen.
- **Decisión:** el menú solo enlaza a páginas que existen. La barra inferior móvil tiene como máximo 3 secciones más "Más". Cada spec que añade una sección declara si va en la barra o en "Más". Mover una sección de la barra a "Más" requiere aprobación del usuario.
- **Consecuencia:** al cerrar la spec 001 el menú solo tiene Inicio.

### D-097 · Playwright fijado en 1.61.1 por Smart App Control
- **Fecha:** 2026-11-10
- **Estado:** aprobada.
- **Contexto:** el equipo de desarrollo tiene Smart App Control activado. Bloquea el Chromium de Playwright 1.65.0 (revisión 1254) por falta de reputación: Code Integrity registra el bloqueo (eventos 3033 y 3077) y Node lo reporta como `spawn UNKNOWN`. El Chromium de Playwright 1.61.1 (revisión 1228) sí arranca. En el spike del PR #17 la 1.65 corrió en Windows; lo más probable es que Smart App Control estuviera entonces en modo evaluación. `pest-plugin-browser` exige como mínimo Playwright 1.59.1, y Smart App Control no admite excepciones por archivo.
- **Decisión:** `playwright` se fija a la versión exacta `1.61.1` en `package.json`, sin `^`, en local y en CI.
- **Consecuencias:**
    - Antes de subir Playwright se comprueba que el Chromium de la nueva versión arranca con Smart App Control activado (`specs/backlog.md`).
    - El CI instala el headless shell de esa misma versión.
    - Dependabot solo vigila las GitHub Actions, así que no propondrá subirla.
    - Smart App Control no se desactiva: en Windows 11 no se puede volver a activar sin reinstalar.

### D-098 · Tratamiento de usted en la interfaz
- **Fecha:** 2026-11-11
- **Estado:** aprobada.
- **Contexto:** la copia de laravel-lang (D-092) trata al usuario de usted; la guía de tono de `docs/Design_System_Tokens_CSS.md` usa tú. Ninguna decisión lo fijaba.
- **Decisión:** la interfaz trata al usuario de usted en pantallas, correos, validación y toasts. El pronombre se omite cuando el verbo basta («Ha abandonado el equipo», no «Usted ha abandonado el equipo»).
- **Consecuencias:**
    - La copia de laravel-lang se mantiene en usted; no hay commit de adaptación de tratamiento.
    - Todo texto nuevo (`TODO(i18n)`, claves de `t()`) se escribe en usted.
    - `docs/Design_System_Tokens_CSS.md` §6.7 recibe una nota que remite aquí (D-071).

### D-099 · Glosario de la interfaz
- **Fecha:** 2026-11-14
- **Estado:** aprobada.
- **Contexto:** los textos del backend mezclaban «team», «owner», «borrar» y «movimientos» con «equipo» y «propietario» de la copia de laravel-lang (D-092). Al traducir las pantallas (spec 001, tareas 2.5 a 2.7) hace falta un término único para cada concepto.
- **Decisión:** la interfaz usa estos términos:
    - team → «equipo»; owner → «propietario»;
    - delete → «eliminar» (nunca «borrar»); remove → «quitar» (sacar algo de donde está: un miembro de un equipo, una llave de acceso de una cuenta);
    - transactions → «transacciones» (nunca «movimientos»);
    - currency → «moneda»; initial balance → «saldo inicial»; visibility → «visibilidad» (spec 002);
    - passkey → «llave de acceso»; two-factor authentication → «autenticación de dos factores»; recovery code → «código de recuperación»;
    - Dashboard → «Inicio» (D-096); More → «Más» (D-096); Settings → «Ajustes»; Profile → «Perfil»; Security → «Seguridad»; Teams → «Equipos»; Appearance → «Apariencia»;
    - temas: «Claro», «Oscuro», «Sistema»;
    - roles: Owner → «Propietario», Admin → «Administrador», Member → «Miembro», Viewer → «Lector».
- **Consecuencias:**
    - Las claves de `lang/es.json` siguen en inglés (D-091); el glosario fija solo los valores en español.
    - `TeamRole::label()` devuelve el nombre del rol traducido con `__()`.
    - Un término nuevo, o un cambio de uno de estos, se añade a esta lista antes de usarlo.
    - La constitución, en §2 "Idioma", remite a esta decisión.

### D-100 · Cuándo se ejecutan los tests
- **Fecha:** 2026-11-14
- **Estado:** aprobada. Reemplaza a D-087.
- **Contexto:** `composer ci:check` corre en cada commit y tarda varios minutos con la suite Browser, que además se cuelga a veces en Windows (backlog). Con un commit por tarea, esperar la suite completa en cada uno frena el trabajo sin aportar más seguridad que ejecutarla antes de subir.
- **Decisión:**
    - Cada tarea se cierra con los tests de lo que toca en verde (los archivos de test afectados y las guardas relacionadas), ejecutados con el subagente `test-runner`.
    - Un hook de git `pre-push` ejecuta `composer ci:check` completo; si falla, el push no sale.
    - En Windows con PowerShell 7, el hook ejecuta `ci:check` a través de `scripts/run-tests.ps1`, con un límite de 300 s y cierre del árbol de procesos si se cuelga. En otros sistemas, o en Windows sin `pwsh`, lo ejecuta directamente y sin límite de tiempo, avisando por stderr. El script solo existe por el cuelgue de la suite Browser en Windows (backlog).
    - El CI del PR sigue siendo la última barrera: no se mergea sin CI en verde.
- **Consecuencias:**
    - La regla de `CLAUDE.md` y de la constitución que pedía `composer ci:check` antes de cada commit con código se sustituye por el `pre-push` (no había ningún hook de `pre-commit`: era una regla escrita).
    - D-087 pasa a "reemplazada": la excepción de los commits de solo documentación ya no hace falta, porque los commits no ejecutan `ci:check`.
    - Fuera de Windows, un cuelgue en el `pre-push` hay que cortarlo a mano (Ctrl+C), lo que aborta el push. Se acepta porque el cuelgue solo se ha visto en Windows.
    - `CLAUDE.md` describe este flujo en su sección Workflow.

### D-101 · Subagentes del flujo de trabajo
- **Fecha:** 2026-11-14
- **Estado:** aprobada.
- **Contexto:** cerrar cada tarea exige ejecutar sus tests y comprobar que el diff cumple el plan. Hacerlo en el contexto principal gasta contexto, y el agente que implementó acaba revisando su propio trabajo. D-100 saca la suite completa del commit y deja los tests afectados al cierre de cada tarea.
- **Decisión:** hay dos subagentes, versionados en `.claude/agents/`, y ninguno más:
    - `test-runner` (modelo `haiku`; herramientas `Bash` y `Read`): ejecuta los tests que se le indican, siempre a través de `scripts/run-tests.ps1`, y devuelve solo el comando, la duración, los pasados, fallidos y omitidos y, por cada fallo, `archivo:línea` y el mensaje. No edita archivos ni intenta arreglar fallos.
    - `reviewer` (modelo `opus`; herramientas `Read`, `Grep`, `Glob`, y `Bash` solo para `git diff`, `git log`, `git show` y `git grep`). Recibe la tarea, el plan aprobado, el rango de commits, el borrador del resumen de la tarea y las salidas de `test-runner` en rojo (antes del cambio) y en verde (después). Comprueba:
        - (a) que el diff cumple el plan y cada punto pedido, y que el borrador del resumen no omite ninguno;
        - (b) que cada decisión citada existe en `decisions.md` y dice lo que se afirma;
        - (c) que los tests nuevos estuvieron en rojo, con la salida en rojo de `test-runner` y no con lo que diga el resumen, y que los mutation checks se revirtieron (`git grep` de las sondas). Si la tarea no añade tests (docs, chores), (c) se marca "N/A: la tarea no añade tests";
        - (d) la constitución, D-098 y D-099;
        - (e) las afirmaciones del borrador del resumen sin evidencia, contrastando las de tests con las salidas en rojo y en verde;
        - (f) los cambios de comprobaciones en runtime por tipos estáticos.

      Devuelve hallazgos 🔴 bloquea, 🟡 ajustar y ✅ verificado, con `archivo:línea`. No edita ni propone código completo.
    - **Flujo de cada tarea:** `test-runner` en rojo (los tests nuevos, antes del cambio) → implementación → `test-runner` en verde (los tests afectados) → `reviewer` → se enseña el diff al usuario. En otros momentos, los subagentes solo se usan si el usuario lo pide.
    - **No se añaden subagentes con roles de desarrollo** (implementar, planificar, diseñar): el agente principal implementa y los subagentes solo verifican. Un rol nuevo, o cambiar las herramientas o el modelo de uno de estos, requiere una decisión nueva.
- **Consecuencias:**
    - El resumen de cada tarea incluye el resultado de `test-runner` y los hallazgos del `reviewer`. Un 🔴 se corrige antes de enseñar el diff; un 🟡 se enseña junto al diff.
    - **Riesgo aceptado:** el campo `tools` del frontmatter solo admite nombres de herramienta; la documentación de subagentes de Claude Code no admite patrones como `Bash(git diff:*)` (una entrada que no resuelve a una herramienta impide lanzar el subagente). La restricción de `Bash` del `reviewer` a comandos de lectura de git es solo una instrucción en `reviewer.md`. Si hiciera falta forzarla, el mecanismo documentado es un hook `PreToolUse` en el frontmatter del subagente; requeriría una decisión nueva.
    - `CLAUDE.md` describe el flujo en Workflow.

### D-102 · Entornos de la página de muestra
- **Fecha:** 2026-11-19
- **Estado:** aprobada.
- **Contexto:** R6 pedía que `/dev/showcase` existiera solo en `local`. Así, la ruta no se puede probar: en `testing` no existe, y el único test posible ("responde 404") pasa en verde antes de implementar nada.
- **Decisión:** la ruta se registra en `routes/web.php` solo si `app()->environment(['local', 'testing'])`. En `production` y en cualquier otro entorno no se registra y responde 404.
- **Consecuencias:**
    - Un test de feature comprueba que en `testing` renderiza la página, y otro, recargando `web.php` con el entorno en `production`, que la ruta no existe.
    - Wayfinder genera la ruta cuando corre en local (también en el build del CI, porque `.env.example` usa `APP_ENV=local`): `routes/dev/index.ts` y una entrada en `actions/Inertia/Controller.ts`, porque `Route::inertia` usa ese controlador. Ningún archivo del frontend la importa.
    - `pages/dev/Showcase.vue` entra en el bundle de producción como chunk inalcanzable.

### D-103 · Alcance visual de la página de muestra
- **Fecha:** 2026-11-19
- **Estado:** aprobada.
- **Contexto:** R6 pide comparar la página de muestra con las capturas de `specs/001-frontend-foundation/design/` en los dos temas y en móvil. Tres partes de esa comparación dependen de tareas posteriores: los colores por tipo de toast (7.1), la navegación móvil (6.4) y el foco visible (7.6). Adelantarlas obligaría a implementar dos veces los estilos de Sonner o a romper el orden de fases.
- **Decisión:** la 5.2 muestra la vista móvil y los estados de foco tal como están. Su aprobación visual excluye esas dos partes, que se comparan al cerrar 6.4 y 7.6. Los colores por tipo de toast salieron de la exclusión: se hicieron en la fase 5 (commit `feat(001): income color and toast colors by type (R4, R6)`), y la comparación visual de la fase 5 sí los incluye.
- **Consecuencias:**
    - El PR de la fase 5 lista las dos exclusiones en su paso manual.
    - A la 7.1 le queda solo mover el `<Toaster>` a la raíz. Al planearla se revisa si hace falta: tras la fase 6 solo quedará en un layout.

### D-104 · Sin toasts en las pantallas de autenticación
- **Fecha:** 2026-11-24
- **Estado:** aprobada.
- **Contexto:** R10 pedía un único `<Toaster>` en todos los layouts, incluidos los de autenticación, y un 419 que redirige atrás con un toast. En login y logout el feedback es el cambio de pantalla, y los mensajes de autenticación (estado de Fortify) ya se muestran en línea en la propia página. Tras la fase 6, el `<Toaster>` solo vive en `AppSidebarLayout`. D-103 dejó pendiente revisar la 7.1 al planearla.
- **Decisión:** las pantallas de autenticación no muestran toasts; sus mensajes van en línea, con el patrón `status` (hoy lo muestran Login, ForgotPassword y VerifyEmail; la 7.5 decide cómo cubrir las demás pantallas). El `<Toaster>` se queda en `AppSidebarLayout`. Un 419 muestra "sesión expirada" en línea si termina en una pantalla de autenticación, y como toast si termina en una pantalla de la app.
- **Consecuencias:**
    - R10 cambia: se quita "incluidos los de autenticación" y su test de navegador; la línea del 419 sigue esta decisión. También cambia la línea de alcance "Toasts en todos los layouts" (`spec.md`, alcance) y la tabla de verificación ("Toaster en autenticación").
    - La tarea 7.1 se marca como eliminada, sin renumerar la fase 7; la 7.5 incluye el caso del login.
    - Un layout futuro que necesite toasts los añade con esta decisión a la vista.
    - Constitución: sin cambios.

### D-105 · Un no-miembro recibe 404 en las rutas de team
- **Fecha:** 2026-11-24
- **Estado:** aprobada (2026-12-14).
- **Contexto:** al planear la 7.2 se caracterizó la respuesta a un team ajeno y a uno inexistente, con owner como actor. En `accounts.index` (parámetro `Team $current_team`) un slug ajeno da 403 y uno inexistente 404, así que se puede saber qué slugs existen. Los slugs salen del nombre del team y se pueden adivinar. En `dashboard`, sin ese parámetro, los dos dan 403. D-073 pide que la existencia de un recurso de otro team no se pueda confirmar.
- **Decisión:** en toda ruta con `{current_team}` o `{team}`, un usuario que no es miembro recibe la misma respuesta 404 que con un slug inexistente: mismo componente, mismas props y mismo texto. El 403 queda para un miembro cuyo rol no permite la acción.
- **Consecuencias:**
    - `EnsureTeamMembership` responde 404 a un no-miembro. Los tests que esperan 403 por no ser miembro pasan a esperar 404.
    - La 7.2 cambia su test del 403: lo provoca un rol sin permiso, y el test de identidad compara el 404 del team ajeno con el del slug inexistente.
    - Un miembro quitado de un team que abre un enlace viejo ve «Página no encontrada».
    - Constitución: la matriz de permisos y la regla de aislamiento entre teams citan D-105.

### D-106 · Rigor de pruebas por nivel de riesgo
- **Fecha:** 2026-12-14
- **Estado:** aprobada (2026-12-14).
- **Contexto:** Cada tarea lleva el mismo rigor de pruebas, sea dinero o el ajuste de una página: rojo guardado, mutation checks y tests de navegador. Eso alarga mucho una app que todavía no tiene usuarios. La constitución (§5) ya reserva los mutation checks para seguridad y dinero, pero el CLAUDE.md los exige también en las guardas de CI, y en la práctica se aplican a todo.
- **Decisión:** el plan de cada tarea declara su nivel y lo justifica en una línea. El nivel se aprueba junto con el plan.
    - Nivel 1, crítico: dinero y saldos, aislamiento entre teams, privacidad (cuentas privadas, viewBalance) y autorización por rol.
        - Tests primero, con el rojo guardado.
        - Las rutas de error comprueban saldos y filas.
        - Los tests cross-team usan owner o admin como actor.
        - Mutation check obligatorio.
    - Nivel 2, estándar: reglas de negocio no críticas, validación, respuestas HTTP, guardas de CI y accesibilidad.
        - Tests primero, con el rojo guardado.
        - Mutation check solo si un test nuevo pasa en verde desde el principio, porque ese test nunca ha demostrado que pueda fallar.
        - Tests de navegador solo para lo que necesita layout o JavaScript (D-094). _Nota (2026-12-18): desde D-108 las tareas no añaden tests de navegador; esos criterios van al checklist manual._
    - Nivel 3, bajo: textos, estilos, maquetación, la página de muestra y tareas de documentación o mantenimiento.
        - Sin tests nuevos.
        - Verificación manual descrita en el resumen.
        - Si el cambio toca un comportamiento que ya tiene tests, esos tests se corren en verde.
    - Para todos los niveles: el reviewer se ejecuta al cerrar la tarea (D-101), ci:check corre en el pre-push (D-100) y no se borra ningún test existente sin aprobación.
- **Consecuencias:**
    - Si hay duda sobre el nivel de una tarea, se elige el más alto de los dos.
    - En el nivel 3, la check (c) del reviewer queda «N/A: nivel 3».
    - Las tareas que quedan de la 001 serían de nivel 2: 7.3 (fallback del 500), 7.4 (503), 7.5 (419), 7.6 y 7.7 (accesibilidad).
    - Constitución §5:
        - «Tests primero» pasa a decir «según el nivel de la tarea (D-106)».
        - La línea de mutation checks cita D-106.
    - CLAUDE.md:
        - La viñeta «Tests first» del Workflow remite a D-106.
        - El párrafo de mutation checks de «Testing conventions» se reescribe según los niveles 1 y 2, y deja de exigirlos en todas las guardas de CI.

### D-107 · Aviso de sesión expirada en las pantallas de autenticación sin `status`
- **Fecha:** 2026-12-14
- **Estado:** aprobada (2026-12-14).
- **Contexto:** D-104 pide el aviso del 419 en línea en las pantallas de autenticación, pero hoy solo muestran `status` Login, ForgotPassword y VerifyEmail. La caracterización de la 7.5 muestra adónde termina un 419 en las demás. Register y ResetPassword siguen siendo válidas tras expirar la sesión (el token de reseteo vive en `password_reset_tokens` y caduca a los 60 minutos, no con la sesión). TwoFactorChallenge rebota al login si la sesión expiró, porque pierde `login.id`. ConfirmPassword rebota al login si la sesión expiró, y sigue siendo válida si solo caducó el token. Se valoraron tres opciones: `status` en las cuatro pantallas (A), siempre al login con `status` (B), que pierde el formulario de Register y el enlace de ResetPassword, y una mixta (C), que en la práctica acaba en A con reglas por pantalla.
- **Decisión:** opción A. Register, ResetPassword, ConfirmPassword y TwoFactorChallenge reciben `status` y lo muestran en línea, como Login. Las siete pantallas de autenticación muestran `status` con un componente compartido, `AuthStatus.vue`, en el color del token `text-muted` (`text-muted-foreground`), no en `text-green-600`.
- **Consecuencias:**
    - `FortifyServiceProvider` pasa `status` a las vistas de Register, ResetPassword, ConfirmPassword y TwoFactorChallenge.
    - `AuthStatus.vue` lo usan las siete pantallas: Login, ForgotPassword, VerifyEmail, Register, ResetPassword, ConfirmPassword y TwoFactorChallenge.
    - Todos los mensajes de `status` usan `text-muted`, incluidos los de éxito que hoy son verdes (por ejemplo, el enlace de restablecimiento enviado).
    - Tests feature del prop `status` en las cuatro pantallas nuevas.
    - Constitución: sin cambios.

### D-108 · Los tests de navegador no se ejecutan en local ni se exigen en las tareas
- **Fecha:** 2026-12-18
- **Estado:** aprobada (2026-12-18).
- **Contexto:** La suite de navegador (Pest + Playwright 1.61.1, D-094 y D-097) se cuelga en la PC de desarrollo al arrancar Playwright, antes de abrir Chromium (`specs/backlog.md`, «Tests de navegador en Windows»: cuelgues el 2026-11-23 y el 2026-12-14). El hook pre-push corre `composer ci:check`, así que el cuelgue bloquea los push. Smart App Control no se puede desactivar sin reinstalar Windows (D-097). En CI (Linux) nunca se ha visto. Quitar las dependencias obligaría a reinstalar y reconfigurar todo para volver a usarlas, por ejemplo desde una máquina Linux. Si los tests se conservaran sin ejecutarse en ningún sitio, se romperían sin que nadie lo notara.
- **Decisión:** se conservan `pestphp/pest-plugin-browser`, `playwright`, la suite `Browser` y `tests/Browser/`. La suite `Browser` solo se ejecuta en CI, en un paso propio. `composer ci:check` y el hook pre-push dejan de ejecutarla en local. Las tareas no añaden tests de navegador: lo que necesita layout o JavaScript (teclado, foco, movimiento reducido, tamaño de objetivos) se verifica con el checklist manual del resumen de la tarea, y en accesibilidad eso incluye recorrer la pantalla con teclado y pasar axe DevTools en los dos temas y en ancho móvil. Lo que se puede proteger sin navegador (Pest feature, Vitest) se protege así, según el nivel de la tarea (D-106). Si un test de navegador existente falla en CI, se arregla o se marca con `->skip('motivo')`, y el CI nunca se queda en rojo.
- **Consecuencias:**
    - D-094: el nivel «layout o JavaScript» se verifica a mano en las tareas nuevas. La herramienta se conserva y su suite corre en CI.
    - D-095: WCAG 2.2 AA se mantiene. Foco visible, movimiento reducido, 2.4.11 y 2.5.8 se verifican con checklist manual en las tareas nuevas. axe sigue siendo un complemento y no sustituye al recorrido con teclado.
    - D-097 sigue vigente.
    - `composer.json`: el script de tests excluye la suite `Browser`, y un script nuevo, `test:browser`, la ejecuta sola. El CI ejecuta `composer ci:check` y después `composer test:browser`.
    - Los tests de navegador que ya existen, incluido `tests/Browser/AccessibilityTest.php` de la 7.6, se conservan y corren en CI.
    - Para correr la suite en local de forma explícita (por ejemplo en Linux): `composer test:browser`.
    - Spec 001: R12 y R13 reciben una nota que remite a D-108 (D-071). Los criterios _(Navegador)_ que no tienen test todavía se verifican a mano.
    - Tareas 001: la 7.7 se replantea sin tests de navegador nuevos.
    - Backlog: la sección «Tests de navegador en Windows» deja de bloquear y remite a D-108. «Subir Playwright» sigue abierto.
    - Se revisa si cambia la máquina de desarrollo o si se resuelven los cuelgues en Windows.
    - Constitución §5:
        - «Frontend y E2E» cita D-108: los tests de navegador corren solo en CI y las tareas nuevas verifican layout y JavaScript con checklist.
        - «Accesibilidad» cita D-108: en las tareas nuevas, la verificación con teclado es manual.
    - CLAUDE.md:
        - El párrafo «Frontend tests» explica que la suite `Browser` solo corre en CI y con `composer test:browser`.
        - En la línea del checklist, «browser tests stay for what D-094 and D-095 require» pasa a «tasks add no browser tests (D-108); keyboard and accessibility checks go in the checklist».

---

## Pendientes

### P-001 · SQLSTATE de RESTRICT
- **Estado:** cerrada el 2026-11-03.
- **Pregunta original:** los docs dicen `23503` y en local se observó `23001`. Había que verificar de dónde sale el `23001` (¿un trigger o un `RAISE` propio en alguna migración?) y qué devuelve Postgres 16 en CI antes de escribir la traducción del error.
- **Resultado:** en PostgreSQL 18 (D-075), borrar una fila retenida por una FK `RESTRICT` devuelve `23001`, en local y en CI. Lo fija un test en `ConstraintViolationsTest`. No viene de código propio: las migraciones no tienen triggers, `RAISE` ni funciones.
- **Traducción:** no cambia. Ningún usuario puede provocar hoy este error y, si llega a la base, es un bug y debe dar 500. Si la action de borrado no lo rechaza antes (D-015), la traducción debe usar `23001`, no `23503`.
- **Sin verificar:** no se midió PostgreSQL 16, así que no se sabe si el `23001` viene del cambio de versión. Con D-075 ya no afecta a nada.
