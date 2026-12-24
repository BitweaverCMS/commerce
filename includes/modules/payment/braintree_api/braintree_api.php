<?php
/**
 * @package bitcommerce
 * @author spiderr <spiderr@bitweaver.org>
 *
 * Copyright (c) 2020 bitweaver.org
 * Portions Copyright (c) 2019 Zen Cart									|
 * All Rights Reserved. See below for details and a complete list of authors.
 * This source file is subject to the GNU GENERAL PUBLIC LICENSE. See http://www.gnu.org/licenses/gpl.html for details
 *
 * Documentation from https://developer.paypal.com/docs/classic/payflow/integration-guide/
 */

require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommercePluginPaymentCardBase.php' );

class braintree_api extends CommercePluginPaymentCardBase {

	// Module revision shown in the admin title. It belongs to the code, so it is not a stored setting.
	const VERSION = '2.0';

    var $enableDebugging = false;
    var $order_pending_status = 1;
    var $_logLevel = 0;

	var $mCurrencySupport = array();

    /**
     * this module collects card-info onsite
     */
    var $collectsCardDataOnsite = TRUE;

	var $cards = array();

	// Wallet tender chosen for this payment: 'applepay', 'googlepay', or empty for a typed card.
	var $payment_wallet = NULL;

    /**
     * class constructor
     */

	public function __construct() {
		parent::__construct();
		$this->adminTitle = tra( 'Braintree' ); // Payment module title in Admin
		$this->description = tra( 'Process credit cards with the Braintree payment gateway.' );

		if( $this->isEnabled() ) {
			global $gBitUser;

			require_once( __DIR__ . DIRECTORY_SEPARATOR . 'lib/Braintree.php');

			include_once(zen_get_file_directory(DIR_FS_CATALOG . DIR_WS_LANGUAGES . 'en/modules/payment/', $this->code.'.php', 'false'));


			// Set the title & description text based on the mode we're in
			if( $gBitUser->isAdmin() ) {
				$this->adminTitle .= ' (rev' . self::VERSION . ')';
				if ($this->getModuleConfigValue( '_SERVER' ) == 'sandbox') {
					$this->title .= '<strong><span class="alert"> (sandbox active)</span></strong>';
				}
				if ($this->getModuleConfigValue( '_DEBUGGING' ) == 'Log File' || $this->getModuleConfigValue( '_DEBUGGING' ) == 'Log and Email') {
					$this->title .= '<strong> (Debug)</strong>';
				}
				if (!function_exists('curl_init')) {
					$this->title .= '<strong><span class="alert"> CURL NOT FOUND. Cannot Use.</span></strong>';
				}
			}

			if ((!defined('BRAINTREE_OVERRIDE_CURL_WARNING') || (defined('BRAINTREE_OVERRIDE_CURL_WARNING') && BRAINTREE_OVERRIDE_CURL_WARNING != 'True')) && !function_exists('curl_init'))
				$this->enabled = false;

			$this->enableDebugging = ($this->getModuleConfigValue( '_DEBUGGING' ) == 'Log File' || $this->getModuleConfigValue( '_DEBUGGING' ) == 'Log and Email');
			$this->emailAlerts = ($this->getModuleConfigValue( '_DEBUGGING' ) == 'Log and Email');
			$this->sort_order = $this->getModuleConfigValue( '_SORT_ORDER' );
			$this->order_pending_status = $this->getModuleConfigValue( '_ORDER_PENDING_STATUS_ID' );

			$this->zone = (int) $this->getModuleConfigValue( '_ZONE' );

			// debug setup
			if (!defined('DIR_FS_LOGS')) {
				$log_dir = 'cache/';
			} else {
				$log_dir = DIR_FS_LOGS;
			}

			if (!@is_writable($log_dir))
				$log_dir = DIR_FS_CATALOG . $log_dir;
			if (!@is_writable($log_dir))
				$log_dir = DIR_FS_SQL_CACHE;
			// Regular mode:
			if ($this->enableDebugging)
				$this->_logLevel = 2;
			// DEV MODE:
			if (defined('BRAINTREE_DEV_MODE') && BRAINTREE_DEV_MODE == 'true')
				$this->_logLevel = 3;

			$this->mCurrencySupport = array();
			if( $currencyList = $this->getModuleConfigValue( '_FOREIGN_CURRENCIES' ) ) {
				if( $currencyHash = explode( ',', $currencyList ) ) {
					foreach( $currencyHash as $currencyPair ) {
						list( $merchId, $currencyCode ) = explode( ':', $currencyPair );
						$this->mCurrencySupport[$currencyCode] = $merchId;
					}
				}
			}
			if( ($defaultMerchId = $this->getModuleConfigValue( '_DEFAULT_MERCHANT_ACCOUNT_ID' )) && ($defaultCurrency = $this->getModuleConfigValue( '_DEFAULT_CURRENCY' )) ) {
				$this->mCurrencySupport[$defaultCurrency] = $defaultMerchId;
			}
		}
    }

    /**
     *  Validate the credit card information via javascript (Number, Owner, and CVV Lengths)
     */
    function javascript_validation() {
        return '  if(payment_value == "' . $this->code . '") {' . "\n" .
                '    var payment_owner = document.checkout_payment.payment_owner.value;' . "\n" .
                '    var payment_number = document.checkout_payment.payment_number.value;' . "\n" .
                '    var cc_checkcode = document.checkout_payment.payment_cvv.value;' . "\n" .
                '    if(payment_owner == "" || eval(payment_owner.length) < ' . CC_OWNER_MIN_LENGTH . ') {' . "\n" .
                '      error = 1;' . "\n" .
                '      jQuery(\'[name="payment_owner"]\').addClass("missing");' . "\n" .
                '      jQuery(\'[name="payment_owner"]\').after(\' <span class="alert validation">\' + \'' . addslashes(nl2br(stripslashes(str_replace('\\n', '', $this->getModuleConfigValue( '_TEXT_JS_CC_OWNER' ))))) . '\' + \'</span>\');' . "\n" .
                '    }' . "\n" .
                '    if(payment_number == "" || payment_number.length < ' . CC_NUMBER_MIN_LENGTH . ') {' . "\n" .
                '      error = 1;' . "\n" .
                '      jQuery(\'[name="payment_number"]\').addClass("missing");' . "\n" .
                '      jQuery(\'[name="payment_number"]\').after(\' <span class="alert validation">\' + \'' . addslashes(nl2br(stripslashes(str_replace('\\n', '', $this->getModuleConfigValue( '_TEXT_JS_CC_NUMBER' ))))) . '\' + \'</span>\');' . "\n" .
                '    }' . "\n" .
                '    var cc_isamex = /^3[47]/.test(payment_number.replace(/\\D/g, ""));' . "\n" .
                '    if(document.checkout_payment.payment_cvv.disabled == false && !(cc_isamex ? /^[0-9]{4}$/ : /^[0-9]{3}$/).test(cc_checkcode)) {' . "\n" .
                '      jQuery(\'[name="payment_cvv"]\').addClass("missing");' . "\n" .
                '      jQuery(\'[name="payment_cvv"]\').after(\' <span class="alert validation">\' + (cc_isamex ? \'' . addslashes( tra( 'Enter the 4 digit code on the front of the card.' ) ) . '\' : \'' . addslashes( tra( 'Enter the 3 digit code on the back of the card.' ) ) . '\') + \'</span>\');' . "\n" .
                '      error = 1;' . "\n" .
                '    }' . "\n" .
                '  }' . "\n";
    }

