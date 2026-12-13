<?php
// +----------------------------------------------------------------------+
// | bitcommerce,	http://www.bitcommerce.org                            |
// +----------------------------------------------------------------------+
// | Copyright (c) 2013 bitcommerce.org                                   |
// | This source file is subject to version 3.0 of the GPL license        |
// | Portions Copyrigth (c) 2005 http://www.zen-cart.com                  |
// | Portions Copyright (c) 2003 osCommerce                               |
// +----------------------------------------------------------------------+

if ($gBitCustomer->mCart->count_contents() <= 0) {
	// if there is nothing in the customers cart, redirect them to the shopping cart page
	zen_redirect(zen_href_link(FILENAME_SHOPPING_CART));
} elseif( !$gBitUser->isRegistered() ) {
	// if the customer is not logged on, redirect them to the login page
	$_SESSION['navigation']->set_snapshot(array('mode' => 'SSL', 'page' => FILENAME_CHECKOUT_PAYMENT));
	zen_redirect(FILENAME_LOGIN);
} elseif( empty( $_SESSION['shipping'] ) && !($gBitCustomer->mCart->get_content_type() == 'virtual' || BitBase::getParameter( $_SESSION, 'shipping_quote' ) == 'free_free') ) {
	// if no shipping method has been selected, redirect the customer to the shipping method selection page
	zen_redirect(zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL'));
} elseif( !$gBitCustomer->mCart->verifyCheckout() ) {
	// Stock Check and more....
	$messageStack->add('header', 'Please update your order ...', 'error');
	zen_redirect(zen_href_link(FILENAME_SHOPPING_CART));
}

require_once( BITCOMMERCE_PKG_INCLUDE_PATH.'page_checkout_parameters_inc.php' );

if( !$gBitCustomer->mCart->verifyDeadline( $_SESSION ) ) {
	foreach( $gBitCustomer->mCart->mErrors['deadline'] as $deadlineError ) {
		$messageStack->add_session( 'checkout_payment', $deadlineError, 'error' );
	}
	zen_redirect( zen_href_link( FILENAME_CHECKOUT_PAYMENT, '', 'SSL' ) );
}

require_once(BITCOMMERCE_PKG_CLASS_PATH.'CommerceOrder.php');
global $gBitCustomer;
$quoteOrder = CommerceOrder::orderFromCart( $gBitCustomer->mCart, $_SESSION );
if( !empty( $quoteOrder->mErrors['shipping'] ) ) {
	zen_redirect(zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL'));
}

// load the before_process function from the payment modules
if( !$quoteOrder->process( $_REQUEST, $_SESSION ) ) {
	if( !empty( $quoteOrder->mErrors['shipping'] ) ) {
		zen_redirect(zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL'));
	}
	zen_redirect(zen_href_link(FILENAME_CHECKOUT_PAYMENT, NULL, 'SSL', true, false));
}

// Packages record choices made on the confirmation page (commerce_checkout_confirmation_tpl).
$checkoutServiceHash = array( 'request' => $_REQUEST );
$quoteOrder->invokeOrderServices( 'commerce_checkout_process_function', $checkoutServiceHash );

$gBitCustomer->mCart->reset(true);

$quoteOrder->otClearPosts( $_SESSION );

// unregister session variables used during checkout
foreach( array( 'sendto', 'billto', 'shipping', 'payment', 'payment_wallet', 'comments', 'christmas_delivery' ) as $key ) {
	if( isset( $_SESSION[$key] ) ) {
		unset( $_SESSION[$key] );
	}
}

unset( $_SESSION['orders_id'] );

zen_redirect(zen_href_link(FILENAME_CHECKOUT_SUCCESS, '', 'SSL'));

