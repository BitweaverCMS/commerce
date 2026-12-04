<?php
/**
 * @package bitcommerce
 * @author spiderr <spiderr@bitweaver.org>
 *
 * Copyright (c) 2013 bitweaver.org
 * All Rights Reserved. See below for details and a complete list of authors.
 * This source file is subject to the GNU GENERAL PUBLIC LICENSE. See http://www.gnu.org/licenses/gpl.html for details
 */

require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommercePluginBase.php' );

abstract class CommercePluginPaymentBase extends CommercePluginBase {

/*
	var $payment_type;
	var $payment_expires;
	var $payment_owner;
	var $payment_number;
	var $payment_ref_id;
*/
	public function __construct() {
		parent::__construct();
	}

	public function getPaymentNumber( $pPaymentParams, $pPrivatize = FALSE ) {
		$ret = $this->getParameter( $pPaymentParams, 'payment_number' );
		if( $pPrivatize ) {
			$ret = $this->privatizePaymentNumber( $ret );
		}
		return $ret;
	}

	public function privatizePaymentNumber( $pPaymentNumber ) {
		// default does nother
		return $pPaymentNumber;
	}

	public function getPaymentExpires( $pPaymentParams ) {
		$expMonth = $expYear = '';

		if( $expMonth = (int)$this->getParameter( $pPaymentParams, 'payment_expires_month' ) ) {
			if( $expMonth > 12 || $expMonth < 1 ) {
				$expMonth = '';
			} elseif( $expMonth < 10 ) {
				$expMonth = '0'.$expMonth;
			}
		}
		if( $expMonth && ($expYear = (int)$this->getParameter( $pPaymentParams, 'payment_expires_year' )) ) {
			if( $expYear < 10 ) {
				$expYear = '0'.$expYear;
			} elseif( $expYear > 1000 ) {
				$expYear = $expYear % 1000;
			}
		}

		return $expMonth.$expYear;
	}

	public function getPaymentType( $pPaymentParams ) {
		return $this->getParameter( $pPaymentParams, 'payment_type' );
	}

	public function getPaymentOwner( $pPaymentParams ) {
		return $this->getParameter( $pPaymentParams, 'payment_owner' );
	}

	protected function getModuleType() {
		return 'payment';
	}

	protected function saveSessionDetails() {
		foreach( $this->getSessionVars() as $var ) {
			$_SESSION[$var] = $this->$var;
		}	
	}

	public function prepPayment( $pOrder, $pPaymentParams ) {
		global $gBitUser;
		$logHash = array();

		$logHash['user_id'] = $gBitUser->mUserId;
		$logHash['orders_id'] = $this->getParameter( $pPaymentParams, 'orders_id' );
		$logHash['payment_number'] = $this->getPaymentNumber( $pPaymentParams, TRUE );
		$logHash['payment_expires'] = $this->getPaymentExpires( $pPaymentParams );
		$logHash['payment_type'] = $this->getPaymentType( $pPaymentParams );
		$logHash['payment_owner'] = $this->getPaymentOwner( $pPaymentParams );
		$logHash['ip_address'] = BitBase::getParameter( $_SERVER, 'REMOTE_ADDR', '' );
		$logHash['payment_module'] = $this->code;
		$logHash['payment_number'] = $this->getPaymentNumber( $pPaymentParams, TRUE );

		$logHash['customers_id'] = BitBase::getParameter( $pOrder->customer, 'customers_id' );
		$logHash['customers_email'] = BitBase::getParameter( $pOrder->customer, 'email_address', '' );
		$logHash['num_cart_items'] = count( $pOrder->contents );

		$logHash['address_company'] = BitBase::getParameter( $pOrder->delivery, 'company', '' );
		$logHash['address_street_address'] = BitBase::getParameter( $pOrder->delivery, 'street_address', '' );
		$logHash['address_suburb'] = BitBase::getParameter( $pOrder->delivery, 'suburb', '' );
		$logHash['address_city'] = BitBase::getParameter( $pOrder->delivery, 'city', '' );
		$logHash['address_state'] = BitBase::getParameter( $pOrder->delivery, 'state', '' );
		$logHash['address_postcode'] = BitBase::getParameter( $pOrder->delivery, 'postcode', '' );
		$logHash['address_country'] = BitBase::getParameter( $pOrder->delivery, 'countries_iso_code_2', '' );

		// We assume a default error, and let payment method set the success
		$logHash['is_success'] = 'n';
		$logHash['exchange_rate'] = BitBase::getParameter( $pOrder->info, 'currency_value', 1 );
		$logHash['payment_status'] = 'default';
		$logHash['payment_amount'] = $this->getParameter( $pPaymentParams, 'payment_amount', 0 );
		$logHash['payment_currency'] = $this->getParameter( $pPaymentParams, 'payment_currency', DEFAULT_CURRENCY );
		$logHash['payment_mode'] = 'charge';

		return $logHash;
	}