    /**
     * Display Credit Card Information Submission Fields on the Checkout Payment Page
     */
    function selection( $pDefaults = array() ) {
        global $order, $gBitUser;

        $this->payment_type_check = 'var value = document.checkout_payment.bt_payment_type.value;' .
                'if(value == "Solo" || value == "Maestro" || value == "Switch") {' .
                '    document.checkout_payment.bt_cc_issue_month.disabled = false;' .
                '    document.checkout_payment.bt_cc_issue_year.disabled = false;' .
                '    document.checkout_payment.payment_cvv.disabled = false;' .
                '    if(document.checkout_payment.bt_cc_issuenumber) document.checkout_payment.bt_cc_issuenumber.disabled = false;' .
                '} else {' .
                '    if(document.checkout_payment.bt_cc_issuenumber) document.checkout_payment.bt_cc_issuenumber.disabled = true;' .
                '    if(document.checkout_payment.bt_cc_issue_month) document.checkout_payment.bt_cc_issue_month.disabled = true;' .
                '    if(document.checkout_payment.bt_cc_issue_year) document.checkout_payment.bt_cc_issue_year.disabled = true;' .
                '    document.checkout_payment.payment_cvv.disabled = false;' .
                '}';
        if (sizeof($this->cards) == 0)
            $this->payment_type_check = '';

        /**
         * since we are processing via the gateway, prepare and display the CC fields
         */
        $expires_month = array();
        $expires_year = array();
        $issue_year = array();

        for ($i = 1; $i < 13; $i++) {
            $expires_month[] = array('id' => sprintf('%02d', $i), 'text' => date('(m) - F', mktime(0, 0, 0, $i, 1, 2000)));
        }

        $today = getdate();

        for ($i = $today['year']; $i < $today['year'] + 15; $i++) {
            $expires_year[] = array('id' => date('y', mktime(0, 0, 0, 1, 1, $i)), 'text' => date('Y', mktime(0, 0, 0, 1, 1, $i)));
        }

        $onFocus = ' onfocus="methodSelect(\'pmt-' . $this->code . '\')"';

		if( !($defaultName = BitBase::getParameter( $_SESSION, 'payment_owner' )) ) {
			if( !empty( $order->billing['firstname'] ) && !empty( $order->billing['lastname'] ) ) {
				$defaultName = $order->billing['firstname'].' '.$order->billing['lastname'];
			} else {
				$defaultName = $gBitUser->getField( 'real_name' );
			}
		}

		$selection = array('id' => $this->code,
						 'module' => $this->title,
						 'fields' => array(
							array(	'title' => tra( 'Name On Card' ),
									'field' => '<div class="row"><div class="col-sm-12">' . zen_draw_input_field('payment_owner', $defaultName, 'id="' . $this->code . '-payment-owner"' . $onFocus . ' autocomplete="off"') . '</div></div>',
							),
							array(	'field' => '<div class="row"><div class="col-xs-8 col-sm-7"><label class="control-label"><i class="fa fal fa-credit-card"></i> '.tra( 'Card Number' ).'</label>' . zen_draw_input_field('payment_number', BitBase::getParameter( $_SESSION, 'payment_number' ), 'id="' . $this->code . '-cc-number" inputmode="numeric" pattern="[0-9\s]{13,19}"' . $onFocus . ' autocomplete="cc-number"', 'tel') . '</div><div class="col-xs-4 col-sm-5"><label class="control-label">' . tra( 'CVC Code' ) . '</label>' . zen_draw_input_field('payment_cvv', BitBase::getParameter( $_SESSION, 'payment_cvv' ), 'size="4" maxlength="4" inputmode="numeric" pattern="[0-9]{3,4}"' . ' id="' . $this->code . '-cc-cvv"' . $onFocus . ' autocomplete="cc-csc"', 'tel')  . '</div></div>',
							),
							array(	'title' => tra( 'Expiration Date' ),
									'field' => '<div class="row"><div class="col-xs-7 col-sm-8 col-md-9">' . zen_draw_pull_down_menu('payment_expires_month', $expires_month, BitBase::getParameter( $_SESSION, 'payment_expires_month', date('m') ), 'id="' . $this->code . '-cc-expires-month" class="input-small" autocomplete="cc-exp-month" ') . '</div><div class="col-xs-5 col-sm-4 col-md-3">' . zen_draw_pull_down_menu('payment_expires_year', $expires_year, substr( BitBase::getParameter( $_SESSION, 'payment_expires_year', (date('Y') + 1) ), -2 ), 'id="' . $this->code . '-cc-expires-year" class="input-small" autocomplete="cc-exp-year" ') . '</div></div>'
							),
						)
					);

		if( !empty( $_SESSION[$this->code.'_error']['name'] ) ) {
			$selection['fields'][0]['error'] = $_SESSION[$this->code.'_error']['name'];
		}

		if( !empty( $_SESSION[$this->code.'_error']['number'] ) ) {
			$selection['fields'][1]['error'] = $_SESSION[$this->code.'_error']['number'];
		} elseif( !empty( $_SESSION[$this->code.'_error']['cvv'] ) ) {
			$selection['fields'][1]['error'] = $_SESSION[$this->code.'_error']['cvv'];
		}

		if( !empty( $_SESSION[$this->code.'_error']['date'] ) ) {
			$selection['fields'][2]['error'] = $_SESSION[$this->code.'_error']['date'];
		}

		// Wallets are offered only where the caller can finish them: TRUE when a page with the wallet pay
		// button follows (checkout), 'inline' when the button belongs on this page in place of its submit.
		if( !empty( $pDefaults['payment_wallets'] ) && ($tenderField = $this->getWalletTenderField( $pDefaults )) ) {
			if( $this->getWalletTender( $_SESSION ) && !empty( $selection['fields'][1]['error'] ) ) {
				// the card rows are hidden while a wallet is chosen, so its error is shown with the choice
				$tenderField['error'] = $selection['fields'][1]['error'];
				unset( $selection['fields'][1]['error'] );
			}
			array_unshift( $selection['fields'], $tenderField );
			$this->loadWalletAssets();
		}

        return $selection;
    }

    /**
     * Display Credit Card Information for review on the Checkout Confirmation Page
     */
	function confirmation( $pPaymentParams ) {

        $confirmation = array('title' => '',
            'fields' => array());

		if( $wallet = $this->getWalletTender( $pPaymentParams ) ) {
			$confirmation['title'] = $this->getWalletTitle( $wallet );
			return $confirmation;
		}

		if( isset( $pPaymentParams['payment_owner'] ) ) {
			$confirmation['fields'][] = array('title' => $this->getModuleConfigValue( '_TEXT_CREDIT_CARD_FIRSTNAME' ), 'field' => $pPaymentParams['payment_owner']);
		}
		if( isset( $pPaymentParams['payment_number'] ) ) {
			$confirmation['fields'][] = array('title' => $this->getModuleConfigValue( '_TEXT_CREDIT_CARD_NUMBER' ), 'field' => substr($pPaymentParams['payment_number'], 0, 4) . str_repeat('X', (strlen($pPaymentParams['payment_number']) - 8)) . substr($pPaymentParams['payment_number'], -4));
		}
		if( isset( $pPaymentParams['payment_expires_month'] ) && isset( $pPaymentParams['payment_expires_year'] ) ) {
			$confirmation['fields'][] = array('title' => $this->getModuleConfigValue( '_TEXT_CREDIT_CARD_EXPIRES' ), 'field' => date('F, Y', mktime(0, 0, 0, $pPaymentParams['payment_expires_month'], 1, $pPaymentParams['payment_expires_year'])));
		}
		if( isset( $pPaymentParams['bt_cc_issuenumber'] ) ) {
			$confirmation['fields'][] = array('title' => $this->getModuleConfigValue( '_TEXT_ISSUE_NUMBER' ), 'field' => $pPaymentParams['bt_cc_issuenumber']);
		}

        return $confirmation;
    }

    /**
     * Prepare the hidden fields comprising the parameters for the Submit button on the checkout confirmation page
     */
	function process_button( $pPaymentParams ) {
        global $order;
        $process_button_string = '';
/*
        $process_button_string .= "\n" . zen_draw_hidden_field('bt_payment_type', $this->getParameter( $pPaymentParams, 'bt_payment_type' )) . "\n" .
                zen_draw_hidden_field('payment_expires_month', $this->getParameter( $pPaymentParams, 'payment_expires_month' )) . "\n" .
                zen_draw_hidden_field('payment_expires_year', $this->getParameter( $pPaymentParams, 'payment_expires_year' )) . "\n" .
                zen_draw_hidden_field('bt_cc_issue_month', $this->getParameter( $pPaymentParams, 'bt_cc_issue_month' )) . "\n" .
                zen_draw_hidden_field('bt_cc_issue_year', $this->getParameter( $pPaymentParams, 'bt_cc_issue_year' )) . "\n" .
                ZEN_draw_hidden_field('bt_cc_issuenumber', $this->getParameter( $pPaymentParams, 'bt_cc_issuenumber' )) . "\n" .
                zen_draw_hidden_field('payment_number', $this->getParameter( $pPaymentParams, 'payment_number' )) . "\n" .
                zen_draw_hidden_field('payment_cvv', $this->getParameter( $pPaymentParams, 'payment_cvv' )) . "\n" .
                zen_draw_hidden_field('bt_payer_firstname', $this->getParameter( $pPaymentParams, 'bt_cc_firstname' )) . "\n" .
                zen_draw_hidden_field('bt_payer_lastname', $this->getParameter( $pPaymentParams, 'bt_cc_lastname' )) . "\n";
        $process_button_string .= zen_draw_hidden_field(session_name(), session_id());
*/
        return $process_button_string;
    }

