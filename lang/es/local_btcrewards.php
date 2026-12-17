<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Cadenas en español para local_btcrewards.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Recompensas Bitcoin';

$string['btcrewards:view'] = 'Ver y cobrar recompensas Bitcoin';

$string['source_native'] = 'Nativo (integrado)';
$string['source_xp'] = 'Level Up XP';

$string['setting_points_source'] = 'Fuente de puntos';
$string['setting_points_source_desc'] = 'Backend utilizado para leer y escribir los puntos de los estudiantes.';
$string['setting_min_payout_usd'] = 'Cobro mínimo (USD)';
$string['setting_min_payout_usd_desc'] = 'Monto mínimo en USD que un estudiante debe acumular antes de poder cobrar. En decimales: 0.50 = USD 0,50, 1 = USD 1,00, 5 = USD 5,00. La red Lightning acepta cualquier monto por encima de este umbral.';
$string['setting_usd_per_point'] = 'USD por punto';
$string['setting_usd_per_point_desc'] = 'Valor en USD por punto (decimales). Ejemplos: 0.01 = USD 0,01 por punto, 0.10 = USD 0,10 por punto, 1 = USD 1,00 por punto. El monto en BTC se calcula al momento del cobro con el precio BTC/USD en vivo.';
$string['setting_max_attempts'] = 'Intentos máximos de pago';
$string['setting_max_attempts_desc'] = 'Número máximo de veces que el procesador de la cola reintentará un pago fallido.';
$string['setting_allowed_ln_domain'] = 'Dominio permitido para direcciones Lightning';
$string['setting_allowed_ln_domain_desc'] = 'Solo se pueden pagar direcciones Lightning de este dominio. Cualquier otro dominio se rechaza al momento de reclamar.';
$string['setting_payment_service_url'] = 'URL del servicio de pago';
$string['setting_payment_service_url_desc'] = 'URL base del microservicio interno de pagos Lightning.';
$string['setting_payment_service_secret'] = 'Secreto del servicio de pago';
$string['setting_payment_service_secret_desc'] = 'Secreto compartido enviado al servicio de pago mediante el encabezado X-Internal-Token.';
$string['setting_webhook_secret'] = 'Secreto del webhook';
$string['setting_webhook_secret_desc'] = 'Secreto compartido usado para verificar el encabezado X-Webhook-Signature (HMAC-SHA256) de las notificaciones de pago entrantes. Debe coincidir con WEBHOOK_SECRET del servicio de pago.';
$string['setting_webhook_url'] = 'URL del webhook';
$string['setting_webhook_url_desc'] = 'Configura MOODLE_WEBHOOK_URL del servicio de pago para que envíe (POST) los eventos finales de pago a: <code>{$a}</code>';
$string['setting_points_course_completed'] = 'Puntos por completar un curso';
$string['setting_points_course_completed_desc'] = 'Puntos otorgados al completar un curso. Se configura por curso en Curso → Más → Recompensas Bitcoin.';

$string['task_process_payout_queue'] = 'Procesar cola de pagos de recompensas Bitcoin';

$string['error_source_unavailable'] = 'La fuente de puntos "{$a}" no está disponible.';
$string['error_payment_http'] = 'Error HTTP del servicio de pago: {$a}';

$string['course_config_nav'] = 'Recompensas Bitcoin';
$string['course_config_title'] = 'Recompensas Bitcoin para este curso';
$string['course_config_enabled'] = 'Habilitar recompensas para este curso';
$string['course_config_enabled_help'] = 'Si está desmarcado, no se otorgan puntos por la actividad en este curso. Las recompensas requieren activación por curso.';
$string['course_config_override'] = 'Puntos otorgados';
$string['course_config_override_help'] = 'Cuántos puntos otorga este curso para el evento. Dejá vacío (o 0) para no dar puntos por este evento en este curso.';
$string['course_config_must_be_int'] = 'Debe ser un número entero no negativo o dejarse vacío.';
$string['course_config_quizzes_heading'] = 'Recompensas por cuestionario';
$string['course_config_quizzes_help'] = 'Puntos a otorgar cuando un usuario aprueba cada elemento calificado. Dejá vacío (o 0) para no otorgar puntos.';
$string['course_config_quizzes_empty'] = 'Este curso aún no tiene elementos calificables.';
$string['course_config_badges_heading'] = 'Recompensas por insignia';
$string['course_config_badges_help'] = 'Puntos a otorgar cuando un usuario obtiene cada insignia del curso. Dejá vacío (o 0) para no otorgar puntos. Las insignias del sitio no son elegibles.';
$string['course_config_badges_empty'] = 'Este curso aún no tiene insignias.';
$string['course_config_claim_mode'] = 'Modo de reclamo';
$string['course_config_claim_mode_help'] = 'Cómo se dispara el pago de los puntos ganados en este curso. La aprobación de un administrador es el modo más seguro: el estudiante envía la solicitud, pero un administrador debe aprobarla antes de que se realice el pago.';
$string['course_config_claim_mode_self'] = 'Autoservicio del estudiante (el reclamo se envía al servicio de pago de inmediato)';
$string['course_config_claim_mode_admin_approval'] = 'Requiere aprobación de admin (el reclamo queda en espera hasta que un admin lo apruebe)';