	/**
	 * Classify a failed attempt: 'customer' (expected decline/bad card data) or 'infra'.
	 * Unknown gateway codes default to infra so new failure modes still page staff.
	 */
	public function classifyPaymentFailure( $pLogHash, $pErrors = NULL ) {
		if( $pErrors === NULL ) {
			$pErrors = $this->mErrors;
		}

		$processMsg = BitBase::getParameter( $pErrors, 'process_payment', '' );
		if( !empty( $pErrors['curl_errno'] ) || stripos( $processMsg, 'CURL ERROR' ) !== FALSE ) {
			return 'infra';
		}
		if( stripos( $processMsg, 'has not implemented' ) !== FALSE ) {
			return 'infra';
		}
		if( BitBase::getParameter( $pLogHash, 'payment_result' ) === 'exception' ) {
			return 'infra';
		}

		foreach( array( 'number', 'owner', 'date', 'cvv', 'charge_amount' ) as $field ) {
			if( !empty( $pErrors[$field] ) ) {
				return 'customer';
			}
		}

		return 'infra';
	}

	public function paymentStatusForFailure( $pClass, $pLogHash, $pErrors = NULL ) {
		if( $pErrors === NULL ) {
			$pErrors = $this->mErrors;
		}
		if( $pClass === 'infra' ) {
			return 'infra';
		}
		foreach( array( 'number', 'owner', 'date', 'cvv' ) as $field ) {
			if( !empty( $pErrors[$field] ) ) {
				return 'invalid';
			}
		}
		return 'declined';
	}

	function getTransactionReference() {
		// default implementation
		return NULL;
	}

	function selection( $pDefaults = array() ) {
		return array( 'id' => $this->code, 'module' => $this->title );
	}

	function getDefaultCurrency() {
		return DEFAULT_CURRENCY;
	}

	function getSupportedCurrencies() {
		return array( DEFAULT_CURRENCY );
	}

	protected function isCurrencySupported( $pCurrency ) {
		// Can charge natively in the specified currency
		$gatewayCurrencies = $this->getSupportedCurrencies();
		return in_array( $pCurrency, $gatewayCurrencies ) ;
	}

	public function getProcessedOrdersStatus() {
		return $this->getModuleConfigValue( '_ORDERS_STATUS_ID', DEFAULT_ORDERS_STATUS_ID );
	}

	// TRUE when a successful processPayment() has collected the money. A module that only
	// records a promise to pay returns FALSE, and cannot settle an amount that is already due.
	public function collectsPayment() {
		return TRUE;
	}