    /**
     * Zen Cart 1.5.4 Prepare the hidden fields comprising the parameters for the Submit button on the checkout confirmation page
     */
    function process_button_ajax() {
        global $order;
        $processButton = array('ccFields' => array('bt_payment_type' => 'bt_payment_type',
                'payment_expires_month' => 'payment_expires_month',
                'payment_expires_year' => 'payment_expires_year',
                'bt_cc_issue_month' => 'bt_cc_issue_month',
                'bt_cc_issue_year' => 'bt_cc_issue_year',
                'bt_cc_issuenumber' => 'bt_cc_issuenumber',
                'payment_number' => 'payment_number',
                'payment_cvv' => 'payment_cvv',
                'payment_owner' => 'payment_owner',
            ), 'extraFields' => array(session_name() => session_id()));
        return $processButton;
    }

	function getSupportedCurrencies() {
		return array_keys( $this->mCurrencySupport );
	}

    /**
     * Prepare and submit the final authorization to Braintree via the appropriate means as configured
     */
	public function processPayment( $pOrder, &$pPaymentParams, &$pSessionParams ) {
		global $gCommerceSystem;

		$postFields = array();
		$responseHash = array();
		$logHash = array();

		$ret = FALSE;

		// Generic default class for error message
		$result = new stdClass();
		$result->errors = array();

		$wallet = $this->getChargeWallet( $pPaymentParams );

		if( self::verifyPayment ( $pOrder, $pPaymentParams, $pSessionParams ) && $this->verifyWalletCharge( $wallet, $pPaymentParams ) ) {

			$logHash = $this->prepPayment( $pOrder, $pPaymentParams );
			$logHash['payment_mode'] = 'charge';

			try {
				// making a sale
				$this->braintree_init();
				
				$transHash = array();

				if( $pPaymentParams['payment_amount'] > 0 ) {
					$transHash = array(
						'merchantAccountId' => $this->getParameter( $this->mCurrencySupport, $pPaymentParams['payment_currency'] ),
						'amount' => $pPaymentParams['payment_amount'],
						'options' => array(
							'storeInVaultOnSuccess' => true,
							'submitForSettlement' => $this->getModuleConfigValue( '_SETTLEMENT' )
						),
						'descriptor' => array(
							'name' => $this->getModuleConfigValue( '_DESCRIPTOR_NAME' ),
							'phone' => $this->getModuleConfigValue( '_DESCRIPTOR_PHONE' ),
							'url' => $this->getModuleConfigValue( '_DESCRIPTOR_URL' )
						),
					);
					if( $refId = $this->getParameter( $pPaymentParams, 'payment_ref_id' ) ) {
						// Process a reference transaction
						$payment = $this->mDb->getRow( "SELECT * FROM " . TABLE_ORDERS_PAYMENTS . " WHERE `payment_ref_id`=?", array( $refId ) );
						if( !empty( $payment['payment_auth_code'] ) ) {
							$transHash['paymentMethodToken'] = $payment['payment_auth_code'];
						} else {
							$this->mErrors['process_payment'] = 'No payment_auth_code is available for '.$refId;
						}
					} else {
						// Process a new transaction
						$transHash['amount'] = $pPaymentParams['payment_amount'];
						$transHash['merchantAccountId'] = $this->getParameter( $this->mCurrencySupport, $pPaymentParams['payment_currency'] );
						if( $wallet ) {
							// Apple Pay / Google Pay: the card arrives as a single-use nonce from the browser
							$transHash['paymentMethodNonce'] = trim( (string)$this->getParameter( $pPaymentParams, 'payment_nonce', '' ) );
							if( $wallet == 'paypal' || $wallet == 'venmo' ) {
								// a PayPal or Venmo approval covers this one payment and cannot be kept for a later charge
								$transHash['options']['storeInVaultOnSuccess'] = false;
							}
						} else {
							$transHash['creditCard'] = array(
								'number' => $this->getPaymentNumber( $pPaymentParams ),
								'expirationMonth' => $this->getParameter( $pPaymentParams, 'payment_expires_month' ),
								'expirationYear' => $this->getParameter( $pPaymentParams, 'payment_expires_year' ),
								'cardholderName' => $this->getPaymentOwner( $pPaymentParams ),
								'cvv' => $this->payment_cvv
							);
						}
						$transHash['customer'] = array(
							'firstName' => $pOrder->customer['firstname'],
							'lastName' => $pOrder->customer['lastname'],
							'phone' => BitBase::getParameter( $pOrder->customer, 'telephone' ),
							'email' => $pPaymentParams['payment_email']
						);
						$transHash['billing'] = array(
							'firstName' => $pOrder->billing['firstname'],
							'lastName' => $pOrder->billing['lastname'],
							'streetAddress' => $pOrder->billing['street_address'],
							'extendedAddress' => $pOrder->billing['suburb'],
							'locality' => $pOrder->billing['city'],
							'region' => $this->getGatewayRegion( $pOrder->billing ),
							'postalCode' => $pOrder->billing['postcode'],
							'countryCodeAlpha2' => $pOrder->billing['countries_iso_code_2']
						);
						$transHash['shipping'] = array(
							'firstName' => $pOrder->delivery['firstname'],
							'lastName' => $pOrder->delivery['lastname'],
							'streetAddress' => $pOrder->delivery['street_address'],
							'extendedAddress' => $pOrder->delivery['suburb'],
							'locality' => $pOrder->delivery['city'],
							'region' => $this->getGatewayRegion( $pOrder->delivery ),
							'postalCode' => $pOrder->delivery['postcode'],
							'countryCodeAlpha2' => $pOrder->delivery['countries_iso_code_2']
						);

						// Prepare products list
						$products_list = '';
						foreach( $pOrder->contents as $key=>$hash ) {
							if (isset($products_list)) {
								$products_list .= "\n";
							}
							$current_products_id = explode(':', $hash['id']);
							$products_list .= $hash['products_quantity'] . 'x' . $hash['name'] . ' (' . $current_products_id[0] . ') ';
							if (isset($hash['attributes']) && sizeof($hash['attributes']) > 0) {
								for ($j = 0, $n2 = sizeof($hash['attributes']); $j < $n2; $j++) {
									$products_list .= ' ' . $hash['attributes'][$j]['value'];
								}
							}
							$products_list .= ' $' . zen_round(zen_add_tax($hash['final_price'], $hash['tax']), 2);
						}

						$products_list = (strlen($products_list) > 255) ? substr($products_list, 0, 250) . ' ...' : $products_list;

						$transHash['customFields']['products_purchased'] = $products_list;
						$transHash['customFields']['orders_id'] = $pOrder->mDb->mName . '-' . BitBase::getParameter( $pPaymentParams, 'orders_id', BitBase::getParameter( $pPaymentParams, 'payment_parent_ref_id' ) );
						$transHash['customFields']['customers_id'] = $pPaymentParams['payment_user_id'];
						if( $poNumber = BitBase::getParameter( $pPaymentParams, 'purchase_order' ) ) {
							$transHash['purchaseOrderNumber'] = $poNumber;
						}

					}

					// Duplicate checking matches amount + card + orderId (when sent) inside a 30s window.
					// Checkout retries reuse session orders_id so a double-submit is still rejected.
					// Drop ship allocates a new orders_id per address, so those charges are distinct.
					if( $orderId = BitBase::getParameter( $pPaymentParams, 'orders_id', BitBase::getParameter( $pPaymentParams, 'payment_parent_ref_id' ) ) ) {
						$transHash['orderId'] = $pOrder->mDb->mName . '-' . $orderId;
					}

					$result = Braintree_Transaction::sale($transHash);
					if( !empty( $result->transaction->id ) ) {
						$transactionId = $result->transaction->id;
					}
				} else if( $pPaymentParams['charge_amount'] < 0 ) {
					// Void a full credit that has not settled. Refund once it has.
					// A partial credit waits until the charge is settling or settled.
					if( $txnID = $this->getParameter( $pPaymentParams, 'payment_ref_id' ) ) {
						$findResult = Braintree_Transaction::find($txnID);
						$creditAmount = abs( (float)$pPaymentParams['charge_amount'] );
						$txnStatus = (string)$findResult->status;
						$chargeCurrency = (string)BitBase::getParameter( $pPaymentParams, 'charge_currency', BitBase::getParameter( $pPaymentParams, 'payment_currency', '' ) );
						$fullCredit = self::creditMatchesTransaction( $creditAmount, $findResult->amount, $chargeCurrency, $findResult->currencyIsoCode );
						$action = self::creditAction( $fullCredit, $txnStatus );

						if( $action === 'void' ) {
							$result = Braintree_Transaction::void( $txnID );
							$transactionId = $txnID;
						} elseif( $action === 'refund' || $action === 'refund_partial' ) {
							$result = ( $action === 'refund' ) ? Braintree_Transaction::refund( $txnID ) : Braintree_Transaction::refund( $txnID, $creditAmount );
							if( $result->success ) {
								$transactionId = $result->transaction->refundId;
							}
						} else {
							$this->mErrors['process_payment'] = self::unsettledCreditMessage( $txnStatus, $fullCredit );
							$logHash['payment_result'] = 'unsettled';
							$logHash['payment_message'] = $this->mErrors['process_payment'];
							$logHash['payment_status'] = $txnStatus;
							$logHash['payment_ref_id'] = $txnID;
							$result = new stdClass();
							$result->success = FALSE;
						}
					} else {
						$this->mErrors['process_payment'] = 'Credit parent transaction ID not set.';
					}
				}

				$pPaymentParams['result'] = array();
				if( $result->success ) {
					$logHash['payment_result'] = $result->transaction->processorResponseCode;
					$pnref = $result->transaction->id;
					$this->payment_ref_id = $pnref;
					$logHash['exchange_rate'] = 1.0;
					$settlementRate = $result->transaction->disbursementDetails->settlementCurrencyExchangeRate;
					if( $settlementRate !== null && ( $transExchange = urldecode( (string) $settlementRate ) ) ) {
						$logHash['exchange_rate'] = $transExchange;
					}
					$logHash['payment_status'] = $result->transaction->status;
					$logHash['payment_date'] = $result->transaction->createdAt->format('Y-m-d H:i:s+00');
					$logHash['payment_amount'] = (float) urldecode( (string) ( $result->transaction->amount ?? '' ) );
					if( $pPaymentParams['charge_amount'] < 0 ) {
						// credits are logged as a negative amount
						$logHash['payment_amount'] *= -1;
					}
					$logHash['payment_currency'] = $result->transaction->currencyIsoCode;
					$logHash['payment_message'] = trim( $result->transaction->processorResponseText );
					$logHash['payment_ref_id'] = $pnref;
					$logHash['payment_parent_ref_id'] = $result->transaction->refundedTransactionId;
//					$logHash['pending_reason'] = $this->pendingreason;
					$logHash['address_company'] = $result->transaction->billingDetails->company;
					$logHash['address_street_address'] = $result->transaction->shippingDetails->streetAddress;
					$logHash['address_suburb'] = $result->transaction->shippingDetails->extendedAddress;
					$logHash['address_city'] = $result->transaction->shippingDetails->locality;
					$logHash['address_state'] = $result->transaction->shippingDetails->region;
					$logHash['address_postcode'] = $result->transaction->shippingDetails->postalCode;
					$logHash['address_country'] = $result->transaction->shippingDetails->countryName;

					$ret = TRUE;
					$logHash['is_success'] = 'y';

					$pOrder->info['payment_ref_id'] = $pnref;
					//replace middle CC num with XXXX
					if( !empty( $transHash['payment_number'] ) ) {
						$pOrder->info['payment_number'] = substr($transHash['payment_number'], 0, 6) . str_repeat('X', (strlen($transHash['payment_number']) - 6)) . substr($transHash['payment_number'], -4);
					}
					
					$cardDetails = $this->getTransactionCardDetails( $result->transaction );
					$logHash['payment_auth_code'] = $cardDetails['token'];
					$this->payment_type = $this->getModuleConfigValue( '_TEXT_TITLE' ) . '(' . $cardDetails['card_type'] . ')';
					if( $wallet ) {
						// no card was typed, so the payment row and the order take the card the wallet charged
						$logHash['payment_type'] = $this->getWalletPaymentType( $wallet, $cardDetails['card_type'] );
						$logHash['payment_number'] = $cardDetails['last4'] !== '' ? str_repeat( 'X', 12 ) . $cardDetails['last4'] : '';
						$logHash['payment_expires'] = $cardDetails['expires'];
						$logHash['payment_owner'] = $cardDetails['owner'] !== '' ? $cardDetails['owner'] : trim( $pOrder->billing['firstname'] . ' ' . $pOrder->billing['lastname'] );
						foreach( array( 'payment_type', 'payment_number', 'payment_expires', 'payment_owner' ) as $infoKey ) {
							$pOrder->info[$infoKey] = $logHash[$infoKey];
						}
						$this->payment_wallet = NULL;
						unset( $_SESSION['payment_wallet'] );
					}
					$this->mPaymentStatus = 'Completed';
					$this->avs = $result->transaction->avsPostalCodeResponseCode;
					$this->cvv2 = $result->transaction->cvvResponseCode;

					$this->amt = $result->transaction->amount;
					$this->transactiontype = 'cart';
					$this->numitems = sizeof($pOrder->contents);

				} elseif( empty( $this->mErrors ) ) {
					$processorCode = !empty( $result->transaction->processorResponseCode ) ? (string)$result->transaction->processorResponseCode : '';
					$gatewayRejection = !empty( $result->transaction->gatewayRejectionReason ) ? (string)$result->transaction->gatewayRejectionReason : '';
					$gatewayMessage = trim( (string)$result->message );
					$detailMessage = '';

					if( $processorCode !== '' ) {
						if( preg_match('/^1(\d+)/', $processorCode)) {
							// 1000 class: processor authorized but gateway rejected (AVS/CVV/duplicate rules).
							$detailMessage = 'We were unable to process your credit card. Please make sure that your credit card and billing information is accurate and entered properly.';
						} else if (preg_match('/^2(\d+)/', $processorCode)) {
							if (defined('BRAINTREE_ERROR_CODE_' . $processorCode)) {
								$detailMessage = constant('BRAINTREE_ERROR_CODE_' . $processorCode);
							} else {
								$detailMessage = 'Processor Decline - Please try another card. ('.$processorCode.')';
							}
						} else if (preg_match('/^3(\d+)/', $processorCode)) {
							$detailMessage = 'Processor Network Unavailable - Try Again.';
						} else {
							$detailMessage = 'We were unable to process your credit card. Please make sure that your billing information is accurate and entered properly.';
						}
					}

					if( $gatewayMessage !== '' && strcasecmp( $gatewayMessage, $detailMessage ) === 0 ) {
						$this->mErrors['process_payment'] = $gatewayMessage;
					} elseif( $gatewayMessage !== '' && $detailMessage !== '' ) {
						$this->mErrors['process_payment'] = $detailMessage;
					} else {
						$this->mErrors['process_payment'] = $detailMessage !== '' ? $detailMessage : $gatewayMessage;
					}

					// A wallet nonce is single use and short lived; a retry needs a fresh authorization.
					$nonceCode = ( $processorCode === '' && $gatewayRejection === '' ) ? $this->getNonceErrorCode( $result ) : '';
					if( $nonceCode !== '' ) {
						$this->mErrors['process_payment'] = tra( 'That payment authorization has expired or was already used. Review your order and pay again.' );
					}

					// Rejected card or billing data never reaches the processor; its validation code is the result.
					$validationCode = ( $processorCode === '' && $gatewayRejection === '' && $nonceCode === '' ) ? $this->getValidationErrorCode( $result ) : '';

					$logHash['payment_message'] = trim( $this->mErrors['process_payment'] );
					$logHash['payment_result'] = $processorCode !== '' ? $processorCode : ( $gatewayRejection !== '' ? $gatewayRejection : ( $nonceCode !== '' ? $nonceCode : ( $validationCode !== '' ? $validationCode : 'Failure' ) ) );
				}
			} catch (Exception $e) {
				if( !($msg = $e->getMessage()) ) {
					$msg = "Payment Execption";
				}
				$this->mErrors['process_payment'] = $e->getMessage();
				$logHash['payment_result'] = 'exception';
				$logHash['payment_message'] = $this->mErrors['process_payment'];
			}
		} else {
			$logHash = $this->prepPayment( $pOrder, $pPaymentParams );
			$errorString = implode( ' ', $this->mErrors );
			$this->mErrors['process_payment'] = $errorString;
			$logHash['payment_message'] = $errorString;
			$logHash['payment_result'] = 'invalid';
		}

		if( !empty( $this->mErrors['process_payment'] ) ) {
			$pSessionParams[$this->code.'_error']['number'] = $this->mErrors['process_payment'];
			$ret = FALSE;
		}

		$pPaymentParams['result'] = $logHash;

		return $ret;
	}