$string['admin_claim_title'] = 'Recompensas Bitcoin: pagos';
$string['admin_balance_heading'] = 'Saldo de la billetera';
$string['admin_balance_pending_send'] = 'Pendiente saliente';
$string['admin_balance_pending_receive'] = 'Pendiente entrante';
$string['admin_balance_unavailable'] = 'No se pudo obtener el saldo de la billetera: {$a}';
$string['admin_fund_amount_placeholder'] = 'Monto (sats)';
$string['admin_fund_generate'] = 'Generar invoice de fondeo';
$string['admin_fund_invoice_help'] = 'Pague este invoice Lightning desde una billetera externa para fondear la billetera de pagos. Expira en 1 hora.';
$string['error_balance_unavailable'] = 'Saldo del servicio de pagos no disponible: {$a}';
$string['error_deposit_unavailable'] = 'No se pudo crear el invoice de fondeo: {$a}';
$string['admin_claim_pending_heading'] = 'Esperando aprobación de admin';
$string['admin_claim_pending_empty'] = 'No hay reclamos pendientes.';
$string['admin_claim_initiate_heading'] = 'Iniciar pago para un usuario';
$string['admin_claim_initiate_empty'] = 'Ningún usuario tiene puntos sin reclamar por encima del umbral.';
$string['admin_claim_col_user'] = 'Usuario';
$string['admin_claim_col_amount'] = 'Monto';
$string['admin_claim_col_unclaimed'] = 'Sin reclamar';
$string['admin_claim_col_destination'] = 'Destino';
$string['admin_claim_col_when'] = 'Enviado';
$string['admin_claim_col_actions'] = 'Acciones';
$string['admin_claim_approve'] = 'Aprobar';
$string['admin_claim_reject'] = 'Rechazar';
$string['admin_claim_pay'] = 'Pagar';
$string['admin_claim_approved'] = 'Reclamo aprobado — el pago se enviará en el próximo cron.';
$string['admin_claim_rejected'] = 'Reclamo rechazado — los puntos volvieron al usuario.';
$string['admin_claim_submitted'] = 'Pago en cola.';
$string['admin_failed_heading'] = 'Pagos fallidos';
$string['admin_failed_empty'] = 'No hay pagos fallidos.';
$string['admin_failed_col_error'] = 'Error';
$string['admin_failed_release'] = 'Liberar puntos';
$string['admin_failed_release_confirm'] = '<p>Pago {$a->id}: {$a->sats} sats a {$a->destination}. Id del pago: {$a->txid}.</p><p><strong>Antes, revisá el monedero del servicio.</strong> Un pago marcado como fallido todavía puede completarse más tarde. Si liberás los puntos y eso ocurre, el usuario cobra dos veces.</p><p>Liberá los puntos solo si el monedero muestra que este pago no salió.</p>';
$string['admin_failed_released'] = 'Puntos liberados — el usuario puede reclamar de nuevo.';
$string['admin_failed_release_anyway'] = 'Liberar de todos modos';
$string['admin_failed_release_byhand'] = '<p class="alert alert-warning">El servicio de pagos no puede confirmar que este pago no salió: {$a}.</p>';
$string['admin_failed_release_ok'] = '<p>Pago {$a->id}: {$a->sats} sats a {$a->destination}.</p><p>El servicio de pagos confirma que este pago no salió y que ya no puede completarse.</p>';
$string['admin_recent_col_attempts'] = 'Intentos';
$string['admin_browse_heading'] = 'Todos los pagos';
$string['admin_browse_status'] = 'Estado';
$string['admin_browse_status_any'] = 'Cualquier estado';
$string['admin_browse_user'] = 'Usuario';
$string['admin_browse_user_placeholder'] = 'Nombre o email';
$string['admin_browse_dest'] = 'Destino o txid';
$string['admin_browse_dest_placeholder'] = 'lnbc…, bc1…, o txid completo';
$string['admin_browse_from'] = 'Desde';
$string['admin_browse_to'] = 'Hasta';
$string['admin_browse_apply'] = 'Aplicar filtros';
$string['admin_browse_clear'] = 'Limpiar';
$string['admin_browse_count'] = '{$a->count} pagos coinciden';
$string['admin_browse_empty'] = 'No hay pagos que coincidan con estos filtros.';
$string['approval_not_pending'] = 'Este reclamo no está en estado de aprobación pendiente.';
$string['payout_status_pending_approval'] = 'Esperando aprobación de admin';

