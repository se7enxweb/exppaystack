<?php
/**
 * paystack/callback?reference=<reference>: where Paystack's inline checkout (and its hosted page) sends the
 * buyer back. The payment is confirmed only when Paystack's API says so; then the kernel completes the order.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

$module = $Params['Module'];
$http = eZHTTPTool::instance();
$reference = $http->hasGetVariable( 'reference' ) ? (string)$http->getVariable( 'reference' )
           : ( $http->hasGetVariable( 'trxref' ) ? (string)$http->getVariable( 'trxref' ) : '' );

$payment = new expPaystackPayment();
$orderID = expPaystackPayment::orderIDFromReference( $reference ) ? $payment->confirm( $reference ) : 0;
if ( $orderID )
{
    // Where the kernel links an order: its receipt or the order view (shop.ini [OrderViewSettings] OrderLinkView)
    $order = eZOrder::fetch( $orderID );
    $target = $order instanceof eZOrder && method_exists( $order, 'linkURL' ) ? (string)$order->linkURL() : '';
    return $module->redirectTo( '/' . ltrim( $target !== '' ? $target : 'shop/orderview/' . $orderID, '/' ) );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'order_id', expPaystackPayment::orderIDFromReference( $reference ) );
$Result = array();
$Result['content'] = $tpl->fetch( 'design:paystack/failed.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exppaystack', 'Payment' ) ) );

?>