	/**
	 * A credit matches the gateway charge when both amounts are within one cent
	 * and the currencies agree. An empty currency does not block the match.
	 */
	public static function creditMatchesTransaction( $pCreditAmount, $pTransactionAmount, $pChargeCurrency, $pTransactionCurrency ) {
		$chargeCurrency = (string)$pChargeCurrency;
		$transactionCurrency = (string)$pTransactionCurrency;
		$sameCurrency = ( $chargeCurrency === '' || $transactionCurrency === '' || strcasecmp( $chargeCurrency, $transactionCurrency ) === 0 );
		$creditCents = (int)round( (float)$pCreditAmount * 100 );
		$transactionCents = (int)round( (float)$pTransactionAmount * 100 );
		return $sameCurrency && abs( $creditCents - $transactionCents ) <= 1;
	}

	/**
	 * void, refund, refund_partial, or unsettled.
	 * Voidable: authorized, submitted_for_settlement, settlement_pending.
	 * Refundable: settling, settled.
	 */
	public static function creditAction( $pFullCredit, $pTransactionStatus ) {
		$status = (string)$pTransactionStatus;
		if( $pFullCredit && in_array( $status, array( 'authorized', 'submitted_for_settlement', 'settlement_pending' ), TRUE ) ) {
			return 'void';
		}
		if( in_array( $status, array( 'settling', 'settled' ), TRUE ) ) {
			return $pFullCredit ? 'refund' : 'refund_partial';
		}
		return 'unsettled';
	}