$string['my_title'] = 'Mis recompensas Bitcoin';
$string['my_nav'] = 'Mis recompensas Bitcoin';
$string['my_total_points'] = 'Puntos totales obtenidos';
$string['my_unclaimed_points'] = 'Puntos sin reclamar';
$string['my_threshold'] = 'Umbral de cobro';
$string['my_usd_per_point'] = 'USD por punto';
$string['my_current_rate'] = 'BTC/USD';
$string['my_claim_value'] = 'Podés cobrar';
$string['my_claim_value_sats'] = '{$a} sats';
$string['my_rate_unavailable'] = 'No se pudo obtener el precio BTC/USD — los cobros están en pausa. Detalle: {$a}';
$string['error_rate_unavailable'] = 'Precio BTC/USD no disponible: {$a}';
$string['my_below_threshold'] = 'Sigue aprendiendo — necesitas al menos USD {$a} en recompensas sin reclamar para cobrar.';
$string['claim_invalid_ln_address'] = 'Solo se aceptan direcciones Lightning del dominio <strong>{$a}</strong> (por ejemplo, <code>vos@{$a}</code>).';
$string['my_payout_amount_label'] = 'Vas a recibir';
$string['my_address_label'] = '¿A dónde lo enviamos?';
$string['my_address_placeholder'] = 'vos@{$a}';
$string['my_address_help'] = 'Ingresa tu Lightning address en el dominio <code>{$a}</code> (por ejemplo, <code>vos@{$a}</code>).';
$string['my_address_get_one'] = '¿Aún no tienes una? Crea tu Lightning address en <a href="https://wallet.ismos.xyz/" target="_blank" rel="noopener">wallet.ismos.xyz</a>.';
$string['my_save_address'] = 'Guardar para la próxima vez';
$string['profile_field_lnaddress'] = 'Dirección Lightning';
$string['profile_field_lnaddress_desc'] = 'Tu dirección Lightning para recibir pagos de recompensas en Bitcoin.';
$string['my_ofac_label'] = 'No estoy en una jurisdicción sancionada por OFAC';
$string['my_ofac_list'] = 'Actualmente: Cuba, Irán, Corea del Norte, Siria y las regiones de Crimea, Donetsk y Lugansk de Ucrania.';
$string['my_ofac_required'] = 'Debes confirmar que no estás en una jurisdicción sancionada por OFAC antes de reclamar.';
$string['my_claim_button'] = 'Reclamar recompensas';
$string['my_history_heading'] = 'Historial de puntos';
$string['my_queue_heading'] = 'Pagos';
$string['my_col_when'] = 'Cuándo';
$string['my_col_event'] = 'Evento';
$string['my_col_points'] = 'Puntos';
$string['my_col_sats'] = 'Sats';
$string['my_col_status'] = 'Estado';
$string['my_col_destination'] = 'Destino';
$string['my_col_dest_type'] = 'Tipo';
$string['my_col_txid'] = 'Transacción';

$string['dest_type_ln_address'] = 'Dirección Lightning';

$string['payout_status_pending'] = 'Pendiente';
$string['payout_status_accepted'] = 'Aceptado';
$string['payout_status_processing'] = 'Procesando';
$string['payout_status_paid'] = 'Pagado';
$string['payout_status_failed'] = 'Fallido';
$string['my_progress_label'] = '{$a->current} / {$a->threshold} hacia el próximo cobro';
$string['my_courses_heading'] = 'Puntos por curso';
$string['my_course_unknown'] = 'Otro';
$string['my_empty_history'] = 'Aún no has obtenido puntos.';

