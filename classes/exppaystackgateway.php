<?php
/**
 * File containing the expPaystackGateway class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

/**
 * Paystack as a payment gateway of the kernel shop.
 *
 * The kernel's payment workflow event (ezpaymentgateway, on shop/checkout before) runs this gateway. Like every
 * eZRedirectGateway it stores an eZPaymentObject for the order and sends the buyer away: here to paystack/pay,
 * the inline Paystack checkout (cards, M-Pesa). Paystack returns the buyer to
 * paystack/callback (and calls paystack/webhook); both verify the transaction with Paystack's API, approve the
 * payment object, continue the workflow (the kernel then completes the order) and set the order status.
 */
class expPaystackGateway extends eZRedirectGateway
{
    const GATEWAY_TYPE = 'exppaystack';

    public function __construct()
    {
        $this->logger = eZPaymentLogger::CreateForAdd( 'var/log/expPaystack.log' );
    }

    function createPaymentObject( $processID, $orderID )
    {
        return eZPaymentObject::createNew( $processID, $orderID, 'Paystack' );
    }

    function createRedirectionUrl( $process )
    {
        $parameters = $process->attribute( 'parameter_list' );
        $url = 'paystack/pay/' . (int)$parameters['order_id'];
        eZURI::transformURI( $url );
        return $url;
    }
}

eZPaymentGatewayType::registerGateway( expPaystackGateway::GATEWAY_TYPE, 'expPaystackGateway', 'Paystack (cards, M-Pesa)' );

?>