	public static function unsettledCreditMessage( $pStatus, $pFullCredit ) {
		$status = (string)$pStatus;
		if( !$pFullCredit && in_array( $status, array( 'authorized', 'submitted_for_settlement', 'settlement_pending' ), TRUE ) ) {
			return 'This charge has not settled ('.$status.'). A partial credit has to be retried after settlement.';
		}
		if( $status === 'voided' ) {
			return 'This charge is already voided.';
		}
		return 'This charge cannot be voided or refunded ('.$status.').';
	}

	public function classifyPaymentFailure( $pLogHash, $pErrors = NULL ) {
		if( $pErrors === NULL ) {
			$pErrors = $this->mErrors;
		}
		$code = (string)BitBase::getParameter( $pLogHash, 'payment_result', '' );
		if( $code === 'unsettled' ) {
			return 'customer';
		}
		if( $code === 'duplicate' || stripos( (string)BitBase::getParameter( $pLogHash, 'payment_message', '' ), 'Gateway Rejected: duplicate' ) !== FALSE ) {
			return 'customer';
		}
		if( $code === 'exception' ) {
			return 'infra';
		}
		if( preg_match( '/^3\d+/', $code ) ) {
			return 'infra';
		}
		if( preg_match( '/^[12]\d+/', $code ) ) {
			return 'customer';
		}
		if( in_array( $code, self::$mNonceErrorCodes, TRUE ) ) {
			return 'customer';
		}
		if( preg_match( '/^81[78]\d\d$/', $code ) ) {
			// validation of the card (817xx) or billing address (818xx) the customer typed
			return 'customer';
		}
		return parent::classifyPaymentFailure( $pLogHash, $pErrors );
	}

	public function paymentStatusForFailure( $pClass, $pLogHash, $pErrors = NULL ) {
		if( $pErrors === NULL ) {
			$pErrors = $this->mErrors;
		}
		$code = (string)BitBase::getParameter( $pLogHash, 'payment_result', '' );
		if( $code === 'unsettled' ) {
			return 'declined';
		}
		if( $pClass === 'infra' ) {
			return 'infra';
		}
		if( $code === 'invalid' || preg_match( '/^8170[67]$/', $code ) || in_array( $code, self::$mNonceErrorCodes, TRUE ) ) {
			return 'invalid';
		}
		return parent::paymentStatusForFailure( $pClass, $pLogHash, $pErrors );
	}

	/**
	* rows for com_configuration table as associative array of column => value
	*/
	protected function config() {
		$i = 20;
		$ret = array_merge( parent::config(), array( 
			$this->getModuleKeyTrunk().'_ORDER_PENDING_STATUS_ID' => array(
				'configuration_title' => 'Set Unpaid Order Status',
				'configuration_value' => '1',
				'configuration_description' => 'Set the status of unpaid orders made with this payment module to this value. <br /><strong>Recommended: Pending[1]</strong>',
				'set_function' => "zen_cfg_pull_down_order_statuses(",
				'use_function' => "zen_get_order_status_name",
			),
			$this->getModuleKeyTrunk().'_REFUNDED_STATUS_ID' => array(
				'configuration_title' => 'Set Refund Order Status',
				'configuration_value' => '1',
				'configuration_description' => 'Set the status of refunded orders to this value. <br /><strong>Recommended: Pending[1]</strong>',
				'set_function' => "zen_cfg_pull_down_order_statuses(",
				'use_function' => "zen_get_order_status_name",
			),
			$this->getModuleKeyTrunk().'_MERCHANTID' => array(
				'configuration_title' => 'Merchant Key',
				'configuration_description' => 'Your Merchant ID provided under the API Keys section.',
			),
			$this->getModuleKeyTrunk().'_PUBLICKEY' => array(
				'configuration_title' => 'Public Key',
				'configuration_description' => 'Your Public Key provided under the API Keys section.',
			),
			$this->getModuleKeyTrunk().'_PRIVATEKEY' => array(
				'configuration_title' => 'Private Key',
				'configuration_description' => 'Your Private Key provided under the API Keys section.',
			),
			$this->getModuleKeyTrunk().'_DESCRIPTOR_NAME' => array(
				'configuration_title' => 'Descriptor Statement Name',
				'configuration_description' => 'The company name that will appear on customer financial statements. Company name/DBA section must be either 3, 7 or 12 characters and the product descriptor can be up to 18, 14, or 9 characters respectively (with an * in between for a total descriptor name of 22 characters). Example: COMPANY*PRODUCT',
			),
			$this->getModuleKeyTrunk().'_DESCRIPTOR_URL' => array(
				'configuration_title' => 'Descriptor Statement URL',
				'configuration_description' => 'The company URL that will appear on customer financial statements. Url must be 13 characters or shorter and can only contain letters, numbers and periods.',
			),
			$this->getModuleKeyTrunk().'_DESCRIPTOR_PHONE' => array(
				'configuration_title' => 'Descriptor Statement Telephone',
				'configuration_description' => 'The company phone number that will appear on customer credit card statements. Phone must contain exactly 10 digits, and can only contain numbers, dashes and parentheses.',
			),
			$this->getModuleKeyTrunk().'_DEFAULT_MERCHANT_ACCOUNT_ID' => array(
				'configuration_title' => 'Default Merchant Account ID',
				'configuration_description' => 'Your Default Merchant Account ID, this should contain your <strong>Merchant Account Name</strong>.<br>Example: myaccountUSD',
			),
			$this->getModuleKeyTrunk().'_DEFAULT_CURRENCY' => array(
				'configuration_title' => 'Merchant Account Default Currency',
				'configuration_value' => 'USD',
				'configuration_description' => 'Your Merchant Account Settlement Currency, must be the same as currency code in your Merchant Account Name.<br> Example: USD, CAD, AUD - You can see your store currencies from the <a target=\"_blank\" href=\"currencies.php\">Localization/Currency</a>(Opens New Window).',
			),
			$this->getModuleKeyTrunk().'_FOREIGN_CURRENCIES' => array(
				'configuration_title' => 'Foreign Currency Support',
				'configuration_description' => 'Enter comma-separated list of [Currency Merchant Account ID]:[Foreign Currency Abbreviation]. For example:<br>myaccountAUD:AUD,myaccountCAD:CAD',
			),
			$this->getModuleKeyTrunk().'_SERVER' => array(
				'configuration_title' => 'Production or Sandbox',
				'configuration_value' => 'sandbox',
				'configuration_description' => '<strong>Production: </strong> Used to process Live transactions<br><strong>Sandbox: </strong>For developers and testing',
				'set_function' => "zen_cfg_select_option(array('production', 'sandbox'), ",
			),
			$this->getModuleKeyTrunk().'_DEBUGGING' => array(
				'configuration_title' => 'Debug Mode',
				'configuration_value' => 'Alerts Only',
				'configuration_description' => 'Would you like to enable debug mode?  A complete detailed log of failed transactions will be emailed to the store owner if Log and Email is selected.',
				'set_function' => "zen_cfg_select_option(array('Alerts Only', 'Log File', 'Log and Email'), ",
			),
			$this->getModuleKeyTrunk().'_SETTLEMENT' => array(
				'configuration_title' => 'Submit for Settlement',
				'configuration_value' => 'true',
				'configuration_description' => 'Would you like to automatically Submit for Settlement?  Setting to false will only authorize and not submit for settlement (also know as capture) the transaction',
				'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
			),
			$this->getModuleKeyTrunk().'_APPLE_PAY' => array(
				'configuration_title' => 'Accept Apple Pay',
				'configuration_value' => 'false',
				'configuration_description' => 'Offer Apple Pay at checkout. Apple Pay has to be enabled in the Braintree control panel, and each store domain registered there with its domain association file in place.',
				'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
			),
			$this->getModuleKeyTrunk().'_GOOGLE_PAY' => array(
				'configuration_title' => 'Accept Google Pay',
				'configuration_value' => 'false',
				'configuration_description' => 'Offer Google Pay at checkout. Google Pay has to be enabled in the Braintree control panel.',
				'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
			),
			$this->getModuleKeyTrunk().'_PAYPAL' => array(
				'configuration_title' => 'Accept PayPal',
				'configuration_value' => 'false',
				'configuration_description' => 'Offer PayPal at checkout. A PayPal business account has to be linked in the Braintree control panel.',
				'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
			),
			$this->getModuleKeyTrunk().'_VENMO' => array(
				'configuration_title' => 'Accept Venmo',
				'configuration_value' => 'false',
				'configuration_description' => 'Offer Venmo at checkout, for payments in US dollars. Venmo has to be enabled in the Braintree control panel.',
				'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
			),
			$this->getModuleKeyTrunk().'_VENMO_PROFILE_ID' => array(
				'configuration_title' => 'Venmo Profile ID',
				'configuration_description' => 'Venmo business profile to pay, from the Braintree control panel. Leave empty to use the default profile.',
			),
			$this->getModuleKeyTrunk().'_GOOGLE_MERCHANT_ID' => array(
				'configuration_title' => 'Google Pay Merchant ID',
				'configuration_description' => 'Merchant ID from the Google Pay and Wallet Console. Required in production; leave empty for sandbox.',
			),
			$this->getModuleKeyTrunk().'_WALLET_PERMISSION' => array(
				'configuration_title' => 'Wallet Permission',
				'configuration_description' => '<strong>Ex: p_bitcommerce_admin</strong> When set, Apple Pay, Google Pay and PayPal are offered only to users with this permission, for testing before customers see them. Leave empty to offer them to everyone.',
			),
			$this->getModuleKeyTrunk().'_WALLET_DISPLAY_NAME' => array(
				'configuration_title' => 'Wallet Display Name',
				'configuration_description' => 'Name the Apple Pay and Google Pay sheets show beside the total. Leave empty to use the store name.',
			),
		) );

		$ret[$this->getModuleKeyTrunk().'_PAYMENT_LIMIT_MAX']['configuration_value'] = '10000';
		return $ret;
	}

