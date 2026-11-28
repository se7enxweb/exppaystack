# The payment page, the callback and the webhook

exppaystack adds one module, `paystack`, with three views. All three are in `site.ini [RoleSettings]
PolicyOmitList[]`, so no role policy is needed; each view decides itself who may use it.

| URL | Method | Who calls it | What it does |
|---|---|---|---|
| `/paystack/pay/<order id>` | GET | the buyer, redirected by the checkout workflow | the inline Paystack checkout of the order |
| `/paystack/callback?reference=<reference>` | GET | the buyer's browser after the popup reports success (also accepts `trxref=`) | verifies the payment, completes the order, redirects to the receipt |
| `/paystack/webhook` | POST | Paystack's servers | checks the signature; on `charge.success` verifies and completes like the callback |

With siteaccesses matched by URI the URLs carry the siteaccess: `https://www.example.com/shop_ke/paystack/webhook`.
With host matching (recommended for shops) they are plain: `https://shop.example.com/paystack/webhook`.

## The payment page

`paystack/pay/<order id>` refuses (redirects to `/shop/basket`, and writes a line to `expPaystack.log` in the debug
log folder) unless:

- the order exists and belongs to the current user, and, for an anonymous buyer, the order is the one of this
  session's basket;
- the order waits for this gateway: it has a payment object of type `Paystack` that is not approved yet.

Each time the page is shown it makes a **new reference** `<ReferencePrefix>-<order id>-<12 random hex digits>`
(48 random bits from `random_bytes`). Paystack refuses a reference it has seen before, so a fresh one per page load
lets the buyer reload, go back, or try again after a failure without "duplicate reference" errors.

The *Pay now* button carries everything the popup needs as `data-` attributes; `exppaystack.js` passes them to
`PaystackPop.setup()`:

| Popup field | From |
|---|---|
| `key` | `PublicKey` |
| `email` | the e-mail of the order's account information, else the user's e-mail |
| `amount` | the order total in subunits |
| `currency` | the order currency |
| `ref` | the new reference |
| `channels` | `Channels[]` |
| `metadata.order_id` | the order id (the confirmation checks it) |
| `callback` | redirects to `paystack/callback?reference=<reference>` (a full URL) |
| `onClose` | shows "The payment window was closed. You can pay again with the button." |

## The callback

