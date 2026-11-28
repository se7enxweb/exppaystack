<?php
/**
 * The views of the Paystack payment gateway: the inline checkout of an order waiting for payment, the
 * buyer's return from Paystack and Paystack's webhook. Not a shop module: the shop is the kernel's.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

$Module = array( 'name' => 'Paystack payment gateway' );

$ViewList = array();
$ViewList['pay'] = array(
    'script' => 'pay.php',
    'params' => array( 'OrderID' ) );
$ViewList['callback'] = array(
    'script' => 'callback.php',
    'params' => array() );
$ViewList['webhook'] = array(
    'script' => 'webhook.php',
    'params' => array() );

$FunctionList = array();

?>