	// {{{ Apple Pay, Google Pay, PayPal and Venmo
	// A wallet is a tender of this module, not a module of its own: payment_wallet names it and
	// payment_nonce carries the card or PayPal approval for one charge. Refunds stay on the ordinary path.

	// Braintree validation codes for a nonce that was already used, is unknown or expired, or is locked.
	protected static $mNonceErrorCodes = array( '91564', '91565', '91566', '93504', '93505' );

	private static $mWalletAssetsLoaded = FALSE;

	protected function getSessionVars() {
		// the nonce is deliberately absent: it is posted with the request that charges and never kept
		return array_merge( parent::getSessionVars(), array( 'payment_wallet' ) );
	}

	public function getWalletTenders() {
		global $gBitUser;
		$ret = array();
		// a permission limits the wallets to the users who hold it (staff testing ahead of customers)
		$permission = trim( (string)$this->getModuleConfigValue( '_WALLET_PERMISSION' ) );
		if( $this->isEnabled() && ($permission === '' || (is_object( $gBitUser ) && $gBitUser->hasPermission( $permission ))) ) {
			if( $this->isModuleConfigActive( '_APPLE_PAY' ) ) {
				$ret[] = 'applepay';
			}
			if( $this->isModuleConfigActive( '_GOOGLE_PAY' ) ) {
				$ret[] = 'googlepay';
			}
			if( $this->isModuleConfigActive( '_PAYPAL' ) ) {
				$ret[] = 'paypal';
			}
			if( $this->isModuleConfigActive( '_VENMO' ) ) {
				$ret[] = 'venmo';
			}
		}
		return $ret;
	}

	public function getWalletTitle( $pWallet ) {
		$titles = array( 'applepay' => 'Apple Pay', 'googlepay' => 'Google Pay', 'paypal' => 'PayPal', 'venmo' => 'Venmo' );
		return BitBase::getParameter( $titles, $pWallet, '' );
	}

	// State or province as the gateway wants it: the zone's code ("CA") when the address resolves
	// to a zone, else the text as entered. PayPal refuses a US sale whose state is not two letters.
	protected function getGatewayRegion( $pAddress ) {
		$state = trim( (string)BitBase::getParameter( $pAddress, 'state', '' ) );
		if( $countryId = BitBase::getParameter( $pAddress, 'countries_id', BitBase::getParameter( $pAddress, 'country_id' ) ) ) {
			$zoneId = BitBase::getParameter( $pAddress, 'zone_id' );
			return (string)zen_get_zone_code( $countryId, ( $zoneId ? $zoneId : $state ), $state );
		}
		return $state;
	}

	// Payment type logged for a wallet charge: the wallet, then the card it charged, e.g.
	// "Apple Pay (Visa)". Installed payment tables hold as few as 20 characters in this column,
	// so a card name that does not fit is shortened ("Apple Pay (MC)") and otherwise left off.
	public function getWalletPaymentType( $pWallet, $pCardType ) {
		$ret = $this->getWalletTitle( $pWallet );
		$cardType = trim( (string)$pCardType );
		if( $cardType !== '' ) {
			$shortNames = array( 'mastercard' => 'MC', 'american express' => 'Amex' );
			foreach( array( $cardType, BitBase::getParameter( $shortNames, strtolower( $cardType ) ) ) as $cardName ) {
				if( $cardName && strlen( $ret.' ('.$cardName.')' ) <= 20 ) {
					$ret .= ' ('.$cardName.')';
					break;
				}
			}
		}
		return $ret;
	}

	// The enabled tenders a page can offer for a charge in $pCurrency. Venmo pays in US dollars only.
	public function getOfferedTenders( $pCurrency ) {
		$ret = array();
		foreach( $this->getWalletTenders() as $tender ) {
			if( $tender != 'venmo' || $pCurrency == 'USD' ) {
				$ret[] = $tender;
			}
		}
		return $ret;
	}

	// The enabled wallet named in $pPaymentParams, or '' for a typed card.
	public function getWalletTender( $pPaymentParams ) {
		$wallet = is_array( $pPaymentParams ) ? (string)BitBase::getParameter( $pPaymentParams, 'payment_wallet', '' ) : '';
		return ( $wallet !== '' && in_array( $wallet, $this->getWalletTenders(), TRUE ) ) ? $wallet : '';
	}

	// The wallet a charge is made with. Charge parameters are the request merged with the session, and
	// other entry points (drop ship, API) post a typed card: a reference transaction, or a typed card
	// arriving without a nonce, is not a wallet payment whatever an earlier checkout left in the session.
	protected function getChargeWallet( &$pPaymentParams ) {
		$wallet = empty( $pPaymentParams['payment_ref_id'] ) ? $this->getWalletTender( $pPaymentParams ) : '';
		if( $wallet && trim( (string)$this->getParameter( $pPaymentParams, 'payment_nonce', '' ) ) === '' && !empty( $pPaymentParams['payment_number'] ) ) {
			$wallet = '';
		}
		if( !$wallet ) {
			unset( $pPaymentParams['payment_wallet'] );
		}
		return $wallet;
	}

	public function verifyPayment( $pOrder, &$pPaymentParams, &$pSessionParams ) {
		if( empty( $pPaymentParams['payment_ref_id'] ) && $this->getWalletTender( $pPaymentParams ) ) {
			// There is no typed card to check; amount, currency and limits are still verified.
			// Card fields from an earlier attempt are dropped so they leave the session too.
			unset( $pSessionParams[$this->code.'_error'] );
			foreach( parent::getSessionVars() as $cardVar ) {
				unset( $pPaymentParams[$cardVar] );
			}
			return CommercePluginPaymentBase::verifyPayment( $pOrder, $pPaymentParams, $pSessionParams );
		}
		return parent::verifyPayment( $pOrder, $pPaymentParams, $pSessionParams );
	}

