# Security, multisite and clusters

## What is checked where

| Threat | Protection |
|---|---|
| A buyer edits the amount, currency or order id in the browser | ignored: the confirmation compares Paystack's verified `amount`, `currency` and `metadata.order_id` with the order in the database |
| A forged callback (`paystack/callback?reference=...`) | every callback asks Paystack's API with your secret key; only a reference Paystack reports as `success` for this order completes it or leads to its receipt |
| A forged webhook | HMAC SHA-512 signature over the raw body with your secret key, compared with `hash_equals`; then the same API verification as the callback |
| A replayed webhook | harmless: the order is complete, nothing happens twice |
| Someone opens another buyer's payment page | `paystack/pay` shows it only to the order's own user, and for anonymous buyers only within the session of that basket |
| Guessing references | the reference has 48 random bits; and guessing one gains nothing, because Paystack must still confirm it |
| A paid reference reused for another order | refused: the metadata order id and the amount must match the order |
| The secret key leaking through settings | it is not in the settings: only the path to a file is; the key is never logged, shown or sent anywhere but `Authorization: Bearer` to `ApiBaseURL` |
| An attacker changing `ApiBaseURL` | would need write access to your settings; then they could do anything. Protect `settings/` as you already must |

The three views are in `PolicyOmitList`, so role policies do not restrict them. That is deliberate (anonymous
buyers and Paystack's servers must reach them) and safe because of the checks above. Do not remove them from the
omit list to "secure" them: anonymous buyers would get "Access denied" in the middle of paying, and webhooks would
fail.

## The secret key

- One file, `0600`, owned by the PHP user, outside git and outside any statically served folder.
- Not on a shared drive that other sites on the server can read.
- Back it up with your other secrets, not with your site backups if those are kept less carefully.
- If you suspect it leaked, roll it in Paystack's dashboard and write the new one to the file (configuration.md,
  "Rotating the secret key").
- `ApiBaseURL` must be HTTPS in production: the key travels in a header to that host.

## Multisite and several Paystack accounts

Everything in `paystack.ini` can be set per siteaccess. The rules that follow from the code:

- The payment page uses the **public** key of the siteaccess it is shown in.
- The callback runs in the siteaccess of the host the buyer returns to (the same one: the callback URL is built
  from the page's own host). It verifies with that siteaccess's **secret** key.
- The webhook runs in the siteaccess of the URL you configured in Paystack. It checks the signature and verifies
  with that siteaccess's secret key. So **each Paystack account's webhook URL must point at a host of a siteaccess
  that has the matching secret key**. If two shops share one Paystack account, one webhook URL serves both: the
  order id in the reference finds the order whatever siteaccess it was placed in, since orders live in the shared
  database.
- `PaymentMadeOrderStatusID` is read in the siteaccess that confirms. Keep it the same everywhere, or set it in
  `settings/override`.
- Use a different `ReferencePrefix` per shop if they share a Paystack account, so references show in the dashboard
  which shop they came from.

Several installations (separate databases) on one Paystack account: Paystack allows one webhook URL per mode, so
only one installation can get webhooks; the others rely on their callback. Better: one Paystack account (or
subaccount set-up, if Paystack offers it to you) per installation.

## Clusters and several nodes

With several web servers behind a load balancer (Exponential's DFS cluster or any other set-up):

- **State** lives in the database only: orders, payment objects, workflow processes. A buyer whose payment page
  came from node A and whose callback lands on node B, with the webhook on node C, works without sticky sessions
  for exppaystack itself (the kernel's basket session must of course be shared, as it already is in a cluster).
- **The secret key file is a local file** on each node (`var/secrets` is not part of the DFS-shared storage).
  Put it on every node, with the same content and permissions. A node without it answers every webhook with 400
  and refuses every callback (`no secret key`).
- **Logs are local** to each node: look at `var/log/expPaystack.log` on all of them, or ship them to one place.
- **Settings** must be the same on every node, as for any Exponential cluster.
- **Simultaneous callback and webhook on two nodes**: both ask Paystack, then each reads the payment object again
  just before approving; the one that comes second sees the approval and stops. The remaining window is the few
  microseconds between that read and the write. In the worst case the kernel would continue the workflow a second
  time; if that ever shows as a doubled order e-mail, it is this.
- **Outgoing HTTPS** to `api.paystack.co` must work from every node, not only the one you tested on.

## Personal data

exppaystack sends Paystack the buyer's e-mail, the amount, the currency, the reference and the order id. It stores
nothing new in your database (the payment object and the order status are the kernel's). Its log holds references
and order ids, not names or e-mail addresses. Mention Paystack as a payment processor in your privacy notice.