$string['component_course'] = 'Curso completado';
$string['component_grade_items'] = 'Cuestionario aprobado';
$string['component_badge'] = 'Insignia obtenida';
$string['component_legacy'] = 'Legado';
$string['component_manual'] = 'Asignación manual';
$string['my_requeued_note'] = 'Los puntos de este intento volvieron a tu saldo.';
$string['my_failed_admin_contact'] = 'Este pago falló. Contacta al administrador del sitio para liberar los puntos y poder reclamarlos de nuevo.';
$string['payout_status_requeued'] = 'Puntos devueltos';
$string['requeue_not_failed'] = 'Solo los cobros fallidos se pueden liberar.';
$string['requeue_check_unavailable'] = 'No se pudo consultar al servicio de pagos si estos puntos se pueden liberar ({$a}). Probá de nuevo más tarde.';
$string['requeue_refused'] = 'El servicio de pagos no permite liberar estos puntos: {$a}';
$string['requeue_wait'] = 'Este pago todavía puede completarse hasta el {$a}. Volvé a intentarlo después.';
$string['claim_concurrent'] = 'Ya hay otro cobro en curso para estos puntos. Recargá la página y probá de nuevo.';
$string['my_col_claimed'] = 'Estado';
$string['my_status_claimed'] = 'Reclamado';
$string['my_status_unclaimed'] = 'Sin reclamar';
$string['my_payout_rewards'] = 'Recompensas incluidas en este pago';
$string['my_empty_queue'] = 'Aún no hay pagos.';
$string['my_claimed_ok'] = 'Pago en cola. Se procesará en la próxima ejecución del cron.';

$string['claim_misconfigured'] = 'Las recompensas no están completamente configuradas. Contacta al administrador del sitio.';
$string['claim_below_threshold'] = 'Aún no tienes suficientes puntos sin reclamar para cobrar.';
$string['claim_no_destination'] = 'Por favor ingresa una dirección Bitcoin.';

$string['privacy:metadata:points_table'] = 'Las recompensas obtenidas por un usuario.';
$string['privacy:metadata:payouts_table'] = 'Los cobros solicitados por el usuario y su historial de pagos.';
$string['privacy:metadata:items_table'] = 'La relación entre cada cobro y las recompensas que consume.';
$string['privacy:metadata:userid'] = 'El usuario que obtuvo la recompensa o solicitó el cobro.';
$string['privacy:metadata:courseid'] = 'El curso en el que se obtuvo la recompensa.';
$string['privacy:metadata:points'] = 'La cantidad de puntos de recompensa obtenidos.';
$string['privacy:metadata:component'] = 'El tipo de actividad que otorgó la recompensa.';
$string['privacy:metadata:itemid'] = 'La actividad o el elemento que otorgó la recompensa.';
$string['privacy:metadata:timecreated'] = 'Cuándo se creó el registro.';
$string['privacy:metadata:timemodified'] = 'Cuándo se actualizó el cobro por última vez.';
$string['privacy:metadata:usd_cents'] = 'El valor del cobro en centavos de dólar.';
$string['privacy:metadata:btc_usd_rate'] = 'El tipo de cambio aplicado al cobro.';
$string['privacy:metadata:sats'] = 'El monto del pago en satoshis.';
$string['privacy:metadata:destination'] = 'La dirección, factura u oferta de pago del usuario.';
$string['privacy:metadata:dest_type'] = 'El tipo de destino del pago.';
$string['privacy:metadata:status'] = 'El estado de procesamiento del cobro.';
$string['privacy:metadata:txid'] = 'La referencia de la transacción del pago.';
$string['privacy:metadata:preimage'] = 'La prueba de liquidación del pago Lightning.';
$string['privacy:metadata:attempts'] = 'La cantidad de intentos de pago.';
$string['privacy:metadata:last_error'] = 'El último error de pago.';
$string['privacy:metadata:payoutid'] = 'El cobro asociado a las recompensas obtenidas.';
$string['privacy:metadata:pointsid'] = 'La recompensa obtenida incluida en un cobro.';
$string['privacy:metadata:payment_service'] = 'Los montos y destinos de pago se envían al servicio de pago configurado, que guarda un registro de cada cobro.';
$string['privacy:metadata:profilefield'] = 'La dirección Lightning guardada se almacena en un campo de perfil personalizado y se exporta y elimina junto con los demás campos de perfil del usuario.';
