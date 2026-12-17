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
 * English strings for local_btcrewards.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Bitcoin Rewards';

$string['btcrewards:view'] = 'See and claim Bitcoin rewards';

$string['privacy:metadata:points_table'] = 'The rewards earned by a user.';
$string['privacy:metadata:payouts_table'] = 'The user\'s requested payouts and payment history.';
$string['privacy:metadata:items_table'] = 'Associations between payouts and the rewards they consume.';
$string['privacy:metadata:userid'] = 'The user who earned the reward or requested the payout.';
$string['privacy:metadata:courseid'] = 'The course in which the reward was earned.';
$string['privacy:metadata:points'] = 'The number of reward points earned.';
$string['privacy:metadata:component'] = 'The type of activity that earned the reward.';
$string['privacy:metadata:itemid'] = 'The activity or item that earned the reward.';
$string['privacy:metadata:timecreated'] = 'When the record was created.';
$string['privacy:metadata:timemodified'] = 'When the payout was last updated.';
$string['privacy:metadata:usd_cents'] = 'The payout value in US cents.';
$string['privacy:metadata:btc_usd_rate'] = 'The exchange rate applied to the payout.';
$string['privacy:metadata:sats'] = 'The payment amount in satoshis.';
$string['privacy:metadata:destination'] = 'The user\'s payment address, invoice, or offer.';
$string['privacy:metadata:dest_type'] = 'The type of payment destination.';
$string['privacy:metadata:status'] = 'The payout processing status.';
$string['privacy:metadata:txid'] = 'The payment transaction reference.';
$string['privacy:metadata:preimage'] = 'The Lightning payment settlement proof.';
$string['privacy:metadata:attempts'] = 'The number of payment attempts.';
$string['privacy:metadata:last_error'] = 'The most recent payment error.';
$string['privacy:metadata:payoutid'] = 'The payout associated with earned rewards.';
$string['privacy:metadata:pointsid'] = 'The earned reward included in a payout.';
$string['privacy:metadata:payment_service'] = 'Payment amounts and destinations are sent to the configured payment service, which keeps a record of each payout.';
$string['privacy:metadata:profilefield'] = 'A saved Lightning address is stored in a custom profile field, exported and deleted with the user\'s other profile fields.';

$string['source_native'] = 'Native (built-in)';
$string['source_xp'] = 'Level Up XP';

$string['setting_points_source'] = 'Points source';
$string['setting_points_source_desc'] = 'Backend used to read and write student points.';
$string['setting_min_payout_usd'] = 'Minimum payout (USD)';
$string['setting_min_payout_usd_desc'] = 'Smallest amount, in USD, a student must accumulate before they can claim. Decimal dollars: 0.50 = $0.50, 1 = $1.00, 5 = $5.00. The Lightning rail accepts any amount above this.';
$string['setting_usd_per_point'] = 'USD per point';
$string['setting_usd_per_point_desc'] = 'USD value of each point (decimal dollars). Examples: 0.01 = $0.01 per point, 0.10 = $0.10 per point, 1 = $1.00 per point. BTC is computed from this at claim time using the live BTC/USD rate.';
$string['setting_max_attempts'] = 'Max payment attempts';
$string['setting_max_attempts_desc'] = 'Maximum number of times the payout queue worker will retry a failed payment.';
$string['setting_allowed_ln_domain'] = 'Allowed Lightning address domain';
$string['setting_allowed_ln_domain_desc'] = 'Only Lightning addresses on this domain can be paid out. Students entering a destination on any other domain are rejected at claim time.';
$string['setting_payment_service_url'] = 'Payment service URL';
$string['setting_payment_service_url_desc'] = 'Base URL of the internal Lightning payment microservice.';
$string['setting_payment_service_secret'] = 'Payment service secret';
$string['setting_payment_service_secret_desc'] = 'Shared secret sent to the payment service via the X-Internal-Token header.';
$string['setting_webhook_secret'] = 'Webhook secret';
$string['setting_webhook_secret_desc'] = 'Shared secret used to verify the X-Webhook-Signature (HMAC-SHA256) header on inbound payout notifications. Must match WEBHOOK_SECRET on the payment service.';
$string['setting_webhook_url'] = 'Webhook URL';
$string['setting_webhook_url_desc'] = 'Configure the payment service\'s MOODLE_WEBHOOK_URL to POST terminal payout events to: <code>{$a}</code>';
$string['setting_points_course_completed'] = 'Points for course completion';
$string['setting_points_course_completed_desc'] = 'Points awarded when a user completes the course. Set per course on Course → More → Bitcoin rewards.';

$string['task_process_payout_queue'] = 'Process Bitcoin rewards payout queue';

$string['error_source_unavailable'] = 'Points source "{$a}" is not available.';
$string['error_payment_http'] = 'Payment service HTTP error: {$a}';

