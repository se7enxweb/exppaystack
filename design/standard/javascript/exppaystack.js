/* Paystack inline checkout of the exppaystack gateway (paystack/pay). Opens Paystack's popup with the order's
   amount and reference; on success the buyer goes to paystack/callback, where the server verifies the payment. */
(function () {
    var button = document.getElementById('exp-paystack-pay');
    var status = document.getElementById('exp-paystack-status');
    if (!button) { return; }
    function say(text) { if (status) { status.textContent = text; } }
    button.addEventListener('click', function () {
        if (typeof PaystackPop === 'undefined') { say('The payment window could not be loaded. Please reload the page.'); return; }
        var d = button.dataset;
        var handler = PaystackPop.setup({
            key: d.key,
            email: d.email,
            amount: parseInt(d.amount, 10),
            currency: d.currency,
            ref: d.reference,
            channels: d.channels ? d.channels.split(',') : undefined,
            metadata: { order_id: parseInt(d.order, 10) },
            callback: function () { say('Payment received, confirming…'); window.location.href = d.callback; },
            onClose: function () { say('The payment window was closed. You can pay again with the button.'); }
        });
        handler.openIframe();
    });
})();