	// At the charge a wallet needs its nonce, and the total the sheet displayed has to be the total charged.
	protected function verifyWalletCharge( $pWallet, &$pPaymentParams ) {
		if( $pWallet ) {
			$shownAmount = $this->getParameter( $pPaymentParams, 'payment_wallet_amount' );
			if( !in_array( $pWallet, $this->getOfferedTenders( $pPaymentParams['payment_currency'] ), TRUE ) ) {
				$this->mErrors['number'] = sprintf( tra( '%s cannot pay in %s. Choose another payment method.' ), $this->getWalletTitle( $pWallet ), $pPaymentParams['payment_currency'] );
			} elseif( trim( (string)$this->getParameter( $pPaymentParams, 'payment_nonce', '' ) ) === '' ) {
				$this->mErrors['number'] = sprintf( tra( 'Your %s authorization was not received. Review your order and pay again.' ), $this->getWalletTitle( $pWallet ) );
			} elseif( !is_numeric( $shownAmount ) || $this->formatWalletAmount( $shownAmount, $pPaymentParams['payment_currency'] ) !== $this->formatWalletAmount( $pPaymentParams['payment_amount'], $pPaymentParams['payment_currency'] ) ) {
				$this->mErrors['number'] = sprintf( tra( 'Your order total changed after you authorized %s, so nothing was charged. Review your order and pay again.' ), $this->getWalletTitle( $pWallet ) );
			}
		}
		return empty( $this->mErrors );
	}

	protected function formatWalletAmount( $pAmount, $pCurrency ) {
		global $currencies;
		return number_format( (float)$pAmount, (int)$currencies->get_decimal_places( $pCurrency ), '.', '' );
	}

	// Amount and currency the charge will use, taken from the same verifyPayment() the charge runs.
	// Call after otProcess(), as CommerceOrder::process() does, so fees added by order totals are in.
	protected function getWalletCharge( $pOrder, $pPaymentParams ) {
		$ret = array();
		$probeParams = array_merge( array_diff_key( $pPaymentParams, array_flip( array( 'charge_amount', 'charge_currency', 'payment_amount', 'payment_currency', 'currency_value' ) ) ), $_SESSION );
		$probeSession = $_SESSION;
		$priorErrors = $this->mErrors;
		if( CommercePluginPaymentBase::verifyPayment( $pOrder, $probeParams, $probeSession ) && !empty( $probeParams['payment_amount'] ) ) {
			$ret = array(
				'amount' => $this->formatWalletAmount( $probeParams['payment_amount'], $probeParams['payment_currency'] ),
				'currency' => $probeParams['payment_currency'],
			);
		}
		$this->mErrors = $priorErrors;
		return $ret;
	}

	// Client token for the browser SDK, scoped to the merchant account that will be charged.
	public function getClientToken( $pCurrency ) {
		$ret = NULL;
		try {
			if( $this->braintree_init() !== FALSE && ($merchantAccountId = $this->getParameter( $this->mCurrencySupport, $pCurrency )) ) {
				$ret = Braintree_ClientToken::generate( array( 'merchantAccountId' => $merchantAccountId ) );
			}
		} catch( Exception $e ) {
			bit_error_log( 'Braintree client token: '.get_class( $e ).' '.$e->getMessage() );
		}
		return $ret;
	}

	protected function getGoogleEnvironment() {
		return $this->getModuleConfigValue( '_SERVER' ) == 'production' ? 'PRODUCTION' : 'TEST';
	}

	// Browser scripts for the wallet sheets, for this request only.
	public function loadWalletAssets() {
		global $gBitThemes;
		if( !self::$mWalletAssetsLoaded && ($tenders = $this->getWalletTenders()) ) {
			self::$mWalletAssetsLoaded = TRUE;
			$sdkUrl = 'https://js.braintreegateway.com/web/3.111.0/js/';
			$scripts = array( $sdkUrl.'client.min.js' );
			if( in_array( 'applepay', $tenders ) ) {
				$scripts[] = $sdkUrl.'apple-pay.min.js';
				$scripts[] = 'https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js';
			}
			if( in_array( 'googlepay', $tenders ) ) {
				$scripts[] = $sdkUrl.'google-payment.min.js';
				$scripts[] = 'https://pay.google.com/gp/p/js/pay.js';
			}
			if( in_array( 'paypal', $tenders ) ) {
				// the PayPal SDK itself is loaded by this component when a PayPal button is drawn
				$scripts[] = $sdkUrl.'paypal-checkout.min.js';
			}
			if( in_array( 'venmo', $tenders ) ) {
				$scripts[] = $sdkUrl.'venmo.min.js';
			}
			$scripts[] = BITCOMMERCE_PKG_PATH.'js/braintree_wallet.js';
			$position = 620;
			foreach( $scripts as $script ) {
				$gBitThemes->loadJavascript( $script, FALSE, $position++, FALSE, FALSE );
			}
		}
	}

	// Credit Card / Apple Pay / Google Pay / PayPal beside the card form. A device wallet stays hidden
	// until the browser script finds it usable on this device; PayPal needs no device support. $pOptions are the caller's selection() options:
	// with payment_wallets 'inline' the pay button is part of this field, the amount is read from the
	// form field named by payment_wallet_amount_field, and payment_wallet_submit (a CSS selector) names
	// the page's own submit control, which the wallet button replaces while a wallet is chosen.
	protected function getWalletTenderField( $pOptions = array() ) {
		$ret = array();
		$inline = ( BitBase::getParameter( $pOptions, 'payment_wallets' ) === 'inline' );
		// inline pages charge in the store currency; a checkout charges in the customer's when the gateway takes it
		$currency = $this->getDefaultCurrency();
		if( !$inline && ($sessionCurrency = BitBase::getParameter( $_SESSION, 'currency' )) && $this->isCurrencySupported( $sessionCurrency ) ) {
			$currency = $sessionCurrency;
		}
		if( $tenders = $this->getOfferedTenders( $currency ) ) {
			$payHtml = '';
			if( $inline ) {
				if( !($request = $this->getWalletRequest( $currency )) ) {
					return $ret;
				}
				$request['inline'] = TRUE;
				$request['amountField'] = (string)BitBase::getParameter( $pOptions, 'payment_wallet_amount_field', 'payment_amount' );
				$request['submitSelector'] = (string)BitBase::getParameter( $pOptions, 'payment_wallet_submit', '' );
				$payHtml = $this->getWalletPayHtml( $request, '' );
			}
			$current = $this->getWalletTender( $_SESSION );
			if( !in_array( $current, $tenders, TRUE ) ) {
				$current = '';
			}
			$config = array( 'tenders' => $tenders, 'googleEnvironment' => $this->getGoogleEnvironment() );
			$html = '<div class="bt-tender" role="radiogroup" aria-label="'.htmlspecialchars( tra( 'Pay With' ), ENT_QUOTES ).'" data-bt-tender="'.htmlspecialchars( json_encode( $config ), ENT_QUOTES ).'">'
				.$this->getWalletTenderOption( '', $current === '' );
			foreach( $tenders as $tender ) {
				$html .= $this->getWalletTenderOption( $tender, $current === $tender );
			}
			if( !$inline ) {
				$html .= '<p class="help-block bt-tender-note" style="display:none">'.tra( 'You will review your order on the next page and pay there.' ).'</p>';
			}
			$html .= $payHtml.'</div>';
			$ret = array( 'title' => tra( 'Pay With' ), 'field' => $html );
		}
		return $ret;
	}

	// Address of the provider's own artwork for a tender; '' is the typed card.
	protected function getWalletMarkUrl( $pTender ) {
		$marks = array( '' => 'card.svg', 'applepay' => 'apple-pay-mark.svg', 'googlepay' => 'google-pay.svg', 'paypal' => 'paypal.svg', 'venmo' => 'venmo.svg' );
		return BITCOMMERCE_PKG_URL.'images/payment/'.BitBase::getParameter( $marks, $pTender, 'card.svg' );
	}

	// One tile in the Pay With row: the provider's mark over its name, around a radio button that
	// stays in the page for the keyboard and screen readers. A wallet starts hidden and disabled;
	// the browser script reveals the ones this device can use.
	protected function getWalletTenderOption( $pTender, $pChecked ) {
		$title = $pTender ? $this->getWalletTitle( $pTender ) : tra( 'Credit Card' );
		return '<label class="bt-tender-option"'.( $pTender ? ' data-wallet="'.$pTender.'" style="display:none"' : '' ).'>'
			.'<input type="radio" name="payment_wallet" value="'.$pTender.'"'.( $pChecked ? ' checked="checked"' : '' ).( $pTender ? ' disabled="disabled"' : '' ).' />'
			.'<span class="bt-tender-tile">'
			.'<span class="bt-tender-mark bt-tender-mark-'.( $pTender ? $pTender : 'card' ).'"><img src="'.htmlspecialchars( $this->getWalletMarkUrl( $pTender ), ENT_QUOTES ).'" alt="" /></span>'
			.'<span class="bt-tender-name">'.htmlspecialchars( $title ).'</span>'
			.'</span></label>';
	}

