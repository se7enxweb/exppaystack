{* paystack/callback when Paystack did not confirm the payment *}
<div class="exp-paystack">
    <div class="attribute-header"><h1 class="long">Payment not confirmed</h1></div>
    <p class="message-warning">Paystack has not confirmed this payment, so the order is not complete. No money is
       taken for an unconfirmed payment. You can try again from your basket, or contact us.</p>
    <div class="buttonblock">
        {if $order_id}<a class="defaultbutton" href={concat( 'paystack/pay/', $order_id )|ezurl}>Try again</a>{/if}
        <a class="button" href={"shop/basket"|ezurl}>Back to the basket</a>
    </div>
</div>
