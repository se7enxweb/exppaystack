<?php /* #?ini charset="utf-8"?

# The views of the Paystack gateway check the order themselves: the checkout page only for the order's own
# buyer, the callback and the webhook only with a payment Paystack confirms (API verify, webhook signature).
[RoleSettings]
PolicyOmitList[]=paystack/pay
PolicyOmitList[]=paystack/callback
PolicyOmitList[]=paystack/webhook

*/ ?>
