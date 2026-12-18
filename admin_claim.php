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
 * Admin payout management: approve/reject pending student claims and
 * initiate payouts on behalf of any user.
 *
 * @package    local_btcrewards
 * @copyright  2026 local_btcrewards contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login();
if (!is_siteadmin()) {
    throw new moodle_exception('accessdenied', 'admin');
}

$pageurl = new moodle_url('/local/btcrewards/admin_claim.php');
$PAGE->set_url($pageurl);
$PAGE->set_context(\context_system::instance());
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('admin_claim_title', 'local_btcrewards'));
$PAGE->set_heading(get_string('admin_claim_title', 'local_btcrewards'));

// Render a single-button POST form for an approve/reject action.
$buttonform = function (
    moodle_url $url,
    string $action,
    int $payoutid,
    string $label,
    string $btnclass,
    string $extraformclass = ''
): string {
    $form  = html_writer::start_tag('form', ['method' => 'post', 'action' => $url,
        'class' => 'd-inline ' . $extraformclass]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'payoutid', 'value' => $payoutid]);
    $form .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-sm ' . $btnclass]);
    $form .= html_writer::end_tag('form');
    return $form;
};

// Render the destination input + Pay button form for an admin-initiated claim.
$payform = function (moodle_url $url, int $userid): string {
    $form  = html_writer::start_tag('form', ['method' => 'post', 'action' => $url, 'class' => 'd-flex gap-2']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'claim']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
    $form .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'destination',
        'class'       => 'form-control form-control-sm',
        'placeholder' => get_string(
            'my_address_placeholder',
            'local_btcrewards',
            (string) get_config('local_btcrewards', 'allowed_ln_domain')
        ),
        'required'    => 'required']);
    $form .= html_writer::tag(
        'button',
        get_string('admin_claim_pay', 'local_btcrewards'),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']
    );
    $form .= html_writer::end_tag('form');
    return $form;
};

$usercell = function (\stdClass $row): string {
    return fullname($row) . ' <small class="text-muted">' . s($row->email) . '</small>';
};

