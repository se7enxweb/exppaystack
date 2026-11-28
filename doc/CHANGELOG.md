# Changelog

## 0.0.0.1 (2026-11-27)

The first release.

- Added: Paystack as a payment gateway of the Exponential shop (`expPaystackGateway`, gateway type `exppaystack`,
  "Paystack (cards, M-Pesa)"), loaded by the kernel's Payment Gateway workflow event for the shop/checkout trigger.
- Added: `paystack/pay/<order id>`, the inline Paystack checkout of an order waiting for payment, for its own buyer
  only (anonymous buyers within the session of their basket), with the shop's five-step list (`.shop-basket`).
- Added: `paystack/callback`, which verifies the transaction with Paystack's API (status, reference, order id in the
  metadata, amount in subunits, currency) before it approves the payment, continues the workflow and sets the order
  status; then sends the buyer to the order's receipt or order view.
- Added: `paystack/webhook`, accepting only requests signed with the secret key (HMAC SHA-512) and confirming
  `charge.success` the same way as the callback.
- Added: Settings `PublicKey`, `SecretKeyFile` (the secret key is read from a file, never from the settings),
  `ApiBaseURL`, `InlineScriptURL`, `Channels[]` (cards and M-Pesa by default), `ReferencePrefix`, `Timeout` and
  `PaymentMadeOrderStatusID`.
- Added: Every currency of the order's product collection (KES, USD and the others Paystack enables), with the
  shop's preferred currency as the fallback both on the payment page and in the verification.
- Added: Every confirmation asks Paystack, also for an order that is already complete, so a made-up reference with
  a real order id never leads to that order's receipt.
- Added: A callback and a webhook arriving together complete the order once: the payment object is read again
  right before it is approved.
- Added: Documentation in `doc/`: installation, configuration, the shop workflow, currencies and channels, callback
  and webhook (with request-shield rules and curl tests), the order lifecycle, testing with a local verify mock,
  troubleshooting, security, multisite and clusters, customizing, FAQ and upgrading.