	// What the browser script needs to open a sheet in $pCurrency. Empty when the gateway gives no
	// client token, in which case no wallet button is drawn.
	protected function getWalletRequest( $pCurrency ) {
		global $currencies;
		$ret = array();
		if( $clientToken = $this->getClientToken( $pCurrency ) ) {
			$this->loadWalletAssets();
			$storeCountry = zen_get_countries( STORE_COUNTRY );
			$displayName = trim( (string)$this->getModuleConfigValue( '_WALLET_DISPLAY_NAME' ) );
			$titles = array();
			foreach( $this->getWalletTenders() as $tender ) {
				$titles[$tender] = $this->getWalletTitle( $tender );
			}
			$ret = array(
				'clientToken' => $clientToken,
				'currency' => $pCurrency,
				'decimals' => (int)$currencies->get_decimal_places( $pCurrency ),
				'countryCode' => BitBase::getParameter( $storeCountry, 'countries_iso_code_2', 'US' ),
				'displayName' => substr( $displayName !== '' ? $displayName : (string)$this->getCommerceConfig( 'STORE_NAME' ), 0, 64 ),
				'googleEnvironment' => $this->getGoogleEnvironment(),
				'googleMerchantId' => trim( (string)$this->getModuleConfigValue( '_GOOGLE_MERCHANT_ID' ) ),
				// PayPal approves for the same action the sale takes
				'paypalIntent' => $this->getModuleConfigValue( '_SETTLEMENT' ) == 'false' ? 'authorize' : 'capture',
				'venmoProfileId' => trim( (string)$this->getModuleConfigValue( '_VENMO_PROFILE_ID' ) ),
				'venmoLogo' => $this->getWalletMarkUrl( 'venmo' ),
				'titles' => $titles,
				// {wallet} is replaced in the browser with the wallet in use
				'messages' => array(
					'loading' => tra( 'Loading {wallet}...' ),
					'unavailable' => tra( '{wallet} is not available in this browser or on this device.' ),
					'failed' => tra( '{wallet} could not authorize the payment. Nothing was charged.' ),
					'amount' => tra( 'There is no amount to pay yet.' ),
					'processing' => tra( 'Processing payment...' ),
					'venmoButton' => tra( 'Pay with Venmo' ),
					'venmoWaiting' => tra( 'Approve the payment in Venmo, then come back to this page.' ),
				),
			);
		}
		return $ret;
	}

	// The pay button block: nonce and displayed-amount fields, the button, a status line.
	protected function getWalletPayHtml( $pRequest, $pFooterHtml = '' ) {
		$inline = !empty( $pRequest['inline'] );
		return '<div class="bt-wallet-pay'.( $inline ? ' bt-wallet-inline' : '' ).'" data-bt-wallet-pay="'.htmlspecialchars( json_encode( $pRequest ), ENT_QUOTES ).'"'.( $inline ? ' style="display:none"' : '' ).'>'
			.'<input type="hidden" name="payment_nonce" value="" />'
			.'<input type="hidden" name="payment_wallet_amount" value="'.htmlspecialchars( (string)BitBase::getParameter( $pRequest, 'amount', '' ), ENT_QUOTES ).'" />'
			.'<div class="bt-wallet-button"></div>'
			.'<p class="help-block bt-wallet-message" role="status"></p>'
			.$pFooterHtml
			.'</div>';
	}

	// Confirmation page: the wallet button that takes the place of the submit button.
	// Empty for a typed card, so the page keeps its own button.
	public function getSubmitHtml( $pOrder, $pPaymentParams ) {
		$ret = '';
		if( $wallet = $this->getWalletTender( $pPaymentParams ) ) {
			$changeLink = '<a href="'.zen_href_link( FILENAME_CHECKOUT_PAYMENT, '', 'SSL' ).'">'.tra( 'Use a different payment method' ).'</a>';
			$charge = $this->getWalletCharge( $pOrder, $pPaymentParams );
			if( $charge && in_array( $wallet, $this->getOfferedTenders( $charge['currency'] ), TRUE ) && ($request = $this->getWalletRequest( $charge['currency'] )) ) {
				$request['wallet'] = $wallet;
				$request['amount'] = $charge['amount'];
				$ret = $this->getWalletPayHtml( $request, '<p>'.$changeLink.'</p>' );
			} else {
				$ret = '<div class="alert alert-warning">'.sprintf( tra( '%s is not available right now.' ), $this->getWalletTitle( $wallet ) ).' '.$changeLink.'</div>';
			}
		}
		return $ret;
	}

	// Token, card type, last four, MMYY expiry and holder of the card a transaction charged,
	// from whichever detail block the gateway returned.
	protected function getTransactionCardDetails( $pTransaction ) {
		$ret = array( 'token' => NULL, 'card_type' => '', 'last4' => '', 'expires' => '', 'owner' => '' );
		$details = NULL;
		foreach( array( 'applePayCardDetails', 'androidPayCardDetails', 'paypalDetails', 'venmoAccountDetails', 'creditCardDetails' ) as $detailKey ) {
			if( isset( $pTransaction->$detailKey ) && is_object( $pTransaction->$detailKey ) ) {
				$details = $pTransaction->$detailKey;
				break;
			}
		}
		if( $details ) {
			$read = function( $pKeys ) use ( $details ) {
				foreach( $pKeys as $key ) {
					if( isset( $details->$key ) && (string)$details->$key !== '' ) {
						return (string)$details->$key;
					}
				}
				return '';
			};
			if( ($token = $read( array( 'token' ) )) !== '' ) {
				$ret['token'] = $token;
			}
			// Google reports the customer's own card as the source card; the virtual card is the device token
			// the gateway prefixes a wallet card type with the wallet name ("Apple Pay - Visa")
			$ret['card_type'] = trim( preg_replace( '/^(Apple|Google|Android) Pay\s*-\s*/i', '', $read( array( 'sourceCardType', 'cardType', 'virtualCardType' ) ) ) );
			$ret['last4'] = $read( array( 'sourceCardLast4', 'last4', 'virtualCardLast4' ) );
			if( $ret['last4'] === '' && preg_match( '/(\d{4})\s*$/', $read( array( 'paymentInstrumentName', 'sourceDescription' ) ), $matches ) ) {
				$ret['last4'] = $matches[1];
			}
			if( ($month = $read( array( 'expirationMonth' ) )) !== '' && ($year = $read( array( 'expirationYear' ) )) !== '' ) {
				$ret['expires'] = str_pad( $month, 2, '0', STR_PAD_LEFT ).substr( $year, -2 );
			}
			$ret['owner'] = $read( array( 'cardholderName' ) );
			if( $ret['owner'] === '' && ($payerEmail = $read( array( 'payerEmail' ) )) !== '' ) {
				// PayPal: there is no card, the payer's PayPal identity is what staff reconcile against
				$ret['owner'] = substr( trim( $read( array( 'payerFirstName' ) ).' '.$read( array( 'payerLastName' ) ).' '.$payerEmail ), 0, 64 );
			}
			if( $ret['owner'] === '' && ($venmoUser = $read( array( 'username' ) )) !== '' ) {
				// Venmo: the payer's Venmo username
				$ret['owner'] = substr( $venmoUser, 0, 64 );
			}
		}
		return $ret;
	}

	protected function getNonceErrorCode( $pResult ) {
		if( isset( $pResult->errors ) && is_object( $pResult->errors ) && method_exists( $pResult->errors, 'deepAll' ) ) {
			foreach( $pResult->errors->deepAll() as $error ) {
				if( in_array( (string)$error->code, self::$mNonceErrorCodes, TRUE ) ) {
					return (string)$error->code;
				}
			}
		}
		return '';
	}

	protected function getValidationErrorCode( $pResult ) {
		if( isset( $pResult->errors ) && is_object( $pResult->errors ) && method_exists( $pResult->errors, 'deepAll' ) ) {
			foreach( $pResult->errors->deepAll() as $error ) {
				if( !empty( $error->code ) ) {
					return (string)$error->code;
				}
			}
		}
		return '';
	}
	// }}}

    /**
     * Initialize the Braintree object for communication to the processing gateways
     */
    function braintree_init() {

        if ($this->getModuleConfigValue( '_MERCHANTID' ) != '' && $this->getModuleConfigValue( '_PUBLICKEY' ) != '' && $this->getModuleConfigValue( '_PRIVATEKEY' ) != '') {

            Braintree_Configuration::environment($this->getModuleConfigValue( '_SERVER' ));
            Braintree_Configuration::merchantId($this->getModuleConfigValue( '_MERCHANTID' ));
            Braintree_Configuration::publicKey($this->getModuleConfigValue( '_PUBLICKEY' ));
            Braintree_Configuration::privateKey($this->getModuleConfigValue( '_PRIVATEKEY' ));
        } else {
            return FALSE;
        }
    }

}
