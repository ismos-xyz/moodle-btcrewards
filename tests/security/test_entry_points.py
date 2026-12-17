"""Live HTTP security tests for local_btcrewards' entry points.

Run against a real Moodle with the plugin installed and its webhook secret set, for example with
moodle-plugin-matrix (one run per Moodle version, MOODLE_URL set for each):

    ./matrix test -- pytest ../moodle-btcrewards/tests/security -q

Environment:
    MOODLE_URL                  Base URL of the Moodle site (default http://localhost:8051).
    BTCREWARDS_WEBHOOK_SECRET   The plugin's webhook_secret setting (default: the matrix setup's value).
    MOODLE_ADMIN_PASSWORD       Password of the admin user (default: the matrix's).

No test changes a payout: every signed webhook names a payment id that no payout has, and every admin
request that would change something is sent without its session key.
"""

import hashlib
import hmac
import json
import os
import re
import time
import uuid

import pytest
import requests

MOODLE_URL = os.environ.get("MOODLE_URL", "http://localhost:8051").rstrip("/")
PLUGIN = f"{MOODLE_URL}/local/btcrewards"
WEBHOOK = f"{PLUGIN}/webhook.php"
SECRET = os.environ.get("BTCREWARDS_WEBHOOK_SECRET", "matrix-webhook-secret")
ADMIN_PASSWORD = os.environ.get("MOODLE_ADMIN_PASSWORD", "Admin1234!")
TIMEOUT = 15


# --- webhook.php: the only entry point without a Moodle session ---------------------------------


def event(**fields):
    """A webhook body for a payment no payout has, stamped now."""
    body = {"tx_id": f"security-test-{uuid.uuid4()}", "status": "settled", "timestamp": int(time.time())}
    body.update(fields)
    return json.dumps(body).encode()


def sign(body, secret=SECRET):
    return "sha256=" + hmac.new(secret.encode(), body, hashlib.sha256).hexdigest()


def post(body, signature=None, **kwargs):
    headers = {"Content-Type": "application/json"}
    if signature is not None:
        headers["X-Webhook-Signature"] = signature
    return requests.post(WEBHOOK, data=body, headers=headers, timeout=TIMEOUT, allow_redirects=False, **kwargs)


def test_a_signed_event_for_an_unknown_payment_is_not_found():
    """Control: the secret is right, so the refusals below come from the checks they target."""
    response = post(body := event(), sign(body))
    assert response.status_code == 404, response.text
    assert response.json()["error"] == "tx_id not found"


@pytest.mark.parametrize("signature", [
    None,
    "",
    "sha256=",
    "sha256=" + "0" * 64,
    "md5=" + "0" * 32,
    "SHA256=PLACEHOLDER",
])
def test_an_unsigned_or_badly_signed_event_is_refused(signature):
    body = event()
    if signature == "SHA256=PLACEHOLDER":
        signature = sign(body).upper()
    response = post(body, signature)
    assert response.status_code == 401
    assert response.json() == {"error": "invalid signature"}


def test_a_signature_with_another_secret_is_refused():
    body = event()
    assert post(body, sign(body, SECRET + "x")).status_code == 401


def test_a_signature_does_not_cover_another_body():
    """A captured signature can't be reused on an edited body."""
    original = event()
    edited = original.replace(b'"settled"', b'"failed"')
    assert post(edited, sign(original)).status_code == 401


@pytest.mark.parametrize("offset", [-310, 310, -86400, 10**9])
def test_an_event_outside_the_five_minute_window_is_refused(offset):
    """A captured event can't be replayed later, nor a pre-signed one used early.

    The window is 300 s; 310 leaves room for the server's clock reading a few seconds after ours.
    """
    body = event(timestamp=int(time.time()) + offset)
    response = post(body, sign(body))
    assert response.status_code == 401
    assert response.json()["error"] == "timestamp out of window"


@pytest.mark.parametrize("timestamp", [None, 0, "now", ""])
def test_an_event_without_a_valid_timestamp_is_refused(timestamp):
    body = json.loads(event())
    if timestamp is None:
        del body["timestamp"]
    else:
        body["timestamp"] = timestamp
    raw = json.dumps(body).encode()
    assert post(raw, sign(raw)).status_code == 401


@pytest.mark.xfail(strict=True, reason="ENG-842 (R-08): the 401 tells the caller how far off the server clock is")
def test_a_refused_timestamp_does_not_reveal_the_server_clock():
    body = event(timestamp=int(time.time()) - 1000)
    assert "skew" not in post(body, sign(body)).json()


@pytest.mark.parametrize("fields", [
    {"status": "paid"},
    {"status": ""},
    {"status": ["settled"]},
    {"tx_id": ""},
    {"tx_id": None},
])
def test_a_signed_event_with_bad_fields_is_refused(fields):
    body = event(**fields)
    response = post(body, sign(body))
    assert response.status_code == 400, response.text


