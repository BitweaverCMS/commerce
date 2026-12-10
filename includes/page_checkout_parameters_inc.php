<?php

global $gBitThemes;
$gBitThemes->loadJavascript(CONFIG_PKG_PATH.'themes/bootstrap/bootstrap-datepicker/js/bootstrap-datepicker.js', FALSE, 600, TRUE, FALSE);
$gBitThemes->loadCss(CONFIG_PKG_PATH.'themes/bootstrap/bootstrap-datepicker/css/bootstrap-datepicker3.css', TRUE, 300, TRUE, FALSE, FALSE);

if (DISPLAY_CONDITIONS_ON_CHECKOUT == 'true') {
	if (!isset($_POST['conditions']) || ($_POST['conditions'] != '1')) {
		$messageStack->add_session('checkout_payment', ERROR_CONDITIONS_NOT_ACCEPTED, 'error');
	}
}


foreach( array( 'comments', 'deadline_date' ) as $formKey ) {
	// In Christmas Mode the deadline comes only from the Christmas choice below; checkout shows no deadline box.
	if( !empty( $_POST[$formKey] ) && !( $formKey == 'deadline_date' && CommerceShoppingCart::isChristmasMode() ) ) {
		$_SESSION[$formKey] = zen_db_prepare_input($_POST[$formKey]);
	}
}

// Christmas Mode (CommerceShoppingCart::isChristmasMode), one of three choices:
//   before = by the deliver-by date (CHRISTMAS_MODE_DELIVER_BY), no fee; deadline_date = that date.
//   rush   = a customer date before CHRISTMAS_MODE_RUSH_BEFORE; deadline_date = that date, and with
//            CHRISTMAS_MODE_FEE=expedite the Expedited Processing fee (ot_expedite).
//   after  = no deadline, no fee.
// After CHRISTMAS_MODE_LAST_ORDER (phase 'closed') there is no choice: every order is after, with no deadline.
global $gCommerceSystem, $gBitCustomer, $gBitSmarty, $currencies;
$christmasMode = CommerceShoppingCart::isChristmasMode();
if( $christmasMode ) {
	$christmasPhase = CommerceShoppingCart::getChristmasPhase();
	$christmasExpediteOff = CommerceShoppingCart::isChristmasExpediteOff();
	$christmasDeliverBy = CommerceShoppingCart::getChristmasDeliverBy();
	$christmasRushBefore = CommerceShoppingCart::getChristmasRushBefore();
	$christmasFee = CommerceShoppingCart::getChristmasFee();
	// Rush is offered before the cutoff, and with the expedite fee only for a cart the fee applies to.
	$christmasRushOpen = CommerceShoppingCart::isChristmasRushOffered();
	$christmasRushNotExpeditable = !$christmasRushOpen && $christmasPhase == 'open' && date( 'Y-m-d' ) < $christmasRushBefore && !( $christmasFee == 'expedite' && $christmasExpediteOff );
	$christmasExpedite = $christmasFee == 'expedite' && !$christmasExpediteOff && $gCommerceSystem->isConfigActive( 'MODULE_ORDER_TOTAL_EXPEDITE_STATUS' ) && $gBitCustomer->mCart->isExpeditable();
	$postedChristmas = BitBase::getParameter( $_POST, 'christmas_delivery' );
	if( $christmasPhase == 'closed' ) {
		$_SESSION['christmas_delivery'] = 'after';
		unset( $_SESSION['deadline_date'] );
		if( $christmasExpediteOff ) {
			$_SESSION['ot_expedite'] = 0;
		}
	} elseif( in_array( $postedChristmas, array( 'before', 'rush', 'after' ), TRUE ) ) {
		$_SESSION['christmas_delivery'] = $postedChristmas;
		if( $postedChristmas == 'before' ) {
			$_SESSION['deadline_date'] = $christmasDeliverBy;
		} elseif( $postedChristmas == 'rush' ) {
			// Kept only when it is today or later and before the rush cutoff; verifyDeadline() reports anything else.
			$postedDate = strtotime( (string)BitBase::getParameter( $_POST, 'christmas_rush_date', '' ) );
			if( $postedDate && date( 'Y-m-d', $postedDate ) >= date( 'Y-m-d' ) && date( 'Y-m-d', $postedDate ) < $christmasRushBefore ) {
				$_SESSION['deadline_date'] = date( 'Y-m-d', $postedDate );
			} else {
				unset( $_SESSION['deadline_date'] );
			}
		} else {
			unset( $_SESSION['deadline_date'] );
		}
		if( $christmasFee == 'expedite' ) {
			$_SESSION['ot_expedite'] = ($postedChristmas == 'rush' && $christmasExpedite) ? 1 : 0;
		}
	}
	$christmasFeeLabel = '';
	if( $christmasExpedite && defined( 'MODULE_ORDER_TOTAL_EXPEDITE_ORDER_FEE' ) ) {
		$christmasFeeLabel = strpos( MODULE_ORDER_TOTAL_EXPEDITE_ORDER_FEE, '%' ) ? MODULE_ORDER_TOTAL_EXPEDITE_ORDER_FEE : $currencies->format( MODULE_ORDER_TOTAL_EXPEDITE_ORDER_FEE );
	}
	$gBitSmarty->assign( 'christmasPhase', $christmasPhase );
	$gBitSmarty->assign( 'christmasExpediteOff', $christmasExpediteOff );
	$gBitSmarty->assign( 'christmasDeliverBy', $christmasDeliverBy );
	$gBitSmarty->assign( 'christmasRushBefore', $christmasRushBefore );
	$gBitSmarty->assign( 'christmasRushLast', date( 'Y-m-d', strtotime( $christmasRushBefore.' -1 day' ) ) );
	$gBitSmarty->assign( 'christmasRushOpen', $christmasRushOpen );
	$gBitSmarty->assign( 'christmasRushNotExpeditable', $christmasRushNotExpeditable );
	$gBitSmarty->assign( 'christmasRushDate', BitBase::getParameter( $_SESSION, 'christmas_delivery' ) == 'rush' ? BitBase::getParameter( $_SESSION, 'deadline_date' ) : '' );
	$gBitSmarty->assign( 'christmasFeeLabel', $christmasFeeLabel );
	// No preselected choice on the shipping step: the customer picks it fresh each checkout (kept only when the
	// page is shown again after an error). Later steps show the choice made.
	$gBitSmarty->assign( 'christmasDelivery', BitBase::getParameter( $_REQUEST, 'main_page' ) == 'checkout_shipping' ? (string)$postedChristmas : BitBase::getParameter( $_SESSION, 'christmas_delivery' ) );
	// Arrival estimates of the shipping chosen so far; the shipping step reads them from the quote radios instead.
	$christmasShipping = BitBase::getParameter( $_SESSION, 'shipping' );
	$christmasShipping = is_array( $christmasShipping ) ? $christmasShipping : array();
	$gBitSmarty->assign( 'christmasShipArrival', substr( (string)BitBase::getParameter( $christmasShipping, 'delivery_date', '' ), 0, 10 ) );
	$gBitSmarty->assign( 'christmasShipRushArrival', (string)BitBase::getParameter( $christmasShipping, 'rush_delivery_date', '' ) );
}
$gBitSmarty->assign( 'christmasMode', $christmasMode );