$string['course_config_nav'] = 'Bitcoin rewards';
$string['course_config_title'] = 'Bitcoin rewards for this course';
$string['course_config_enabled'] = 'Enable rewards for this course';
$string['course_config_enabled_help'] = 'When unchecked, no points are awarded for activity in this course. Rewards are opt-in per course.';
$string['course_config_override'] = 'Points awarded';
$string['course_config_override_help'] = 'How many points this course awards for the event. Leave empty (or 0) to award nothing for this event in this course.';
$string['course_config_must_be_int'] = 'Must be a non-negative integer or left empty.';
$string['course_config_quizzes_heading'] = 'Per-quiz rewards';
$string['course_config_quizzes_help'] = 'Points to award when a user passes each graded item. Leave empty (or 0) for no reward.';
$string['course_config_quizzes_empty'] = 'No graded items in this course yet.';
$string['course_config_badges_heading'] = 'Per-badge rewards';
$string['course_config_badges_help'] = 'Points to award when a user earns each course badge. Leave empty (or 0) for no reward. Site-wide badges are not eligible.';
$string['course_config_badges_empty'] = 'No course badges defined yet.';
$string['course_config_claim_mode'] = 'Claim mode';
$string['course_config_claim_mode_help'] = 'How payouts are triggered for points earned in this course. Admin approval is the safer default — students submit but an administrator must approve before the payment is sent.';
$string['course_config_claim_mode_self'] = 'Student self-service (claim is sent to the payment service immediately)';
$string['course_config_claim_mode_admin_approval'] = 'Admin approval required (claim waits until an administrator approves)';

$string['admin_claim_title'] = 'Bitcoin Rewards: payouts';
$string['admin_balance_heading'] = 'Wallet balance';
$string['admin_balance_pending_send'] = 'Pending outgoing';
$string['admin_balance_pending_receive'] = 'Pending incoming';
$string['admin_balance_unavailable'] = 'Could not fetch wallet balance: {$a}';
$string['admin_fund_amount_placeholder'] = 'Amount (sats)';
$string['admin_fund_generate'] = 'Generate funding invoice';
$string['admin_fund_invoice_help'] = 'Pay this Lightning invoice from an external wallet to fund the payout wallet. It expires in 1 hour.';
$string['error_balance_unavailable'] = 'Payment service balance unavailable: {$a}';
$string['error_deposit_unavailable'] = 'Could not create funding invoice: {$a}';
$string['admin_claim_pending_heading'] = 'Awaiting admin approval';
$string['admin_claim_pending_empty'] = 'No pending claims.';
$string['admin_claim_initiate_heading'] = 'Trigger payout for a user';
$string['admin_claim_initiate_empty'] = 'No users currently have unclaimed points above the threshold.';
$string['admin_claim_col_user'] = 'User';
$string['admin_claim_col_amount'] = 'Amount';
$string['admin_claim_col_unclaimed'] = 'Unclaimed';
$string['admin_claim_col_destination'] = 'Destination';
$string['admin_claim_col_when'] = 'Submitted';
$string['admin_claim_col_actions'] = 'Actions';
$string['admin_claim_approve'] = 'Approve';
$string['admin_claim_reject'] = 'Reject';
$string['admin_claim_pay'] = 'Pay out';
$string['admin_claim_approved'] = 'Claim approved — the payment will be sent on the next cron tick.';
$string['admin_claim_rejected'] = 'Claim rejected — the points were returned to the user.';
$string['admin_claim_submitted'] = 'Payment queued.';
$string['admin_failed_heading'] = 'Failed payouts';
$string['admin_failed_empty'] = 'No failed payouts.';
$string['admin_failed_col_error'] = 'Error';
$string['admin_failed_release'] = 'Release points';
$string['admin_failed_release_confirm'] = '<p>Payout {$a->id}: {$a->sats} sats to {$a->destination}. Payment id: {$a->txid}.</p><p><strong>Check the service wallet first.</strong> A payment reported as failed can still go through later. If you release the points and that happens, the user is paid twice.</p><p>Release the points only if the wallet shows this payment did not go out.</p>';
$string['admin_failed_released'] = 'Points released — the user can claim again.';
$string['admin_failed_release_anyway'] = 'Release anyway';
$string['admin_failed_release_byhand'] = '<p class="alert alert-warning">The payment service cannot confirm this payment did not go out: {$a}.</p>';
$string['admin_failed_release_ok'] = '<p>Payout {$a->id}: {$a->sats} sats to {$a->destination}.</p><p>The payment service confirms this payment did not go out and can no longer go through.</p>';
$string['admin_recent_col_attempts'] = 'Attempts';
$string['admin_browse_heading'] = 'All payouts';
$string['admin_browse_status'] = 'Status';
$string['admin_browse_status_any'] = 'Any status';
$string['admin_browse_user'] = 'User';
$string['admin_browse_user_placeholder'] = 'Name or email';
$string['admin_browse_dest'] = 'Destination or txid';
$string['admin_browse_dest_placeholder'] = 'lnbc…, bc1…, or full txid';
$string['admin_browse_from'] = 'From';
$string['admin_browse_to'] = 'To';
$string['admin_browse_apply'] = 'Apply filters';
$string['admin_browse_clear'] = 'Clear';
$string['admin_browse_count'] = '{$a->count} matching payouts';
$string['admin_browse_empty'] = 'No payouts match these filters.';
$string['approval_not_pending'] = 'This claim is not in pending-approval state.';
$string['payout_status_pending_approval'] = 'Awaiting admin approval';