def test_a_signed_body_that_is_not_json_is_refused():
    body = b"tx_id=x&status=settled"
    response = post(body, sign(body))
    assert response.status_code == 400
    assert response.json() == {"error": "invalid json"}


def test_an_oversized_body_is_refused_before_it_is_read():
    body = event(padding="x" * 20000)
    response = post(body, sign(body))
    assert response.status_code == 413


@pytest.mark.parametrize("method", ["GET", "PUT", "DELETE"])
def test_only_post_is_accepted(method):
    response = requests.request(method, WEBHOOK, timeout=TIMEOUT, allow_redirects=False)
    assert response.status_code == 405


def test_the_webhook_sets_no_session_cookie_and_answers_json():
    response = post(body := event(), sign(body))
    assert "MoodleSession" not in response.headers.get("Set-Cookie", "")
    assert response.headers["Content-Type"].startswith("application/json")


def test_a_refused_event_reveals_nothing_about_the_secret_or_the_server():
    response = post(event(), "sha256=" + "0" * 64)
    text = response.text.lower()
    for leak in ("sha256=", SECRET.lower(), "stack", "exception", "/var/www", "dataroot"):
        assert leak not in text, leak


# --- Pages behind a Moodle session -------------------------------------------------------------

PAGES = ["my.php", "admin_claim.php", "course_config.php?courseid=1"]


@pytest.mark.parametrize("page", PAGES)
def test_pages_send_visitors_to_the_login_page(page):
    response = requests.get(f"{PLUGIN}/{page}", timeout=TIMEOUT, allow_redirects=False)
    assert response.status_code in (302, 303), response.status_code
    assert "/login/index.php" in response.headers["Location"]


@pytest.fixture(scope="module")
def admin():
    """A session signed in as the site admin, with its session key."""
    session = requests.Session()
    page = session.get(f"{MOODLE_URL}/login/index.php", timeout=TIMEOUT).text
    token = re.search(r'name="logintoken" value="([^"]*)"', page)
    session.post(f"{MOODLE_URL}/login/index.php", timeout=TIMEOUT, data={
        "username": "admin", "password": ADMIN_PASSWORD, "logintoken": token.group(1) if token else "",
    })
    home = session.get(f"{PLUGIN}/admin_claim.php", timeout=TIMEOUT).text
    sesskey = re.search(r'"sesskey":"([^"]+)"', home)
    assert sesskey, "could not sign in as admin"
    session.sesskey = sesskey.group(1)
    return session


@pytest.mark.parametrize("data", [
    {"action": "claim", "userid": "2", "destination": "someone@pay.example"},
    {"action": "release", "payoutid": "1", "byhand": "1"},
    {"action": "approve", "payoutid": "1"},
    {"action": "reject", "payoutid": "1"},
    {"action": "fund", "fundsats": "1000"},
])
def test_admin_actions_need_the_session_key(admin, data):
    """A forged form on another site can't make a signed-in admin pay, release or approve."""
    for sesskey in (None, "wrong" + admin.sesskey):
        form = dict(data, **({"sesskey": sesskey} if sesskey else {}))
        response = admin.post(f"{PLUGIN}/admin_claim.php", data=form, timeout=TIMEOUT, allow_redirects=False)
        assert response.status_code != 303 or "admin_claim.php" not in response.headers.get("Location", ""), data
        assert "sesskey" in response.text.lower() or "session key" in response.text.lower() \
            or response.status_code >= 400, data


def test_a_student_claim_needs_the_session_key(admin):
    form = {"destination": "someone@pay.example", "ofac_attestation": "1"}
    response = admin.post(f"{PLUGIN}/my.php", data=form, timeout=TIMEOUT, allow_redirects=False)
    assert response.status_code != 303
    assert "session key" in response.text.lower() or "sesskey" in response.text.lower()


@pytest.mark.parametrize("param", ["fuser", "fdest", "ffrom", "fto", "fstatus"])
def test_payout_filters_are_escaped(admin, param):
    marker = '"><script>alert("btcrewards")</script>'
    page = admin.get(f"{PLUGIN}/admin_claim.php", params={param: marker}, timeout=TIMEOUT).text
    assert '<script>alert("btcrewards")</script>' not in page


def test_the_release_page_needs_a_failed_payout(admin):
    """Asking to release a payout that doesn't exist must not reach the payment service or release anything."""
    response = admin.post(f"{PLUGIN}/admin_claim.php", timeout=TIMEOUT, allow_redirects=False,
                          data={"action": "confirmrelease", "payoutid": "999999999", "sesskey": admin.sesskey})
    assert response.status_code != 200 or "release anyway" not in response.text.lower()
