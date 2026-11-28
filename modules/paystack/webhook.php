<?php
/**
 * paystack/webhook: Paystack's server-to-server notice. Accepted only with a valid x-paystack-signature
 * (HMAC SHA-512 of the body with the secret key); a charge.success is confirmed like the callback does, with
 * Paystack's API, so a buyer who closes the window after paying still gets the order.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

$body = (string)file_get_contents( 'php://input' );
$signature = isset( $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ) ? (string)$_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] : '';
$secret = expPaystackPayment::secretKey();

$status = 400;
if ( $_SERVER['REQUEST_METHOD'] === 'POST' && $secret !== '' && $signature !== ''
     && hash_equals( hash_hmac( 'sha512', $body, $secret ), strtolower( $signature ) ) )
{
    $event = json_decode( $body, true );
    $status = 200;
    if ( is_array( $event ) && ( $event['event'] ?? '' ) === 'charge.success' && isset( $event['data']['reference'] ) )
    {
        $payment = new expPaystackPayment();
        $payment->confirm( (string)$event['data']['reference'] );
    }
}

header( $status === 200 ? 'HTTP/1.1 200 OK' : 'HTTP/1.1 400 Bad Request' );
header( 'Content-Type: text/plain' );
echo $status === 200 ? 'ok' : 'refused';
eZExecution::cleanExit();

?>