	public function verifyPayment( $pOrder, &$pPaymentParams, &$pSessionParams ) {

		global $gBitUser, $currencies;
		$pPaymentParams['payment_email'] = BitBase::getParameter( $pOrder->customer, 'email_address', $gBitUser->getField('email') );
		$pPaymentParams['payment_user_id'] = BitBase::getParameter( $pOrder->customer, 'user_id', $gBitUser->getField('user_id') );

		if( !empty( $pPaymentParams['payment_ref_id'] ) && empty( $pPaymentParams['charge_amount'] ) ) {
			$this->mErrors['charge_amount'] = 'Invalid amount';
		} elseif( empty( $pPaymentParams['charge_amount'] ) ) {
			if( $pPaymentParams['charge_amount'] = $pOrder->getPaymentDue( $pPaymentParams ) ) {
				$pPaymentParams['charge_currency'] = DEFAULT_CURRENCY;
			} else {
				$this->mErrors['charge_amount'] = 'Invalid amount';
			}
		} elseif( empty( $pPaymentParams['charge_currency'] ) ) {
			$pPaymentParams['charge_currency'] = DEFAULT_CURRENCY;
			$pPaymentParams['currency_value'] = 1.0;
		}

		if( empty( $this->mErrors ) ) {
			if( !empty( $pPaymentParams['payment_ref_id'] ) ) {
				// reference transaction
				$pPaymentParams['orders_id'] = $pOrder->mOrdersId;
				$pPaymentParams['payment_currency'] = BitBase::getParameter( $pPaymentParams, 'charge_currency', DEFAULT_CURRENCY );
				// completed orders have a single joined 'name' field
				$pOrder->billing['firstname'] = substr( $pOrder->billing['name'], 0, strpos( $pOrder->billing['name'], ' ' ) );
				$pOrder->billing['lastname'] = substr( $pOrder->billing['name'], strpos( $pOrder->billing['name'], ' ' ) + 1 );
				$pOrder->delivery['firstname'] = substr( $pOrder->billing['name'], 0, strpos( $pOrder->billing['name'], ' ' ) );
				$pOrder->delivery['lastname'] = substr( $pOrder->billing['name'], strpos( $pOrder->billing['name'], ' ' ) + 1 );
			} else {
				if( !empty( $pPaymentParams['payment_parent_ref_id'] ) ) {
					// Parent transaction means we are referencing a previous order
				} else {
					// new transaction, Calculate the next expected order id, keep orders_id in SESSION so failed orders reuse the same sequence number
					$pPaymentParams['orders_id'] = (!empty( $pSessionParams['orders_id'] ) ? $pSessionParams['orders_id'] : $pOrder->getNextOrderId());
					$pSessionParams['orders_id'] = $pPaymentParams['orders_id'];
				}
				$pPaymentParams['payment_currency'] = BitBase::getParameter( $pOrder->info, 'currency', DEFAULT_CURRENCY );
				$pOrder->info['payment_number'] = $this->getParameter( $pPaymentParams, 'payment_number' );
				$pOrder->info['payment_expires'] = $this->getPaymentExpires( $pPaymentParams );
				$pOrder->info['payment_type'] = $this->getParameter( $pPaymentParams, 'payment_type' );
				$pOrder->info['payment_owner'] = $this->getPaymentOwner( $pPaymentParams );
			}

			$defaultCurrency = $this->getDefaultCurrency();

			if( $this->isCurrencySupported( $pPaymentParams['payment_currency'] ) ) {
				$targetCurrency = $pPaymentParams['payment_currency'];
			} else {
				$targetCurrency = $defaultCurrency;
			}

			if( $targetCurrency == $pPaymentParams['charge_currency'] ) {
				$pPaymentParams['payment_amount'] = $pPaymentParams['charge_amount'];
				$pPaymentParams['payment_currency'] = $pPaymentParams['charge_currency'];
			} else {
				// we can't process the requested currency, we need to convert
				if( !empty( $pPaymentParams['currency_value'] ) ) {
					$convertedAmount = $pPaymentParams['payment_amount'] / $pPaymentParams['currency_value'];
				} else {
					$convertedAmount = $currencies->convert( $pPaymentParams['charge_amount'], $targetCurrency, $pPaymentParams['charge_currency'] );
				}

				$pPaymentParams['payment_amount'] = number_format( $convertedAmount, $currencies->get_decimal_places( $targetCurrency ), '.', '' ) ;
			}

			foreach( $this->getSessionVars() as $var ) {
				$this->$var = $this->getParameter( $pPaymentParams, $var, NULL );
			}

			$maxPayment = (int)$this->getModuleConfigValue('_PAYMENT_LIMIT_MAX');
			$minPayment = (int)$this->getModuleConfigValue('_PAYMENT_LIMIT_MIN');
			if( $pPaymentParams['payment_currency'] == $defaultCurrency ) {
				$maxPayment = $currencies->convert( $maxPayment, $pPaymentParams['charge_currency'], $defaultCurrency );
				$minPayment = $currencies->convert( $minPayment, $pPaymentParams['charge_currency'], $defaultCurrency );
			}

			if( $maxPayment && $pPaymentParams['charge_amount'] > $maxPayment ) {
				// purchase price exceeds payment limit
				$this->mErrors['charge_amount'] = 'Cart total is above the maximum limit '.$maxPayment;
			}

			if( $minPayment && $pPaymentParams['charge_amount'] < $minPayment ) {
				// purchase price exceeds payment limit
				$this->mErrors['charge_amount'] = 'Cart total is below the minimum limit '.$maxPayment;
			}

			$this->saveSessionDetails();

			if( $this->mErrors ) {
				$pSessionParams[$this->code.'_error'] = $this->mErrors;
			}
		}

		return count( $this->mErrors ) === 0;
	}