// Handle POST actions before rendering.
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $engine = new \local_btcrewards\payout_engine();
    if ($action === 'approve') {
        $payoutid = required_param('payoutid', PARAM_INT);
        $engine->approve_pending($payoutid);
        redirect(
            $pageurl,
            get_string('admin_claim_approved', 'local_btcrewards'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if ($action === 'reject') {
        $payoutid = required_param('payoutid', PARAM_INT);
        $engine->reject_pending($payoutid);
        redirect(
            $pageurl,
            get_string('admin_claim_rejected', 'local_btcrewards'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }
    if ($action === 'release') {
        $payoutid = required_param('payoutid', PARAM_INT);
        try {
            $engine->requeue_failed($payoutid, optional_param('byhand', false, PARAM_BOOL));
            redirect(
                $pageurl,
                get_string('admin_failed_released', 'local_btcrewards'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } catch (\moodle_exception $e) {
            redirect(
                $pageurl,
                $e->getMessage(),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
    }
    if ($action === 'fund') {
        $fundsats = required_param('fundsats', PARAM_INT);
        try {
            $SESSION->local_btcrewards_fundinvoice =
                (new \local_btcrewards\payment_client())->create_deposit_invoice($fundsats);
            redirect($pageurl);
        } catch (\moodle_exception $e) {
            redirect($pageurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
    }
    if ($action === 'claim') {
        $targetuserid = required_param('userid', PARAM_INT);
        $destination  = required_param('destination', PARAM_RAW_TRIMMED);
        try {
            $engine->claim($targetuserid, $destination, true);
            redirect(
                $pageurl,
                get_string('admin_claim_submitted', 'local_btcrewards'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } catch (\moodle_exception $e) {
            redirect(
                $pageurl,
                $e->getMessage(),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
    }
}

// Releasing the points of a failed payout: ask the payment service first.
if ($action === 'confirmrelease' && confirm_sesskey()) {
    $row = $DB->get_record(
        'local_btcrewards_payout_queue',
        ['id' => required_param('payoutid', PARAM_INT)],
        '*',
        MUST_EXIST
    );
    $back = new single_button($pageurl, get_string('back'), 'get');
    $details = (object) [
        'id'          => (int) $row->id,
        'sats'        => number_format((int) $row->sats),
        'destination' => s($row->destination),
        'txid'        => s((string) ($row->txid ?? '')) ?: '—',
    ];
    $release = function (bool $byhand, string $label) use ($pageurl, $row): single_button {
        return new single_button(new moodle_url(
            $pageurl,
            ['action' => 'release', 'payoutid' => $row->id, 'byhand' => (int) $byhand]
        ), $label);
    };
    echo $OUTPUT->header();
    try {
        if ($row->status !== \local_btcrewards\payout_status::FAILED) {
            throw new moodle_exception('requeue_not_failed', 'local_btcrewards');
        }
        $check = (new \local_btcrewards\payment_client())->release_check((int) $row->id);
        if ($check['releasable']) {
            echo $OUTPUT->confirm(
                get_string('admin_failed_release_ok', 'local_btcrewards', $details),
                $release(false, get_string('admin_failed_release', 'local_btcrewards')),
                $pageurl
            );
        } else if ($check['releasable_at'] !== null) {
            echo $OUTPUT->notification(get_string(
                'requeue_wait',
                'local_btcrewards',
                userdate($check['releasable_at'])
            ), \core\output\notification::NOTIFY_INFO);
            echo $OUTPUT->render($back);
        } else if ($check['check_by_hand']) {
            echo $OUTPUT->confirm(
                get_string('admin_failed_release_byhand', 'local_btcrewards', s($check['reason'])) .
                    get_string('admin_failed_release_confirm', 'local_btcrewards', $details),
                $release(true, get_string('admin_failed_release_anyway', 'local_btcrewards')),
                $pageurl
            );
        } else {
            echo $OUTPUT->notification(
                get_string('requeue_refused', 'local_btcrewards', s($check['reason'])),
                \core\output\notification::NOTIFY_WARNING
            );
            echo $OUTPUT->render($back);
        }
    } catch (\moodle_exception $e) {
        echo $OUTPUT->notification($e->getMessage(), \core\output\notification::NOTIFY_ERROR);
        echo $OUTPUT->render($back);
    }
    echo $OUTPUT->footer();
    exit;
}

$fundinvoice = $SESSION->local_btcrewards_fundinvoice ?? null;
unset($SESSION->local_btcrewards_fundinvoice);

echo $OUTPUT->header();

// Wallet balance card.
$client = new \local_btcrewards\payment_client();
try {
    $wallet = $client->fetch_balance();
    $usdline = '';
    try {
        $rate = $client->fetch_rate();
        $usd = $wallet['balance_sat'] * $rate / 100000000 / 100;
        $usdline = '≈ $' . number_format($usd, 2);
        // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
    } catch (\moodle_exception $e) {
        // Rate optional — show sats only.
    }
    echo html_writer::start_div('card mb-4');
    echo html_writer::start_div('card-body');
    echo html_writer::tag(
        'h5',
        get_string('admin_balance_heading', 'local_btcrewards'),
        ['class' => 'card-title text-muted small text-uppercase']
    );
    echo html_writer::start_div('row');
    $col1  = html_writer::tag(
        'div',
        number_format($wallet['balance_sat']) . ' sats',
        ['class' => 'h3 mb-0']
    );
    if ($usdline !== '') {
        $col1 .= html_writer::tag('div', $usdline, ['class' => 'text-muted small']);
    }
    echo html_writer::tag('div', $col1, ['class' => 'col-md-4']);
    echo html_writer::tag(
        'div',
        html_writer::tag(
            'div',
            get_string('admin_balance_pending_send', 'local_btcrewards'),
            ['class' => 'small text-muted']
        ) .
        html_writer::tag('div', number_format($wallet['pending_send_sat']) . ' sats'),
        ['class' => 'col-md-4']
    );
    echo html_writer::tag(
        'div',
        html_writer::tag(
            'div',
            get_string('admin_balance_pending_receive', 'local_btcrewards'),
            ['class' => 'small text-muted']
        ) .
        html_writer::tag('div', number_format($wallet['pending_receive_sat']) . ' sats'),
        ['class' => 'col-md-4']
    );
    echo html_writer::end_div();

    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl,
        'class' => 'd-flex gap-2 mt-3', 'style' => 'max-width: 30rem;']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'fund']);
    echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'fundsats',
        'class'       => 'form-control form-control-sm',
        'min'         => 1,
        'placeholder' => get_string('admin_fund_amount_placeholder', 'local_btcrewards'),
        'required'    => 'required']);
    echo html_writer::tag(
        'button',
        get_string('admin_fund_generate', 'local_btcrewards'),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-primary text-nowrap']
    );
    echo html_writer::end_tag('form');

    if ($fundinvoice !== null) {
        echo html_writer::start_div('mt-3');
        echo html_writer::tag(
            'div',
            get_string('admin_fund_invoice_help', 'local_btcrewards'),
            ['class' => 'small text-muted mb-1']
        );
        echo html_writer::tag(
            'textarea',
            s($fundinvoice['payment_request']),
            ['class' => 'form-control font-monospace small', 'rows' => 3,
            'readonly' => 'readonly',
            'onclick' => 'this.select()']
        );
        echo html_writer::end_div();
    }

    echo html_writer::end_div();
    echo html_writer::end_div();
} catch (\moodle_exception $e) {
    echo $OUTPUT->notification(
        get_string('admin_balance_unavailable', 'local_btcrewards', $e->getMessage()),
        \core\output\notification::NOTIFY_WARNING
    );
}

// Section 1: pending approvals.
echo $OUTPUT->heading(get_string('admin_claim_pending_heading', 'local_btcrewards'), 3);

$pending = \local_btcrewards\payout_finder::pending_approvals();
if (empty($pending)) {
    echo html_writer::tag(
        'p',
        get_string('admin_claim_pending_empty', 'local_btcrewards'),
        ['class' => 'text-muted']
    );
} else {
    $table = new html_table();
    $table->head = [
        get_string('admin_claim_col_user', 'local_btcrewards'),
        get_string('admin_claim_col_amount', 'local_btcrewards'),
        get_string('admin_claim_col_destination', 'local_btcrewards'),
        get_string('admin_claim_col_when', 'local_btcrewards'),
        get_string('admin_claim_col_actions', 'local_btcrewards'),
    ];
    foreach ($pending as $row) {
        $usd  = '$' . number_format(((int) $row->usd_cents) / 100, 2);
        $sats = number_format((int) $row->sats);
        $approve = $buttonform(
            $pageurl,
            'approve',
            (int) $row->id,
            get_string('admin_claim_approve', 'local_btcrewards'),
            'btn-success',
            'mr-1'
        );
        $reject  = $buttonform(
            $pageurl,
            'reject',
            (int) $row->id,
            get_string('admin_claim_reject', 'local_btcrewards'),
            'btn-outline-danger'
        );
        $table->data[] = [
            $usercell($row),
            $usd . ' <small class="text-muted">(' . $sats . ' sats)</small>',
            html_writer::tag('code', s(shorten_text($row->destination, 40))),
            userdate($row->timecreated),
            $approve . ' ' . $reject,
        ];
    }
    echo html_writer::table($table);
}

// Section 2: admin-initiated claim.
echo $OUTPUT->heading(get_string('admin_claim_initiate_heading', 'local_btcrewards'), 3, 'mt-5');

$centsperpoint  = local_btcrewards_cents_per_point();
$minpayoutcents = local_btcrewards_min_payout_cents();
$claimable = \local_btcrewards\payout_finder::users_above_threshold($centsperpoint, $minpayoutcents);

if (empty($claimable)) {
    echo html_writer::tag(
        'p',
        get_string('admin_claim_initiate_empty', 'local_btcrewards'),
        ['class' => 'text-muted']
    );
} else {
    $table = new html_table();
    $table->head = [
        get_string('admin_claim_col_user', 'local_btcrewards'),
        get_string('admin_claim_col_unclaimed', 'local_btcrewards'),
        get_string('admin_claim_col_destination', 'local_btcrewards'),
    ];
    foreach ($claimable as $row) {
        $usd = '$' . number_format(((int) $row->pts) * $centsperpoint / 100, 2);
        $table->data[] = [
            $usercell($row),
            $usd . ' <small class="text-muted">(' . number_format((int) $row->pts) . ' pts)</small>',
            $payform($pageurl, (int) $row->userid),
        ];
    }
    echo html_writer::table($table);
}

// Section 3: failed payouts (admin can release points back to the student).
echo $OUTPUT->heading(get_string('admin_failed_heading', 'local_btcrewards'), 3, 'mt-5');

$failed = \local_btcrewards\payout_finder::failed_payouts();
if (empty($failed)) {
    echo html_writer::tag(
        'p',
        get_string('admin_failed_empty', 'local_btcrewards'),
        ['class' => 'text-muted']
    );
} else {
    $table = new html_table();
    $table->head = [
        get_string('admin_claim_col_user', 'local_btcrewards'),
        get_string('admin_claim_col_amount', 'local_btcrewards'),
        get_string('admin_claim_col_destination', 'local_btcrewards'),
        get_string('admin_failed_col_error', 'local_btcrewards'),
        get_string('admin_claim_col_when', 'local_btcrewards'),
        get_string('admin_claim_col_actions', 'local_btcrewards'),
    ];
    foreach ($failed as $row) {
        $usd  = '$' . number_format(((int) $row->usd_cents) / 100, 2);
        $sats = number_format((int) $row->sats);
        $release = $buttonform(
            $pageurl,
            'confirmrelease',
            (int) $row->id,
            get_string('admin_failed_release', 'local_btcrewards'),
            'btn-outline-primary'
        );
        $table->data[] = [
            $usercell($row),
            $usd . ' <small class="text-muted">(' . $sats . ' sats)</small>',
            html_writer::tag('code', s(shorten_text($row->destination, 40))),
            html_writer::tag('small', s((string) ($row->last_error ?? '')), ['class' => 'text-muted']),
            userdate($row->timemodified),
            $release,
        ];
    }
    echo html_writer::table($table);
}

// Section 4: filtered + paginated payout browser.
echo $OUTPUT->heading(get_string('admin_browse_heading', 'local_btcrewards'), 3, 'mt-5');

$filterstatus = optional_param('fstatus', '', PARAM_ALPHAEXT);
$filteruser   = trim(optional_param('fuser', '', PARAM_TEXT));
$filterdest   = trim(optional_param('fdest', '', PARAM_TEXT));
$filterfrom   = optional_param('ffrom', '', PARAM_TEXT);
$filterto     = optional_param('fto', '', PARAM_TEXT);
$browsepage   = optional_param('bpage', 0, PARAM_INT);
$pagesize     = 25;

$fromts = $filterfrom ? strtotime($filterfrom . ' 00:00:00 UTC') : 0;
$tots   = $filterto ? strtotime($filterto   . ' 23:59:59 UTC') : 0;

$validstatuses = [
    \local_btcrewards\payout_status::PENDING_APPROVAL,
    \local_btcrewards\payout_status::PENDING,
    \local_btcrewards\payout_status::ACCEPTED,
    \local_btcrewards\payout_status::PAID,
    \local_btcrewards\payout_status::FAILED,
    \local_btcrewards\payout_status::REQUEUED,
];
$statussafe = in_array($filterstatus, $validstatuses, true) ? $filterstatus : '';

$filters = [
    'status' => $statussafe,
    'q_user' => $filteruser,
    'q_dest' => $filterdest,
    'from'   => $fromts ?: 0,
    'to'     => $tots ?: 0,
];

$statusoptions = ['' => get_string('admin_browse_status_any', 'local_btcrewards')];
foreach ($validstatuses as $s) {
    $statusoptions[$s] = get_string('payout_status_' . $s, 'local_btcrewards');
}

$form  = html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl,
    'class' => 'btcrewards-browse-form mb-3']);
$form .= html_writer::start_div('d-flex flex-wrap gap-2 align-items-end');

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'label',
    get_string('admin_browse_status', 'local_btcrewards'),
    ['for' => 'btcrewards_fstatus', 'class' => 'form-label mb-0 small']
);
$form .= html_writer::select(
    $statusoptions,
    'fstatus',
    $statussafe,
    false,
    ['id' => 'btcrewards_fstatus', 'class' => 'form-select form-select-sm']
);
$form .= html_writer::end_div();

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'label',
    get_string('admin_browse_user', 'local_btcrewards'),
    ['for' => 'btcrewards_fuser', 'class' => 'form-label mb-0 small']
);
$form .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'fuser',
    'id' => 'btcrewards_fuser', 'value' => $filteruser,
    'class' => 'form-control form-control-sm',
    'placeholder' => get_string('admin_browse_user_placeholder', 'local_btcrewards')]);
$form .= html_writer::end_div();

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'label',
    get_string('admin_browse_dest', 'local_btcrewards'),
    ['for' => 'btcrewards_fdest', 'class' => 'form-label mb-0 small']
);
$form .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'fdest',
    'id' => 'btcrewards_fdest', 'value' => $filterdest,
    'class' => 'form-control form-control-sm',
    'placeholder' => get_string('admin_browse_dest_placeholder', 'local_btcrewards')]);