$string['my_title'] = 'My Bitcoin rewards';
$string['my_nav'] = 'My Bitcoin rewards';
$string['my_total_points'] = 'Total points earned';
$string['my_unclaimed_points'] = 'Unclaimed points';
$string['my_threshold'] = 'Claim threshold';
$string['my_usd_per_point'] = 'USD per point';
$string['my_current_rate'] = 'BTC/USD';
$string['my_claim_value'] = 'You can claim';
$string['my_claim_value_sats'] = '{$a} sats';
$string['my_rate_unavailable'] = 'Cannot fetch the BTC/USD rate right now — claims are paused. Details: {$a}';
$string['error_rate_unavailable'] = 'BTC/USD rate unavailable: {$a}';
$string['my_below_threshold'] = 'Keep learning — you need at least ${$a} of unclaimed rewards to claim.';
$string['claim_invalid_ln_address'] = 'Only Lightning addresses on the <strong>{$a}</strong> domain are supported (e.g. <code>you@{$a}</code>).';
$string['my_payout_amount_label'] = 'You will receive';
$string['my_address_label'] = 'Where should we send it?';
$string['my_address_placeholder'] = 'you@{$a}';
$string['my_address_help'] = 'Enter your Lightning address on the <code>{$a}</code> domain (e.g. <code>you@{$a}</code>).';
$string['my_address_get_one'] = 'Don\'t have one yet? Create your Lightning address at <a href="https://wallet.ismos.xyz/" target="_blank" rel="noopener">wallet.ismos.xyz</a>.';
$string['my_save_address'] = 'Save for next time';
$string['profile_field_lnaddress'] = 'Lightning Address';
$string['profile_field_lnaddress_desc'] = 'Your Lightning address for receiving Bitcoin reward payouts.';
$string['my_ofac_label'] = 'I\'m not in an OFAC-sanctioned jurisdiction';
$string['my_ofac_list'] = 'Currently: Cuba, Iran, North Korea, Syria, and the Crimea, Donetsk, and Luhansk regions of Ukraine.';
$string['my_ofac_required'] = 'You must confirm you are not located in an OFAC-sanctioned jurisdiction before claiming.';
$string['my_claim_button'] = 'Claim rewards';
$string['my_history_heading'] = 'Points history';
$string['my_queue_heading'] = 'Payouts';
$string['my_col_when'] = 'When';
$string['my_col_event'] = 'Event';
$string['my_col_points'] = 'Points';
$string['my_col_sats'] = 'Sats';
$string['my_col_status'] = 'Status';
$string['my_col_destination'] = 'Destination';
$string['my_col_dest_type'] = 'Type';
$string['my_col_txid'] = 'Transaction';

$string['dest_type_ln_address'] = 'Lightning address';

$string['payout_status_pending'] = 'Pending';
$string['payout_status_accepted'] = 'Accepted';
$string['payout_status_processing'] = 'Processing';
$string['payout_status_paid'] = 'Paid';
$string['payout_status_failed'] = 'Failed';
$string['my_progress_label'] = '{$a->current} / {$a->threshold} toward next claim';
$string['my_courses_heading'] = 'Points by course';
$string['my_course_unknown'] = 'Other';
$string['my_empty_history'] = 'No points earned yet.';

$string['component_course'] = 'Course completed';
$string['component_grade_items'] = 'Quiz passed';
$string['component_badge'] = 'Badge awarded';
$string['component_legacy'] = 'Legacy';
$string['component_manual'] = 'Manual award';
$string['my_requeued_note'] = 'Points from this attempt were returned to your balance.';
$string['my_failed_admin_contact'] = 'This payout failed. Contact the site administrator to release the points so you can claim again.';
$string['payout_status_requeued'] = 'Points returned';
$string['requeue_not_failed'] = 'Only failed payouts can be released.';
$string['requeue_check_unavailable'] = 'Could not ask the payment service whether these points can be released ({$a}). Try again later.';
$string['requeue_refused'] = 'The payment service does not allow releasing these points: {$a}';
$string['requeue_wait'] = 'This payment can still go through until {$a}. Try again after that.';
$string['claim_concurrent'] = 'Another claim for these points is already in progress. Refresh the page and try again.';
$string['my_col_claimed'] = 'Status';
$string['my_status_claimed'] = 'Claimed';
$string['my_status_unclaimed'] = 'Unclaimed';
$string['my_payout_rewards'] = 'Rewards included in this payout';
$string['my_empty_queue'] = 'No payouts yet.';
$string['my_claimed_ok'] = 'Payout queued. It will be processed on the next cron run.';

$string['claim_misconfigured'] = 'Rewards are not fully configured. Contact your site admin.';
$string['claim_below_threshold'] = 'You do not have enough unclaimed points to claim yet.';
$string['claim_no_destination'] = 'Please enter a Bitcoin address.';