	public function processPayment( $pOrder, &$pPaymentParams, &$pSessionParams ) {
		$this->mErrors['process_payment'] = 'This modules has not implemented the ::processPayment method. ('.$this->code.')';
		return FALSE;
	}

	function confirmation( $pPaymentParams ) {
		return false;
	}

	function process_button( $pPaymentParams ) {
		return false;
	}

	// HTML that takes the place of the confirmation page's submit button, for a module that
	// finishes the payment in the browser (a wallet sheet). Empty keeps the page's own button.
	public function getSubmitHtml( $pOrder, $pPaymentParams ) {
		return '';
	}

	function get_error() {
		return false;
	}

	function javascript_validation() {
		return false;
	}

	/**
	* rows for com_configuration table as associative array of column => value
	*/
	protected function config() {
		$i = 10;
		return array_merge( parent::config(), array( 
			$this->getModuleKeyTrunk().'_ORDERS_STATUS_ID' => array(
				'configuration_title' => 'Initial Order Status',
				'configuration_description' => 'Orders made with this payment module will be set to the status.',
				'sort_order' => $i++,
				'configuration_value' => '20',
				'set_function' => 'zen_cfg_pull_down_order_statuses(',
				'use_function' => 'zen_get_order_status_name',
			),
			$this->getModuleKeyTrunk().'_ZONE' => array(
				'configuration_title' => 'Payment Zone',
				'configuration_description' => 'If a zone is selected, only enable this payment method for that zone.',
				'sort_order' => $i++,
				'set_function' => 'zen_cfg_pull_down_zone_classes(',
				'use_function' => 'zen_get_zone_class_title',
			),
			$this->getModuleKeyTrunk().'_PAYMENT_LIMIT_MAX' => array(
				'configuration_title' => 'Maximum Payment Limit',
				'configuration_description' => 'Maximum this payment method can accept in your store\'s default currency',
				'sort_order' => $i++,
			),
			$this->getModuleKeyTrunk().'_PAYMENT_LIMIT_MIN' => array(
				'configuration_title' => 'Minimum Payment Limit',
				'configuration_description' => 'Minimum this payment method can accept in your store\'s default currency',
				'sort_order' => $i++,
			),
		) );
	}

}