$form .= html_writer::end_div();

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'label',
    get_string('admin_browse_from', 'local_btcrewards'),
    ['for' => 'btcrewards_ffrom', 'class' => 'form-label mb-0 small']
);
$form .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'ffrom',
    'id' => 'btcrewards_ffrom', 'value' => $filterfrom,
    'class' => 'form-control form-control-sm']);
$form .= html_writer::end_div();

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'label',
    get_string('admin_browse_to', 'local_btcrewards'),
    ['for' => 'btcrewards_fto', 'class' => 'form-label mb-0 small']
);
$form .= html_writer::empty_tag('input', ['type' => 'date', 'name' => 'fto',
    'id' => 'btcrewards_fto', 'value' => $filterto,
    'class' => 'form-control form-control-sm']);
$form .= html_writer::end_div();

$form .= html_writer::start_div();
$form .= html_writer::tag(
    'button',
    get_string('admin_browse_apply', 'local_btcrewards'),
    ['type' => 'submit', 'class' => 'btn btn-primary btn-sm']
);
$form .= ' ' . html_writer::link(
    $pageurl,
    get_string('admin_browse_clear', 'local_btcrewards'),
    ['class' => 'btn btn-link btn-sm']
);
$form .= html_writer::end_div();

$form .= html_writer::end_div();
$form .= html_writer::end_tag('form');
echo $form;

