<?php
/**
 * File containing the expPaystackPayment class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exppaystack
 */

/**
 * The Paystack side of a kernel shop order: the amount and reference of the checkout, the verification of a
 * transaction with Paystack's API and, when it is paid, the approval of the kernel payment object.
 *
 * Built on the kernel's eZPaymentCallbackChecker (order and payment object lookup, amount and currency checks,
 * approval and the continuation of the payment workflow), as the kernel's other gateways are.
 */
class expPaystackPayment extends eZPaymentCallbackChecker
{
    public function __construct()
    {
        parent::__construct( 'paystack.ini' );
        $this->logger = eZPaymentLogger::CreateForAdd( 'var/log/expPaystack.log' );
    }

    /** The order's amount in the smallest unit of its currency (cents), as Paystack counts it. */
    static function amountInSubunits( eZOrder $order )
    {
        return (int)round( (float)$order->attribute( 'total_inc_vat' ) * 100 );
    }

    static function orderCurrency( eZOrder $order )
    {
        $currency = (string)$order->productCollection()->attribute( 'currency_code' );
        if ( $currency === '' )
        {
            $currency = (string)eZINI::instance( 'shop.ini' )->variable( 'CurrencySettings', 'PreferredCurrency' );
        }
        return strtoupper( $currency );
    }

    /** A new transaction reference for the order: <prefix>-<order id>-<random>. */
    static function newReference( $orderID )
    {
        $prefix = preg_replace( '/[^A-Za-z0-9]/', '', (string)eZINI::instance( 'paystack.ini' )->variable( 'PaystackSettings', 'ReferencePrefix' ) );
        return ( $prefix !== '' ? $prefix : 'EXP' ) . '-' . (int)$orderID . '-' . bin2hex( random_bytes( 6 ) );
    }

    /** The order id a reference was made for, or 0. */
    static function orderIDFromReference( $reference )
    {
        return preg_match( '/^[A-Za-z0-9]+-(\d+)-[0-9a-f]{12}$/', (string)$reference, $m ) ? (int)$m[1] : 0;
    }

    /** The secret key, read from its file; never logged or shown. */
    static function secretKey()
    {
        $file = (string)eZINI::instance( 'paystack.ini' )->variable( 'PaystackSettings', 'SecretKeyFile' );
        $key = ( $file !== '' && is_readable( $file ) ) ? trim( (string)file_get_contents( $file ) ) : '';
        return $key;
    }

    /**
     * Whether the order is waiting for this gateway: it has an unapproved kernel payment object of type
     * Paystack. The checkout page and the confirmation work only for such an order.
     */
    static function isAwaitingPayment( $orderID )
    {
        $payment = eZPaymentObject::fetchByOrderID( (int)$orderID );
        return $payment instanceof eZPaymentObject
            && $payment->attribute( 'payment_string' ) === 'Paystack'
            && !$payment->approved();
    }

    /**
     * Whether the checkout of the order was completed: the order is no longer temporary and no payment object
     * waits for it any more (the kernel removes it when the payment workflow ends). Whatever its status is now,
     * an editor may have moved it on since. confirm() still asks Paystack before it treats such an order as
     * paid with a given reference.
     */
    static function isPaidOrder( $orderID )
    {
        $order = eZOrder::fetch( (int)$orderID );
        return $order instanceof eZOrder
            && !$order->attribute( 'is_temporary' )
            && !( eZPaymentObject::fetchByOrderID( (int)$orderID ) instanceof eZPaymentObject );
    }

    /**
     * Whether Paystack's transaction data is a successful payment of exactly this order with this reference:
     * status success, the reference, the order id in the metadata, the amount in subunits and the currency.
     * Logs the reason when it is not.
     */
    function transactionMatches( array $data, $reference, eZOrder $order )
    {
        $orderID = (int)$order->attribute( 'id' );
        $metaOrder = isset( $data['metadata']['order_id'] ) ? (int)$data['metadata']['order_id'] : 0;
        $paid = isset( $data['status'] ) && $data['status'] === 'success';
        $amountOK = isset( $data['amount'] ) && (int)$data['amount'] === self::amountInSubunits( $order );
        $currencyOK = isset( $data['currency'] ) && strtoupper( (string)$data['currency'] ) === self::orderCurrency( $order );
        $referenceOK = !isset( $data['reference'] ) || $data['reference'] === $reference;
        if ( $paid && $metaOrder === $orderID && $amountOK && $currencyOK && $referenceOK )
        {
            return true;
        }
        $this->logger->writeTimedString( "reference $reference: paid=" . (int)$paid . " order=" . (int)( $metaOrder === $orderID )
                                         . " amount=" . (int)$amountOK . " currency=" . (int)$currencyOK
                                         . " reference=" . (int)$referenceOK, 'confirm refused' );
        return false;
    }

