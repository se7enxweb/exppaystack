<?php
/**
 * paystack/pay/<order id>: the inline Paystack checkout of an order the kernel's payment workflow sent here.
 * Shown only to the order's own buyer and only while the order waits for a Paystack payment.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

$module = $Params['Module'];
$orderID = (int)$Params['OrderID'];
$order = $orderID ? eZOrder::fetch( $orderID ) : null;

$user = eZUser::currentUser();
$ownOrder = $order instanceof eZOrder && (int)$order->attribute( 'user_id' ) === (int)$user->attribute( 'contentobject_id' );
if ( $ownOrder && !$user->isRegistered() )
{
    // An anonymous buyer: the order must be the one of this session's basket. The kernel's checkout attaches the
    // basket to its temporary order (order_id); the order itself keeps a copy of the basket's product collection.
    $basket = eZBasket::currentBasket();
    $ownOrder = $basket instanceof eZBasket
        && ( (int)$basket->attribute( 'order_id' ) === $orderID
             || (int)$basket->attribute( 'productcollection_id' ) === (int)$order->attribute( 'productcollection_id' ) );
}
if ( !$ownOrder || !expPaystackPayment::isAwaitingPayment( $orderID ) )
{
    eZLog::write( "paystack/pay/$orderID refused: own=" . (int)$ownOrder . ' awaiting=' . (int)expPaystackPayment::isAwaitingPayment( $orderID )
                  . ' user=' . (int)$user->attribute( 'contentobject_id' ), 'expPaystack.log' );
    return $module->redirectTo( '/shop/basket' );
}

$ini = eZINI::instance( 'paystack.ini' );
$account = $order->attribute( 'account_information' );
$email = is_array( $account ) && !empty( $account['email'] ) ? $account['email'] : $user->attribute( 'email' );

$tpl = eZTemplate::factory();
$tpl->setVariable( 'order', $order );
$tpl->setVariable( 'public_key', (string)$ini->variable( 'PaystackSettings', 'PublicKey' ) );
$tpl->setVariable( 'inline_script', (string)$ini->variable( 'PaystackSettings', 'InlineScriptURL' ) );
$tpl->setVariable( 'channels', $ini->variable( 'PaystackSettings', 'Channels' ) );
$tpl->setVariable( 'email', (string)$email );
$tpl->setVariable( 'amount', expPaystackPayment::amountInSubunits( $order ) );
$tpl->setVariable( 'currency', expPaystackPayment::orderCurrency( $order ) );
$tpl->setVariable( 'reference', expPaystackPayment::newReference( $orderID ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:paystack/pay.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exppaystack', 'Payment' ) ) );

?>