`paystack/callback` reads `reference` (or Paystack's `trxref`) from the query string, then
`expPaystackPayment::confirm()`:

1. The reference must look like `<letters/digits>-<order id>-<12 hex>`; else refused.
2. The order must be waiting for a payment (payment object present), or already complete (checkout finished).
3. **Paystack is asked**: `GET <ApiBaseURL>/transaction/verify/<reference>` with `Authorization: Bearer <secret key>`.
   Anything but HTTP 200 with `status: true` and a `data` object is a refusal.
4. Paystack's data must say: `status` is `success`, `reference` is this reference, `metadata.order_id` is this
   order, `amount` equals the order total in subunits, `currency` equals the order currency.
5. If the order was already complete (a reload, or the webhook was first), nothing more happens: the buyer is
   simply sent to the receipt.
6. Otherwise the payment object is approved, the workflow continues (the kernel completes the order), and the
   order status is set.

On success the buyer is redirected (302) to the order's link (receipt or order view). On any refusal the page
"Payment not confirmed" is shown, with *Try again* (back to `paystack/pay/<order id>`, which works while the order
still waits) and *Back to the basket*. **No money is taken for an unconfirmed payment**: if Paystack did charge
but exppaystack could not confirm (for example the API timed out), the webhook usually completes the order a moment
later; see [order-lifecycle.md](order-lifecycle.md).

Because every confirmation asks Paystack, a made-up reference with someone else's order id never leads anywhere,
even for an order that is already paid.

You may also enter `https://www.example.com/paystack/callback` as the *Callback URL* in Paystack's dashboard. The
inline popup does not need it (the JavaScript redirects by itself), but Paystack's hosted payment pages and payment
links use it, and they send `trxref` and `reference`, which the callback reads.

## The webhook

In Paystack's dashboard, *Settings > API Keys & Webhooks*:

- *Live Webhook URL*: `https://www.example.com/paystack/webhook`
- *Test Webhook URL*: the same on the host where your test keys are configured

The view (`modules/paystack/webhook.php`):

1. reads the raw request body and the `x-paystack-signature` header;
2. accepts only when the method is `POST`, the secret key is readable, the header is present, and
   `hash_hmac( 'sha512', <body>, <secret key> )` equals the header (lower-cased, compared in constant time with
   `hash_equals`);
3. for an accepted event of type `charge.success` with `data.reference`, runs the same `confirm()` as the callback
   (including the call to Paystack's verify API: the webhook body itself is never trusted for amount or status);
4. answers `200 ok` for every accepted event, whatever its type and whatever the confirmation decided, and
   `400 refused` for everything else.

Other events (`refund.processed`, `transfer.success`, `subscription.create` ...) are accepted with 200 and ignored.

Why 200 even when the confirmation refused: Paystack retries a webhook that does not get 200. A refused
confirmation (wrong amount, unknown order) will not succeed on a retry, and an accepted one that was already done by
the callback needs no retry. The one case where a retry would have helped, Paystack's API being unreachable at that
second, is covered by the callback and by manual confirmation ([order-lifecycle.md](order-lifecycle.md)).

### Testing the webhook with curl

Signing a body yourself needs the secret key, so do this only on your own server, with the **test** key, and keep
the key out of your shell history:

```bash
cd /path/to/installation
BODY='{"event":"charge.success","data":{"reference":"EXP-1234-0123456789ab"}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha512 -hmac "$(cat var/secrets/paystack-secret)" | sed 's/^.*= //')

# a valid signature: 200 ok (and a confirmation attempt for order 1234, see var/log/expPaystack.log)
curl -i -X POST https://www.example.com/paystack/webhook \
     -H 'Content-Type: application/json' -H "x-paystack-signature: $SIG" --data-binary "$BODY"

# a wrong signature: 400 refused
curl -i -X POST https://www.example.com/paystack/webhook \
     -H 'Content-Type: application/json' -H 'x-paystack-signature: 00' --data-binary "$BODY"

# no signature, or GET: 400 refused
curl -i https://www.example.com/paystack/webhook
```

Use `--data-binary` (not `-d`, which strips newlines): the signature covers the exact bytes. The reference above
belongs to no real transaction, so the log shows `verifyTransaction failed: reference ...: HTTP 404` (or `no order
waiting`): that proves the signature was accepted and the API was asked.

Paystack's dashboard can also send test events, and tools such as a request inspector can show you the exact body
and headers Paystack sends.

### Restricting the webhook to Paystack's addresses

The signature is the protection; an address filter is optional extra. Paystack publishes the addresses its webhooks
come from (check Paystack's documentation for the current list before relying on it). For example in Apache:

```apache
<If "%{REQUEST_URI} =~ m#/paystack/webhook$#">
    Require ip 52.31.139.75 52.49.173.169 52.214.14.220
</If>
```

Behind a proxy or CDN, filter on the forwarded client address there, not here.

## request-shield and other firewalls

A web application firewall in front of Exponential must let Paystack's POST reach `paystack/webhook`: it comes from
another site (no `Origin` of yours), runs no JavaScript, and carries a JSON body. With
[exp_request_shield](https://github.com/se7enxweb/exp_request_shield), add site rules (for example in
`settings/request-shield/request-shield.rules`):

```
[SITE-PAYSTACK-POST]    allow POST **/paystack/webhook                      # Paystack's webhook posts here
[SITE-PAYSTACK-ORIGIN]  post-origin except **/paystack/webhook              # posted by Paystack's servers, not by a page of this site
[SITE-PAYSTACK-NOCHECK] challenge-exempt **/paystack/webhook /paystack/callback   # servers solve no browser check; the buyer returns mid-payment
[SITE-PAYSTACK-Q]       query reference /[A-Za-z0-9]+-[0-9]+-[0-9a-f]{12}/  trxref /[A-Za-z0-9]+-[0-9]+-[0-9a-f]{12}/  at **/paystack/callback   # the callback's parameters
expect POST /paystack/webhook header Origin:https://api.paystack.example   answered
expect POST /paystack/webhook                                              answered
expect GET  /paystack/callback?reference=EXP-12-0123456789ab              answered
```

If your site keeps its own copy of the shipped `EXP-POST` and `EXP-ORIGIN-X` lines instead, add
`**/paystack/webhook` to both. The shield only lets the request through; the signature is still checked by the view.

Other firewalls (ModSecurity CRS, Cloudflare WAF, Plesk's WAF): exclude `POST /paystack/webhook` from body
inspection rules that block JSON, and from bot challenges.

## Content-Security-Policy

If your site sends a CSP header, the payment page needs Paystack's script and checkout frame:

```
script-src 'self' https://js.paystack.co;
frame-src  https://checkout.paystack.com;
```

(plus whatever your site already allows). The page itself uses no inline script: the button data are attributes and
`exppaystack.js` is a file. Check the browser console on the payment page after changing the policy; Paystack may
add domains, and its documentation lists the current ones.

## URL wildcards and aliases

A URL wildcard such as `pay*` (*Setup > URL wildcards*) also matches `paystack/...` and sends the payment pages
somewhere else. Use `pay/*` for an old payment address, never a bare `pay*`.

## Reverse proxies and HTTPS

The callback URL in the button is built with `ezurl( 'double', 'full' )`, from the siteaccess's host and the request's
scheme. Behind a TLS-terminating proxy, make sure Exponential knows the request was HTTPS (the proxy's
`X-Forwarded-Proto` and your trusted proxy settings), or the buyer is sent back to `http://` after paying.