    /**
     * Asks Paystack for the transaction. Returns its data array, or null when Paystack does not know it or
     * cannot be reached.
     */
    function verifyTransaction( $reference )
    {
        $ini = eZINI::instance( 'paystack.ini' );
        $secret = self::secretKey();
        if ( $secret === '' )
        {
            $this->logger->writeTimedString( 'no secret key (SecretKeyFile)', 'verifyTransaction failed' );
            return null;
        }
        $url = rtrim( (string)$ini->variable( 'PaystackSettings', 'ApiBaseURL' ), '/' )
             . '/transaction/verify/' . rawurlencode( $reference );
        $curl = curl_init( $url );
        curl_setopt_array( $curl, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array( 'Authorization: Bearer ' . $secret, 'Accept: application/json' ),
            CURLOPT_TIMEOUT => (int)$ini->variable( 'PaystackSettings', 'Timeout' ) ?: 20,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ) );
        $body = curl_exec( $curl );
        $status = (int)curl_getinfo( $curl, CURLINFO_HTTP_CODE );
        curl_close( $curl );
        $answer = is_string( $body ) ? json_decode( $body, true ) : null;
        if ( $status !== 200 || !is_array( $answer ) || empty( $answer['status'] ) || !isset( $answer['data'] ) || !is_array( $answer['data'] ) )
        {
            $this->logger->writeTimedString( "reference $reference: HTTP $status", 'verifyTransaction failed' );
            return null;
        }
        return $answer['data'];
    }

    /**
     * Confirms the payment of a reference: verifies it with Paystack, checks that it is the order's (metadata,
     * amount, currency) and paid, approves the kernel payment object, continues the payment workflow (which
     * completes the order) and sets the order status. Returns the order id on success (also when it was
     * already confirmed), 0 otherwise.
     *
     * Every call asks Paystack, also for an order that is already complete (the callback reloaded, or the
     * webhook came first): the caller sends the buyer on to the order's receipt, so a made-up reference with
     * the right order id must never pass on the order id alone.
     */
    function confirm( $reference )
    {
        $orderID = self::orderIDFromReference( $reference );
        if ( !$orderID )
        {
            $this->logger->writeTimedString( "reference $reference: not a reference of this gateway", 'confirm failed' );
            return 0;
        }
        $completed = self::isPaidOrder( $orderID );
        if ( !$completed && !$this->setupOrderAndPaymentObject( $orderID ) )
        {
            $this->logger->writeTimedString( "reference $reference: no order waiting", 'confirm failed' );
            return 0;
        }
        $order = $completed ? eZOrder::fetch( $orderID ) : $this->order;
        if ( !$order instanceof eZOrder )
        {
            return 0;
        }
        $data = $this->verifyTransaction( $reference );
        if ( $data === null || !$this->transactionMatches( $data, $reference, $order ) )
        {
            return 0;
        }
        if ( $completed || $this->paymentObject->approved() )
        {
            // Confirmed before: the kernel completed the order (or is completing it) already. Logged, so a second
            // successful payment of the same order under another reference can be found and refunded.
            $this->logger->writeTimedString( "reference $reference: order $orderID was confirmed before", 'confirm' );
            return $orderID;
        }

        // The callback and the webhook often arrive together, and each waited for Paystack's answer above: read
        // the payment object again, so the one that comes second does not continue the workflow a second time
        $fresh = eZPaymentObject::fetchByOrderID( $orderID );
        if ( !$fresh instanceof eZPaymentObject || $fresh->approved() )
        {
            $this->logger->writeTimedString( "reference $reference: order $orderID was confirmed meanwhile", 'confirm' );
            return $orderID;
        }
        $this->paymentObject = $fresh;

        $this->approvePayment( true );

        $statusID = (int)$this->ini->variable( 'OrderSettings', 'PaymentMadeOrderStatusID' );
        $order = eZOrder::fetch( $orderID );
        if ( $statusID > 0 && $order instanceof eZOrder && !$order->attribute( 'is_temporary' ) )
        {
            $order->modifyStatus( $statusID );
        }
        $this->logger->writeTimedString( "reference $reference: order $orderID paid", 'confirm' );
        return $orderID;
    }
}

?>
