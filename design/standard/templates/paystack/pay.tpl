{* paystack/pay: the inline Paystack checkout of an order (cards, M-Pesa). The page opens Paystack's popup;
   Paystack then sends the buyer to paystack/callback, which verifies the payment with Paystack's API. *}
<div class="exp-paystack">
    <div class="attribute-header"><h1 class="long">Secure payment</h1></div>
    {* the same step list as the kernel shop views (shop/basket, userregister, confirmorder), so the design styles it alike *}
    <div class="shop-basket">
    <ul>
        <li>1. {"Shopping cart"|i18n("design/ezwebin/shop/basket")}</li>
        <li>2. {"Account information"|i18n("design/ezwebin/shop/basket")}</li>
        <li>3. {"Confirm order"|i18n("design/ezwebin/shop/basket")}</li>
        <li class="selected">4. {"Payment"|i18n("design/ezwebin/shop/basket")}</li>
        <li>5. {"Order receipt"|i18n("design/ezwebin/shop/basket")}</li>
    </ul>
    </div>
    <p>Total to pay
       <strong>{$currency|wash} {$order.total_inc_vat|l10n( 'number' )}</strong></p>
    <p>Pay by card or M-Pesa in Paystack's secure window. The order is confirmed as soon as Paystack confirms the payment.</p>
    {if $public_key|eq( '' )}
        <p class="message-warning">Online payment is not set up yet. Please contact us to pay this order.</p>
    {else}
    <div class="buttonblock">
        <button type="button" class="defaultbutton" id="exp-paystack-pay"
                data-key="{$public_key|wash}" data-email="{$email|wash}" data-amount="{$amount}"
                data-currency="{$currency|wash}" data-reference="{$reference|wash}" data-order="{$order.id}"
                data-channels="{$channels|implode( ',' )|wash}"
                data-callback={concat( 'paystack/callback?reference=', $reference )|ezurl( 'double', 'full' )}>Pay now</button>
        <a class="button" href={"shop/basket"|ezurl}>Back to the basket</a>
    </div>
    <p class="exp-paystack-status" id="exp-paystack-status" role="status" aria-live="polite"></p>
    <script src="{$inline_script|wash}"></script>
    <script src={"javascript/exppaystack.js"|ezdesign}></script>
    {/if}
</div>
