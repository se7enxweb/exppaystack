# Connecting exppaystack to the shop checkout

exppaystack does nothing until the shop's checkout runs a workflow with the *Payment Gateway* event set to
Paystack. This is the standard Exponential way to add a payment step, and it is the same for every payment
gateway.

## In the administration

1. *Setup > Workflows*, open the group **Standard** (any group works), *New workflow*.
2. Name: `Shop checkout payment` (any name).
3. Under *Events*, choose **Event / Payment Gateway** and *Add event*.
4. In the event, tick **Paystack (cards, M-Pesa)** in the gateway list. Description is optional
   (e.g. "Paystack").
5. *OK* to store the workflow.
6. *Setup > Triggers*. In the row **Module `shop`, Function `checkout`, Connect type `before`**, choose
   *Shop checkout payment*. *Apply changes*.

That is all. The next checkout goes to Paystack.

If the gateway list does not show *Paystack (cards, M-Pesa)*, the extension is not active in the admin siteaccess,
or its folder is not named `exppaystack` (see [installation.md](installation.md)).

## The same thing in SQL (MySQL / MariaDB)

For a scripted install, a migration, or a site package. Idempotent: running it twice adds nothing.

```sql
-- the workflow
INSERT INTO ezworkflow (created, creator_id, is_enabled, modified, modifier_id, name, version, workflow_type_string)
SELECT UNIX_TIMESTAMP(), 14, 1, UNIX_TIMESTAMP(), 14, 'Shop checkout payment', 0, 'group_ezserial' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ezworkflow WHERE name = 'Shop checkout payment' AND version = 0);

-- its Payment Gateway event: data_text1 = the selected gateways, data_text2 = the current gateway
INSERT INTO ezworkflow_event (data_int1, data_int2, data_int3, data_int4, data_text1, data_text2, data_text3,
                              data_text4, data_text5, description, placement, version, workflow_id, workflow_type_string)
SELECT 0, 0, 0, 0, 'exppaystack', 'exppaystack', '', '', '', 'Paystack (cards, M-Pesa)', 1, 0, w.id, 'event_ezpaymentgateway'
FROM ezworkflow w
WHERE w.name = 'Shop checkout payment' AND w.version = 0
  AND NOT EXISTS (SELECT 1 FROM ezworkflow_event e WHERE e.workflow_id = w.id AND e.version = 0);

-- in the Standard group
INSERT INTO ezworkflow_group_link (group_id, group_name, workflow_id, workflow_version)
SELECT 1, 'Standard', w.id, 0 FROM ezworkflow w
WHERE w.name = 'Shop checkout payment' AND w.version = 0
  AND NOT EXISTS (SELECT 1 FROM ezworkflow_group_link l WHERE l.workflow_id = w.id);

-- triggered before shop/checkout
INSERT INTO eztrigger (connect_type, function_name, module_name, name, workflow_id)
SELECT 'b', 'checkout', 'shop', 'pre_checkout', w.id FROM ezworkflow w
WHERE w.name = 'Shop checkout payment' AND w.version = 0
  AND NOT EXISTS (SELECT 1 FROM eztrigger t WHERE t.module_name = 'shop' AND t.function_name = 'checkout' AND t.connect_type = 'b');
```

`14` is the administrator's user object id in a standard installation; use your own. On PostgreSQL write
`EXTRACT(EPOCH FROM NOW())::int` for `UNIX_TIMESTAMP()` and drop `FROM DUAL`. **If a trigger for shop/checkout
before already exists** (another payment workflow), the last statement adds nothing: change that workflow instead,
or point the trigger at the new one in *Setup > Triggers*.

## What happens at checkout, step by step

The kernel's `shop/checkout` operation has these steps; exppaystack lives in the second:

| Step | Who | What |
|---|---|---|
| `check-currency` | kernel | the order's currency is valid |
| `pre_checkout` trigger | kernel, then exppaystack | your workflow runs. The Payment Gateway event creates `expPaystackGateway`, which stores an `ezpaymentobject` (order id, workflow process id, type `Paystack`, status 0) and redirects to `paystack/pay/<order id>`. The workflow answers "redirect and repeat", so the operation is parked in the database. |
| | buyer, Paystack | pays in the popup |
| | exppaystack | callback or webhook: verify, approve the payment object, continue the parked workflow |
| `pre_checkout` (repeated) | kernel | the gateway sees the approved payment object and accepts; the kernel removes the payment object (cleanup) |
| `activate-order` | kernel | the order stops being temporary and gets its order number |
| `send-order-email` | kernel | the order confirmation e-mails (as your shop is configured) |
| `post_checkout` trigger | kernel | any workflow you attached after checkout |
| | exppaystack | sets the order status to `PaymentMadeOrderStatusID` (*Paid*) |

The status change is recorded in the order's status history under the user who made the request that confirmed the
payment: the buyer (callback) or the anonymous user (webhook).

## Several gateways

You can tick more than one gateway in the event, or *Any*. Then the kernel shows its gateway choice page
(`design:workflow/selectgateway.tpl`) before the redirect, and the buyer picks one. exppaystack only handles the
orders that chose Paystack: its pages work only for an order whose payment object has the type `Paystack`.

## Where the buyer ends up

After a confirmed payment the callback redirects to the order's link as the kernel builds it, from
`shop.ini [OrderViewSettings] OrderLinkView`:

```ini
# settings/override/shop.ini.append.php
[OrderViewSettings]
# the signed, permanent receipt: opens for anyone who has its address, so buyers without an account see it too
OrderLinkView=orderreceipt
```

With the default `orderview`, the buyer goes to `shop/orderview/<order id>`, which checks access; a buyer who
checked out without an account may be refused there. For shops that sell to guests, `orderreceipt` is the better
choice.

## Anonymous buyers

Buyers without an account can pay. `paystack/pay` accepts an anonymous buyer when the order belongs to the anonymous
user and the current session's basket is the one of this order (the kernel attaches the basket to its temporary order,
or the order carries a copy of the basket's product collection). Someone else's session, or a buyer whose session
expired, is sent to the basket instead. The order e-mail address (from the account form) is the e-mail Paystack
receives.

## Turning payments off for a while

Point the trigger at *No workflow* in *Setup > Triggers*. Checkouts then complete without payment, exactly as before
the extension was installed. To refuse orders instead, keep the trigger and empty `PublicKey`: the payment page then
says "Online payment is not set up yet. Please contact us to pay this order." and the order stays waiting.