$total = \local_btcrewards\payout_finder::count_payouts($filters);
$results = $total > 0
    ? \local_btcrewards\payout_finder::search_payouts($filters, $browsepage, $pagesize)
    : [];

echo html_writer::tag(
    'p',
    get_string('admin_browse_count', 'local_btcrewards', (object) ['count' => $total]),
    ['class' => 'text-muted small']
);

if (empty($results)) {
    echo html_writer::tag(
        'p',
        get_string('admin_browse_empty', 'local_btcrewards'),
        ['class' => 'text-muted']
    );
} else {
    $table = new html_table();
    $table->head = [
        '#',
        get_string('admin_claim_col_user', 'local_btcrewards'),
        get_string('my_col_status', 'local_btcrewards'),
        get_string('admin_claim_col_amount', 'local_btcrewards'),
        get_string('admin_claim_col_destination', 'local_btcrewards'),
        get_string('my_col_txid', 'local_btcrewards'),
        get_string('admin_recent_col_attempts', 'local_btcrewards'),
        get_string('admin_failed_col_error', 'local_btcrewards'),
        get_string('admin_claim_col_when', 'local_btcrewards'),
    ];
    foreach ($results as $row) {
        $usd  = '$' . number_format(((int) $row->usd_cents) / 100, 2);
        $sats = number_format((int) $row->sats);
        $statuslabel = get_string('payout_status_' . $row->status, 'local_btcrewards');
        $txid = (string) ($row->txid ?? '');
        $table->data[] = [
            (int) $row->id,
            $usercell($row),
            $statuslabel,
            $usd . ' <small class="text-muted">(' . $sats . ' sats)</small>',
            html_writer::tag('code', s(shorten_text($row->destination, 30))),
            $txid !== '' ? html_writer::tag('code', s(shorten_text($txid, 16))) : '—',
            (int) $row->attempts,
            html_writer::tag('small', s((string) ($row->last_error ?? '')), ['class' => 'text-muted']),
            userdate($row->timecreated),
        ];
    }
    echo html_writer::table($table);

    $pagingurl = new moodle_url($pageurl, [
        'fstatus' => $statussafe,
        'fuser'   => $filteruser,
        'fdest'   => $filterdest,
        'ffrom'   => $filterfrom,
        'fto'     => $filterto,
    ]);
    echo $OUTPUT->paging_bar($total, $browsepage, $pagesize, $pagingurl, 'bpage');
}

echo $OUTPUT->footer();
