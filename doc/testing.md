# Testing

## Test-mode walkthrough

Everything here uses Paystack's **test** keys: no real money moves.

1. **Keys.** Paystack dashboard, switch to *Test Mode*, *Settings > API Keys & Webhooks*. Copy the test public key
   and the test secret key.

   ```ini
   # settings/override/paystack.ini.append.php (or the siteaccess you test on)
   [PaystackSettings]
   PublicKey=pk_test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
   SecretKeyFile=var/secrets/paystack-secret-test
   ReferencePrefix=TEST
   ```

   ```bash
   printf '%s' 'sk_test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' > var/secrets/paystack-secret-test
   chmod 0600 var/secrets/paystack-secret-test && chown <web server user> var/secrets/paystack-secret-test
   php bin/php/ezcache.php --clear-tag=ini
   ```

2. **Webhook.** Set the *Test Webhook URL* to `https://<your test host>/paystack/webhook`. If the test host is not
   reachable from the internet, skip it: the callback alone completes orders.

3. **Workflow.** As in [shop-workflow.md](shop-workflow.md).

4. **Order.** In a private browser window: add a product to the basket, *Checkout*, fill in the account form,
   *Confirm*. You are now on `/paystack/pay/<order id>`, step 4 "Payment" of the step list, with the total.

5. **Pay.** *Pay now*. The popup shows a "TEST" badge. Use one of the test cards from Paystack's documentation
   (*Test Payments*), for example the successful Visa test card `4084 0840 8408 4081`, any future expiry date,
   CVV `408`. For M-Pesa in KES, Paystack's documentation lists test phone numbers.

6. **Result.** The popup closes, "Payment received, confirming..." appears, and you land on the order receipt.
   In the administration, *Webshop > Orders* lists the order with the status *Paid*.

7. **Logs.** `var/log/expPaystack.log`:

   ```
   27-11-2026 18-11  cleanup
   27-11-2026 18-11  confirm: reference TEST-12-3f9c0a1b2d4e: order 12 paid
   27-11-2026 18-11  confirm: reference TEST-12-3f9c0a1b2d4e: order 12 was confirmed before
   ```

   The third line is the webhook (or a reload), finding the order done.

8. **Refusals worth trying.**
   - Pay with a declining test card: the popup shows the error, the order keeps waiting.
   - Close the popup: the message under the button.
   - Open `/paystack/callback?reference=TEST-12-000000000000` for a real order id: "Payment not confirmed", and
     `verifyTransaction failed: ... HTTP 404` in the log.
   - Open `/paystack/pay/<order id>` of that order in another browser: you are sent to the basket.
   - `curl -i -X POST https://<host>/paystack/webhook -d '{}'`: `400 refused`.

## Staging without Paystack: a local verify mock

A staging copy that must not reach Paystack (no internet, or no test account) can point `ApiBaseURL` at a small
local stand-in for the one endpoint exppaystack calls, `GET /transaction/verify/<reference>`. The popup still needs
Paystack (it is Paystack's page), so a test drives the callback directly, the way the popup would.

`paystack_verify_mock.py`, kept with your test tools, **never** inside the web root:

```python
#!/usr/bin/env python3
"""Staging only: answers GET /transaction/verify/<reference> from <fixtures>/<reference>.json, only to a request
carrying the staging secret as its bearer token. Usage: paystack_verify_mock.py <port> <fixtures dir> <secret file>"""
import json, os, re, sys
from http.server import BaseHTTPRequestHandler, HTTPServer

PORT, FIXTURES, SECRET_FILE = int(sys.argv[1]), sys.argv[2], sys.argv[3]

class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        secret = open(SECRET_FILE).read().strip()
        m = re.match(r'^/transaction/verify/([A-Za-z0-9-]+)$', self.path)
        if self.headers.get('Authorization') != 'Bearer ' + secret:
            return self.answer(401, {'status': False, 'message': 'Invalid key'})
        path = os.path.join(FIXTURES, (m.group(1) if m else '-') + '.json')
        if not m or not os.path.exists(path):
            return self.answer(404, {'status': False, 'message': 'Transaction reference not found'})
        return self.answer(200, {'status': True, 'message': 'Verification successful', 'data': json.load(open(path))})

    def answer(self, code, body):
        data = json.dumps(body).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

os.makedirs(FIXTURES, exist_ok=True)
HTTPServer(('127.0.0.1', PORT), Handler).serve_forever()
```

Staging settings (a made-up secret; the live key never goes to staging):

```ini
# settings/siteaccess/<staging siteaccess>/paystack.ini.append.php
[PaystackSettings]
PublicKey=pk_test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
SecretKeyFile=var/secrets/paystack-secret-staging
ApiBaseURL=http://127.0.0.1:8798
```

```bash
openssl rand -hex 24 > var/secrets/paystack-secret-staging && chmod 0600 var/secrets/paystack-secret-staging
python3 /path/to/tools/paystack_verify_mock.py 8798 /path/to/tools/fixtures var/secrets/paystack-secret-staging &
```

A test run:

1. Check out an order on staging until `/paystack/pay/<order id>`. Read the reference, amount and currency from
   the *Pay now* button (`data-reference`, `data-amount`, `data-currency`, `data-order`).
2. Write the fixture, as Paystack would describe a successful payment:

   ```bash
   cat > /path/to/tools/fixtures/TEST-12-3f9c0a1b2d4e.json <<'EOF'
   {"status": "success", "reference": "TEST-12-3f9c0a1b2d4e", "amount": 19900, "currency": "USD",
    "metadata": {"order_id": 12}}
   EOF
   ```

3. Open the button's `data-callback` URL in the same browser session. You land on the receipt; the order is *Paid*.
4. Variations: `"amount": 19800` (refused, `amount=0`), `"status": "failed"` (refused, `paid=0`), no fixture
   (refused, `HTTP 404`), a wrong secret in the mock (refused, `HTTP 401`).
5. The webhook, signed with the staging secret:

   ```bash
   BODY='{"event":"charge.success","data":{"reference":"TEST-12-3f9c0a1b2d4e"}}'
   SIG=$(printf '%s' "$BODY" | openssl dgst -sha512 -hmac "$(cat var/secrets/paystack-secret-staging)" | sed 's/^.*= //')
   curl -i -X POST https://<staging host>/paystack/webhook -H "x-paystack-signature: $SIG" --data-binary "$BODY"
   ```

A browser automation tool (Playwright, for example) can run these steps on every deploy: register or sign in, add to
basket, check out, read the button, write the fixture, open the callback, and assert the receipt and the *Paid*
status.

## Checks before going live

- [ ] Live public key in the override, live secret key in the file, both from the same account.
- [ ] `ApiBaseURL` is `https://api.paystack.co` on production (no mock left over).
- [ ] Live Webhook URL set in Paystack's dashboard; a test POST without signature answers `400 refused`.
- [ ] The web server can reach `api.paystack.co:443` (`curl -sI https://api.paystack.co` from the server).
- [ ] The secret file is readable by the PHP-FPM user and by nobody else, on every node.
- [ ] `PaymentMadeOrderStatusID` exists in *Webshop > Order status*.
- [ ] `OrderLinkView=orderreceipt` if guests may buy.
- [ ] One real small payment in each currency you sell in, then refund it in Paystack's dashboard.
