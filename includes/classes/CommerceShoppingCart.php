<?php
// :vim:tabstop=4:
// +--------------------------------------------------------------------+
// | Copyright (c) 2005-2010 bitcommerce.org							|
// | http://www.bitcommerce.org											|
// | This source file is subject to version 2.0 of the GPL license		|
// +--------------------------------------------------------------------+
// | Portions Copyright (c) 2003 The zen-cart developers				|
// | Portions Copyright (c) 2003 osCommerce								|	
// +--------------------------------------------------------------------+
//

require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceOrderBase.php' );

define( 'MAX_CART_QUANTITY', 9999999 );

class CommerceShoppingCart extends CommerceOrderBase {
	public $content_type;

	// Abstract methods implementation
	public function getDelivery() {
		global $gBitCustomer;
		$ret = array();

		if( !empty( $this->delivery ) ) {
			$ret = $this->delivery;
		} elseif( $ret = BitBase::getParameter( $_SESSION, 'sendtohash' ) ) {
			
		} elseif( ($selAddress = $gBitCustomer->getAddress( BitBase::getParameter( $_SESSION, 'sendto', $gBitCustomer->getDefaultAddressId() ) ))
			   || ($selAddress = $gBitCustomer->getAddress( $gBitCustomer->getDefaultAddressId() )) ) {
			foreach( $selAddress as $key => $value ) {
				$ret[str_replace( 'entry_', '', $key)] = $value;
			}
			if( !empty( $_SESSION['cart_zone_id'] ) ) {
				$ret['zone_id'] = (int)$selAddress['entry_zone_id'];
			}
			$_SESSION['country_id'] = NULL;

			// cache for subsequent calls
			$this->delivery = $ret;
		}

		return $ret;
	}

	public function getBilling() {
		global $gBitCustomer;
		$ret = array();

		if( !empty( $this->billing ) ) {
			$ret = $this->billing;
		} elseif( $ret = BitBase::getParameter( $_SESSION, 'billtohash' ) ) {
			
		} elseif( $selAddress = $gBitCustomer->getAddress( BitBase::getParameter( $_SESSION, 'billto', $gBitCustomer->getDefaultAddressId() ) ) ) {
			foreach( $selAddress as $key => $value ) {
				$ret[str_replace( 'entry_', '', $key)] = $value;
			}
			if( !empty( $_SESSION['cart_zone_id'] ) ) {
				$ret['zone_id'] = (int)$selAddress['entry_zone_id'];
			}
			$_SESSION['country_id'] = NULL;

			// cache for subsequent calls
			$this->billing = $ret;
		}

		return $ret;
	}


	function load() {
		global $gBitUser;

		$this->contents = array();

		$whereSql = '';

		$bindVars[] = session_id();
		if( $gBitUser->isRegistered() ) {
			$whereSql = " OR `customers_id` = ?";
			$bindVars[] = $gBitUser->mUserId;
		}

		$query = "SELECT `customers_basket_id` AS `hash_key`, cb.* FROM " . TABLE_CUSTOMERS_BASKET . " cb WHERE `cookie`=? $whereSql ORDER BY cb.`customers_basket_id` DESC";
		if( $products = $this->mDb->getAssoc( $query, $bindVars ) ) {
			foreach( $products as $basketId=>$basketProduct ) {
				$this->contents[$basketProduct['products_key']] = $basketProduct;

				$query = "SELECT cba.`products_options_id`||'='||cba.`products_options_values_id` AS `hash_key`, cba.`products_options_id`, cba.`products_options_values_id`, cba.`products_options_values_text`, cpa.`products_options_values_name`, cpo.`products_options_name`
						  FROM " . TABLE_CUSTOMERS_BASKET_ATTRIBUTES . " cba
							INNER JOIN " . TABLE_PRODUCTS_ATTRIBUTES . " cpa ON ( cba.products_options_values_id=cpa.products_options_values_id )
							LEFT JOIN " . TABLE_PRODUCTS_OPTIONS . " cpo ON( cba.products_options_id=cpo.products_options_id )
						  WHERE cba.`customers_basket_id` = ?
						  ORDER BY cpo.`products_options_sort_order`, cpa.`products_options_sort_order`";
				if( $this->contents[$basketProduct['products_key']]['attributes'] =  $this->mDb->getAssoc( $query, array( $basketId ) ) ) {
					foreach( $this->contents[$basketProduct['products_key']]['attributes'] as $productsOptionsKey=>$attribute ) {
						$this->contents[$basketProduct['products_key']]['attributes_values'][$productsOptionsKey] = $attribute['products_options_values_id'];
					}
				}
			}
		}

		$this->cleanup();
	}

	function reset() {
		global $gBitUser;

		$this->contents = array();
		$this->quantity = NULL;
		$this->total = NULL;
		$this->weight = NULL;
		$this->content_type = false;

		// shipping adjustment
		$this->free_shipping_item = 0;
		$this->free_shipping_price = 0;
		$this->free_shipping_weight = 0;

		$selectColumn = $gBitUser->isRegistered() ? 'customers_id' : 'cookie' ;
		$selectValue = $gBitUser->isRegistered() ? $gBitUser->mUserId : session_id();
		$sql = "DELETE FROM " . TABLE_CUSTOMERS_BASKET_ATTRIBUTES . " WHERE `customers_basket_id` IN (SELECT `customers_basket_id` FROM " . TABLE_CUSTOMERS_BASKET . " WHERE $selectColumn = ?)";
		$this->mDb->query($sql, array( $selectValue ) );
		$sql = "DELETE FROM " . TABLE_CUSTOMERS_BASKET . " where `$selectColumn` = ?";
		$this->mDb->query($sql, array( $selectValue ) );
	}

	/**
	 * Coerce a cart quantity to a non-negative number. Empty or non-numeric
	 * input is 0 so PHP 8 does not TypeError on int + string.
	 */
	protected function numericCartQuantity( $pQty ) {
		if( is_int( $pQty ) || is_float( $pQty ) ) {
			return $pQty < 0 ? 0 : $pQty;
		}
		if( !is_string( $pQty ) || !preg_match( '/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $pQty ) ) {
			return 0;
		}
		return 0 + $pQty;
	}

	function addToCart($pProductsId, $pQty = '1', $attributes = array(), $notify = true) {
		global $gBitUser, $gCommerceSystem;
		$cartItemKey = $this->getUniqueCartItemKey( $pProductsId, $attributes );
		$pQty = $this->numericCartQuantity( $pQty );

		if ($notify == true) {
			$_SESSION['new_products_id_in_cart'] = $cartItemKey;
		}

		$addQty = $this->get_quantity( $cartItemKey, $attributes ) + $pQty;
		// overflow protection
		if( $addQty > MAX_CART_QUANTITY ) {
			$addQty = MAX_CART_QUANTITY;
		}

		$this->StartTrans();
		if ($this->in_cart($cartItemKey)) {
			$this->updateQuantity( $cartItemKey, $addQty );
		} elseif( $exists = $this->mDb->GetOne( "SELECT `products_id` FROM " . TABLE_PRODUCTS . " WHERE `products_id`=?", array( (int)zen_get_prid( $cartItemKey ) ) ) ) {
			$selectColumn = $gBitUser->isRegistered() ? 'customers_id' : 'cookie' ;
			$selectValue = $gBitUser->isRegistered() ? $gBitUser->mUserId : session_id();

			if( $gCommerceSystem->getConfig( 'QUANTITY_DECIMALS' ) && strpos( (string)$addQty, '.' ) !== FALSE ) {
				$addQty = preg_replace('/[0]+$/','', (string)$addQty);
			}

			// insert into database
			$sql = "INSERT INTO " . TABLE_CUSTOMERS_BASKET . " (`$selectColumn`, `products_key`, `products_id`, `products_quantity`, `date_added`) values ( ?, ?, ?, ?, ? )";
			$this->mDb->query( $sql, array( $selectValue, $cartItemKey, zen_get_prid( $cartItemKey ), $addQty, date('Ymd') ) );
			$basketId = $this->mDb->GetOne( "SELECT MAX(`customers_basket_id`) FROM " . TABLE_CUSTOMERS_BASKET . " WHERE `products_key`=? AND `$selectColumn`=?", array( $cartItemKey, $selectValue ) );

			if (is_array($attributes)) {
				reset($attributes);
				foreach( $attributes as $option=>$value ) {
					if (is_array($value) ) {
						reset($value);
						foreach( $value AS $optValId =>$optVal ) {
							$sql = "INSERT INTO  " . TABLE_CUSTOMERS_BASKET_ATTRIBUTES . " (`customers_basket_id`, `products_options_id`, `products_options_key`, `products_options_values_id`, `products_options_values_text`) VALUES ( ?, ?, ?, ?, ? )";
							$bindVars = array( $basketId, (int)$option, $option.'='.$optValId, (int)$optValId, ($optVal!=$optValId ? $optVal : NULL) );
							$this->mDb->query($sql, $bindVars );
						}
					} else {
						// update db insert to include attribute value_text. This is needed for text attributes.
						$sql = "INSERT INTO " . TABLE_CUSTOMERS_BASKET_ATTRIBUTES . " (`customers_basket_id`, `products_options_id`, `products_options_key`, `products_options_values_id`, `products_options_values_text`) VALUES (?, ?, ?, ?, ?)";
						$bindVars = array( $basketId, (int)$option, $option, (int)$value, (!is_numeric( $value ) ? $value : NULL) );
						$this->mDb->query( $sql, $bindVars );
					}
				}
			}
		}

		$this->CompleteTrans();
		$this->cleanup();

		$this->load();
	}

	function emptyCart() {
		foreach( array_keys( $this->contents ) as $productsKey ) {
			$this->updateQuantity( $productsKey, 0 );
		}
	}

	////
	// Return a unique product key based on attributes, used for ensuring uniqueness for shopping cart items
	public static function getUniqueCartItemKey( $prid, $params ) {
		if( (is_array($params)) && (!strstr($prid, ':')) ) {
			$uprid = $prid;
			foreach( $params as $option=>$value ) {
				if (is_array($value)) {
					foreach( $value as $opt=>$val ) {
						$uprid .= '{' . $option . '}' . trim($opt).':'.trim($val);
					}
				} else {
					$uprid .= '{' . $option . '}' . trim($value);
				}
			}
			return $prid . ':' . md5($uprid);
		} else {
			return $prid;
		}
	}


	function verifyQuantity( $pProductsKey, $pQty ) {

		$pQty = (int)$pQty;

		if( $product = $this->getProductObject( $pProductsKey ) ) {
			// verify qty to add
			$add_max = $product->getField( 'products_quantity_order_max' );
			$cart_qty = $gBitCustomer->mCart->in_cart_mixed($_REQUEST['products_id']);
			$new_qty = zen_get_buy_now_qty($_REQUEST['products_id']);
			if (($add_max == 1 and $cart_qty == 1)) {
				// do not add
				$new_qty = 0;
			} else {
				// adjust quantity if needed
				if (($new_qty + $cart_qty > $add_max) and $add_max != 0) {
					$new_qty = $add_max - $cart_qty;
				}
			}
			if( !empty( $adjust_max ) && $adjust_max == 'true' ) {
				$messageStack->add_session('header', ERROR_MAXIMUM_QTY . ' - ' . zen_get_products_name($prodId), 'caution');
			}

			if( is_object( $product ) && $pQty > $product->getField( 'products_quantity_order_max' ) ) { 
				// we are trying to add quantity greater than max purchable quantity
				$pQty = $product->getField( 'products_quantity_order_max' );
			}	
		} else {
			// product couldn't load, delete from card
			$pQty = 0;
		}
		return $pQty;
	}

	function verifyCheckout() {
		global $gCommerceSystem;
		foreach( $this->contents AS $cartItemKey => $productsHash ) {
			$product = $this->getProductObject( $cartItemKey );
			$check_quantity = $productsHash['products_quantity'];
			$check_quantity_min = $product->getField( 'products_quantity_order_min' );
			
			// Check quantity min
			if ($new_check_quantity = $this->in_cart_mixed( $cartItemKey ) ) {
				$check_quantity = $new_check_quantity;
			}

			$fix_once = 0;
			if ($check_quantity < $check_quantity_min) {
				$fix_once ++;
				$this->mErrors['checkout'][$cartItemKey] = tra( 'Product: ' ) . $product->getTitle() . tra( ' ... Quantity Units errors - ' ) . tra( 'You ordered a total of: ' ) . $check_quantity	. ' <span class="alertBlack">' . $product->getQuantityMinUnitsDisplay() . '</span> ';
			}

			// Check Quantity Units if not already an error on Quantity Minimum
			if ($fix_once == 0) {
				$check_units = $product->getField( 'products_quantity_order_units' );
				if ( fmod($check_quantity,$check_units) != 0 ) {
					$this->mErrors['checkout'][$cartItemKey] = tra( 'Product: ' ) . $product->getTitle() . tra( ' ... Quantity Units errors - ' ) . tra( 'You ordered a total of: ' ) . $check_quantity	. ' <span class="alertBlack">' . $product->getQuantityMinUnitsDisplay() . '</span> ';
				}
			}

			// Check if the required stock is available. If insufficent stock is available return an out of stock message
			if ( $gCommerceSystem->getConfig( 'STOCK_CHECK' ) && !$gCommerceSystem->getConfig( 'STOCK_ALLOW_CHECKOUT' ) ) {
				if( !$product->getField( 'products_quantity' ) && !$product->getField( 'products_virtual' ) ) {
					if( $gCommerceSystem->getConfig( 'STOCK_ALLOW_CHECKOUT' ) ) {
						$this->mErrors['checkout'][$cartItemKey] = tra( 'Products marked with ' . STOCK_MARK_PRODUCT_OUT_OF_STOCK . ' are out of stock.<br />Items not in stock will be placed on backorder.' );
					} else {
						$this->mErrors['checkout'][$cartItemKey] = tra( 'Products marked with ' . STOCK_MARK_PRODUCT_OUT_OF_STOCK . ' are out of stock or there are not enough in stock to fill your order.<br />Please change the quantity of products marked with (' . STOCK_MARK_PRODUCT_OUT_OF_STOCK . '). Thank you' );
					}
				}
			}




		}
		return( empty( $this->mErrors['checkout'] ) );
	}

	/**
	* FALSE when an item requires an order deadline (CommerceProduct::isDeadlineRequired) and the
	* checkout parameters have no valid deadline_date. Errors are in mErrors['deadline'].
	**/
	function verifyDeadline( $pSessionParams ) {
		unset( $this->mErrors['deadline'] );
		$deadline = trim( (string)BitBase::getParameter( $pSessionParams, 'deadline_date', '' ) );
		// After the Christmas last order day checkout shows no deadline box, so none can be required.
		if( ( $deadline === '' || strtotime( $deadline ) === FALSE ) && self::getChristmasPhase() != 'closed' ) {
			foreach( array_keys( $this->contents ) as $cartItemKey ) {
				$product = $this->getProductObject( $cartItemKey );
				if( $product && $product->isDeadlineRequired( $this->contents[$cartItemKey] ) ) {
					$this->mErrors['deadline'][$cartItemKey] = $product->getTitle().tra( ' requires an Order Deadline. Enter the date you need this order by.' );
				}
			}
		}
		if( $christmasError = self::getChristmasError( $pSessionParams ) ) {
			$this->mErrors['deadline']['christmas'] = $christmasError;
		}
		return( empty( $this->mErrors['deadline'] ) );
	}

	/**
	* Christmas Mode: every checkout picks before, rush (with a date before the rush cutoff), or after.
	* Empty when the choice is complete or Christmas Mode is off.
	**/
	public static function getChristmasError( $pSessionParams ) {
		$ret = '';
		// Closed (after CHRISTMAS_MODE_LAST_ORDER): every order is After Christmas, nothing to choose.
		if( self::getChristmasPhase() == 'open' ) {
			$choice = BitBase::getParameter( $pSessionParams, 'christmas_delivery' );
			if( !in_array( $choice, array( 'before', 'rush', 'after' ), TRUE ) ) {
				$ret = tra( 'Choose when you need this order: by Christmas, rush, or after Christmas.' );
			} else {
				// Shipping chosen so far ($_SESSION['shipping'], see CommerceShipping::quoteToHash)
				$shipping = BitBase::getParameter( $pSessionParams, 'shipping' );
				$shipping = is_array( $shipping ) ? $shipping : array();
				$shipTitle = BitBase::getParameter( $shipping, 'title', tra( 'the selected shipping' ) );
				$rushBefore = self::getChristmasRushBefore();
				if( $choice == 'rush' && !self::isChristmasRushOffered() ) {
					// A Rush chosen before the cart changed, or posted without the card on the page.
					$ret = tra( 'Rush is not available for the items in your cart. Choose By Christmas or After Christmas.' );
				} elseif( $choice == 'rush' ) {
					$deadline = (string)BitBase::getParameter( $pSessionParams, 'deadline_date', '' );
					$rushArrival = (string)BitBase::getParameter( $shipping, 'rush_delivery_date', '' );
					if( $deadline === '' || $deadline >= $rushBefore || $deadline < date( 'Y-m-d' ) ) {
						$ret = tra( 'Rush delivery needs the date you need it by, before' ).' '.date( 'F j', strtotime( $rushBefore ) ).'.';
					} elseif( $rushArrival !== '' && $rushArrival >= $rushBefore ) {
						$ret = tra( 'With' ).' '.$shipTitle.', '.tra( 'a Rush order cannot arrive before' ).' '.date( 'F j', strtotime( $rushBefore ) ).'. '.tra( 'Choose faster shipping, or By Christmas.' );
					} elseif( $rushArrival !== '' && $deadline < $rushArrival ) {
						$ret = tra( 'With' ).' '.$shipTitle.', '.tra( 'the earliest Rush delivery is' ).' '.date( 'l, F j', strtotime( $rushArrival ) ).'. '.tra( 'Choose that date or later, or faster shipping.' );
					}
				} elseif( $choice == 'before' ) {
					$arrival = substr( (string)BitBase::getParameter( $shipping, 'delivery_date', '' ), 0, 10 );
					$deliverBy = self::getChristmasDeliverBy();
					if( $arrival !== '' && $arrival > $deliverBy ) {
						$ret = tra( 'With' ).' '.$shipTitle.', '.tra( 'delivery is estimated for' ).' '.date( 'l, F j', strtotime( $arrival ) ).', '.tra( 'after' ).' '.date( 'F j', strtotime( $deliverBy ) ).'. '.tra( 'Choose Rush or faster shipping.' );
					}
				}
			}
		}
		return $ret;
	}

	/**
	* Rush order cutoff, HHMM: an order placed after CHRISTMAS_MODE_RUSH_CUTOFF (default 1200) starts production the next business day.
	**/
	public static function getChristmasRushCutoff() {
		global $gCommerceSystem;
		$cutoff = trim( (string)$gCommerceSystem->getConfig( 'CHRISTMAS_MODE_RUSH_CUTOFF', '1200' ) );
		return preg_match( '/^\d{3,4}$/', $cutoff ) ? (int)$cutoff : 1200;
	}

	/**
	* TRUE on a weekday that is not a holiday (BitDate::getHolidays).
	**/
	public static function isBusinessDay( $pDate ) {
		$time = strtotime( substr( $pDate, 0, 10 ).' 12:00' );
		$holidays = BitDate::getHolidays( date( 'Y', $time ) );
		return date( 'N', $time ) < 6 && !isset( $holidays[date( 'Y-m-d', $time )] );
	}

	/**
	* Y-m-d that is $pDays business days after $pDate.
	**/
	public static function addBusinessDays( $pDate, $pDays ) {
		$time = strtotime( substr( $pDate, 0, 10 ).' 12:00' );
		while( $pDays > 0 ) {
			$time = strtotime( '+1 day', $time );
			if( self::isBusinessDay( date( 'Y-m-d', $time ) ) ) {
				$pDays--;
			}
		}
		return date( 'Y-m-d', $time );
	}

	/**
	* Business days after $pFrom up to and including $pTo (0 when $pTo is not later).
	**/
	public static function countBusinessDays( $pFrom, $pTo ) {
		$ret = 0;
		$time = strtotime( substr( $pFrom, 0, 10 ).' 12:00' );
		$end = strtotime( substr( $pTo, 0, 10 ).' 12:00' );
		while( $ret < 60 && ($time = strtotime( '+1 day', $time )) <= $end ) {
			if( self::isBusinessDay( date( 'Y-m-d', $time ) ) ) {
				$ret++;
			}
		}
		return $ret;
	}

	/**
	* Earliest arrival, Y-m-d, of a Rush (expedited) order for one shipping method: the fulfiller's
	* expedite days ($pOrigin['expedite_days']) from today, one more after the rush cutoff or on a
	* non-business day, plus the method's transit (business days from $pShipDate to $pDeliveryDate).
	* NULL when the method has no delivery estimate. Never later than the normal $pDeliveryDate.
	**/
	public static function getChristmasRushArrival( $pOrigin, $pShipDate, $pDeliveryDate ) {
		$ret = NULL;
		$shipDate = !empty( $pShipDate ) ? $pShipDate : BitBase::getParameter( $pOrigin, 'ship_date' );
		if( !empty( $pDeliveryDate ) && !empty( $shipDate ) ) {
			$ret = substr( $pDeliveryDate, 0, 10 );
			$expediteDays = BitBase::getParameter( $pOrigin, 'expedite_days' );
			if( is_numeric( $expediteDays ) ) {
				$today = date( 'Y-m-d' );
				$days = (int)$expediteDays;
				if( (int)date( 'Hi' ) > self::getChristmasRushCutoff() || !self::isBusinessDay( $today ) ) {
					$days++;
				}
				$rushArrival = self::addBusinessDays( self::addBusinessDays( $today, $days ), self::countBusinessDays( $shipDate, $ret ) );
				if( $rushArrival < $ret ) {
					$ret = $rushArrival;
				}
			}
		}
		return $ret;
	}

	/**
	* Rush cutoff, Y-m-d: a needed-by date earlier than CHRISTMAS_MODE_RUSH_BEFORE (MM-DD, default 12-20)
	* is a rush order (fee when CHRISTMAS_MODE_FEE is expedite).
	**/
	public static function getChristmasRushBefore( $pTime = NULL ) {
		global $gCommerceSystem;
		$rushBefore = trim( (string)$gCommerceSystem->getConfig( 'CHRISTMAS_MODE_RUSH_BEFORE', '12-20' ) );
		if( !preg_match( '/^\d\d-\d\d$/', $rushBefore ) ) {
			$rushBefore = '12-20';
		}
		return date( 'Y', $pTime ?? time() ).'-'.$rushBefore;
	}

	/**
	* TRUE between CHRISTMAS_MODE_START and CHRISTMAS_MODE_END (MM-DD, inclusive; a window may wrap the
	* new year). Off when either setting is empty or not MM-DD.
	**/
	public static function isChristmasMode( $pTime = NULL ) {
		global $gCommerceSystem;
		$start = trim( (string)$gCommerceSystem->getConfig( 'CHRISTMAS_MODE_START', '' ) );
		$end = trim( (string)$gCommerceSystem->getConfig( 'CHRISTMAS_MODE_END', '' ) );
		if( !preg_match( '/^\d\d-\d\d$/', $start ) || !preg_match( '/^\d\d-\d\d$/', $end ) ) {
			return FALSE;
		}
		$today = date( 'm-d', $pTime ?? time() );
		return ($start <= $end) ? ($today >= $start && $today <= $end) : ($today >= $start || $today <= $end);
	}

	/**
	* The date a Before Christmas order is stored with (deadline_date), Y-m-d: CHRISTMAS_MODE_DELIVER_BY
	* (MM-DD, default 12-24) in the current year.
	**/
	public static function getChristmasDeliverBy( $pTime = NULL ) {
		global $gCommerceSystem;
		$deliverBy = trim( (string)$gCommerceSystem->getConfig( 'CHRISTMAS_MODE_DELIVER_BY', '12-24' ) );
		if( !preg_match( '/^\d\d-\d\d$/', $deliverBy ) ) {
			$deliverBy = '12-24';
		}
		return date( 'Y', $pTime ?? time() ).'-'.$deliverBy;
	}

	/**
	* 'expedite' when a rush order adds the Expedited Processing fee (ot_expedite), else 'none'.
	**/
	public static function getChristmasFee() {
		global $gCommerceSystem;
		return $gCommerceSystem->getConfig( 'CHRISTMAS_MODE_FEE', 'none' ) == 'expedite' ? 'expedite' : 'none';
	}

	/**
	* Whether checkout offers the Rush choice: before the rush cutoff, and when Rush carries the expedite fee
	* (CHRISTMAS_MODE_FEE = expedite), only for a cart the fee can be charged on: the Expedited Processing
	* module active and every item expeditable. Otherwise Rush would be an expedite without its fee.
	* $pCart defaults to the customer's cart; the answer is kept for the request (isExpeditable loads parts).
	**/
	public static function isChristmasRushOffered( $pCart = NULL ) {
		global $gBitCustomer, $gCommerceSystem;
		static $sOffered = array();
		$cart = $pCart ? $pCart : ( !empty( $gBitCustomer->mCart ) ? $gBitCustomer->mCart : NULL );
		$key = $cart ? spl_object_id( $cart ) : 0;
		if( !isset( $sOffered[$key] ) ) {
			// Open phase only: getChristmasRushBefore() is in the current year, so in January (a window wrapping
			// the new year) today would otherwise be "before" the rush cutoff.
			$sOffered[$key] = self::getChristmasPhase() == 'open'
				&& date( 'Y-m-d' ) < self::getChristmasRushBefore()
				&& ( self::getChristmasFee() != 'expedite'
					|| ( !self::isChristmasExpediteOff() && $gCommerceSystem->isConfigActive( 'MODULE_ORDER_TOTAL_EXPEDITE_STATUS' ) && $cart && $cart->isExpeditable() ) );
		}
		return $sOffered[$key];
	}

	/**
	* A Christmas Mode MM-DD setting, or '' when empty or not MM-DD.
	**/
	protected static function getChristmasMonthDay( $pConfigKey ) {
		global $gCommerceSystem;
		$ret = trim( (string)$gCommerceSystem->getConfig( $pConfigKey, '' ) );
		return preg_match( '/^\d\d-\d\d$/', $ret ) ? $ret : '';
	}

	/**
	* TRUE when today (m-d) is on or after $pMonthDay within the Christmas Mode window. A day before
	* CHRISTMAS_MODE_START is the January side of a window that wraps the new year, so it is after.
	**/
	protected static function isChristmasOnOrAfter( $pMonthDay, $pTime = NULL ) {
		$today = date( 'm-d', $pTime ?? time() );
		return $pMonthDay !== '' && self::isChristmasMode( $pTime ) && ( $today >= $pMonthDay || $today < self::getChristmasMonthDay( 'CHRISTMAS_MODE_START' ) );
	}

	/**
	* 'off' outside Christmas Mode; 'closed' after CHRISTMAS_MODE_LAST_ORDER (MM-DD, the last day By Christmas
	* and Rush are offered) through CHRISTMAS_MODE_END: no choice, no deadline box, every order After Christmas;
	* else 'open'. An empty CHRISTMAS_MODE_LAST_ORDER means no closed phase.
	**/
	public static function getChristmasPhase( $pTime = NULL ) {
		$ret = 'off';
		if( self::isChristmasMode( $pTime ) ) {
			$lastOrder = self::getChristmasMonthDay( 'CHRISTMAS_MODE_LAST_ORDER' );
			$today = date( 'm-d', $pTime ?? time() );
			// After the last order day, or the January side of a window that wraps the new year.
			$ret = ( $lastOrder !== '' && ( $today > $lastOrder || $today < self::getChristmasMonthDay( 'CHRISTMAS_MODE_START' ) ) ) ? 'closed' : 'open';
		}
		return $ret;
	}

	/**
	* TRUE from CHRISTMAS_MODE_EXPEDITE_OFF (MM-DD) through CHRISTMAS_MODE_END: Expedited Processing (ot_expedite)
	* is not offered at all, and with CHRISTMAS_MODE_FEE = expedite neither is Rush. Empty never hides it.
	**/
	public static function isChristmasExpediteOff( $pTime = NULL ) {
		return self::isChristmasOnOrAfter( self::getChristmasMonthDay( 'CHRISTMAS_MODE_EXPEDITE_OFF' ), $pTime );
	}

	function updateQuantity( $pProductsKey, $pQty ) {
		global $gBitUser;

		// overflow protection
		if( $pQty > MAX_CART_QUANTITY ) {
			$pQty = MAX_CART_QUANTITY;
		}

		$selectColumn = $gBitUser->isRegistered() ? 'customers_id' : 'cookie' ;
		$selectValue = $gBitUser->isRegistered() ? $gBitUser->mUserId : session_id();
		if( $basketId = $this->mDb->getOne( "SELECT `customers_basket_id` FROM " . TABLE_CUSTOMERS_BASKET . " WHERE `$selectColumn` = ? AND `products_key` = ?", array( $selectValue, $pProductsKey ) ) ) {
			// Request quantities arrive as strings. abs() rejects those on PHP 8.
			$pQty = abs( (float)$pQty );
			if( !empty( $pQty ) ) {
				// TODO products *can* take decimal values, and that needs to be handled here
				$this->contents[$pProductsKey]['products_quantity'] = $pQty;
				$sql = "UPDATE " . TABLE_CUSTOMERS_BASKET . " SET `products_quantity` = ?  WHERE `customers_basket_id` = ?";
				$this->mDb->query($sql, array( $pQty, $basketId ) );
			} else {
				// because of foreign key constraints, need to delete attributes first, then the product
				$sql = "DELETE FROM " . TABLE_CUSTOMERS_BASKET_ATTRIBUTES . " where `customers_basket_id`=?";
				$this->mDb->query($sql, array( $basketId ) );
				$sql = "DELETE FROM " . TABLE_CUSTOMERS_BASKET . " where `customers_basket_id`=?";
				$this->mDb->query($sql, array( $basketId ) );
				unset( $this->contents[$pProductsKey] );
			}
		} else {
			unset( $this->contents[$pProductsKey] );
		}
		$this->calculate( TRUE );
	}

	function cleanup() {
		reset($this->contents);
		foreach( array_keys( $this->contents ) as $key ) {
			if( empty( $this->contents[$key]['products_quantity'] ) || $this->contents[$key]['products_quantity'] <= 0 || !$this->getProductObject( $key ) ) {
				$this->updateQuantity( $key, 0 );
			}
		}
	}

	function count_contents() {	// get total number of items in cart
		$total_items = 0;
		if (is_array($this->contents)) {
			reset($this->contents);
			foreach( array_keys( $this->contents ) AS $k ) {
				$total_items += $this->contents[$k]['products_quantity'];
			}
		}

		return $total_items;
	}

	function get_quantity($pProductsId) {
		$ret = 0;
		$keys = array_keys( $this->contents );
		foreach( $keys AS $k ) {
			if( !strpos( $pProductsId, ':' ) ) {
				$productId = (strpos( $k, ':' ) ? substr( $k, 0, strpos( $k, ':' ) ) : $k);
			} else {
				$productId = $k;
			}
			if( $productId == $pProductsId ) {
				$ret += $this->contents[$k]['products_quantity'];
			}
		}
		return( $ret );
	}

	function in_cart( $pProductsId ) {
		return( $this->get_quantity( $pProductsId ) > 0 );
	}


	function get_product_id_list() {
		$product_id_list = '';
		if (is_array($this->contents)) {
			reset($this->contents);
			foreach( array_keys( $this->contents ) AS $cartItemKey ) {
				$product_id_list .= ', ' . zen_db_input($cartItemKey);
			}
		}

		return substr($product_id_list, 2);
	}

	// calculates totals
	function calculate( $pForceRecalculate=FALSE ) {
		if( is_null( $this->total ) || $pForceRecalculate ) {
			$this->subtotal = 0;
			$this->total = 0;
			$this->weight = 0;
			$this->quantity = 0;

			// shipping adjustment
			$this->free_shipping_item = 0;
			$this->free_shipping_price = 0;
			$this->free_shipping_weight = 0;

			if( !is_array($this->contents) ) {
				 return 0;
			}

			reset($this->contents);
			foreach( array_keys( $this->contents ) as $cartItemKey ) {
				$qty = $this->contents[$cartItemKey]['products_quantity'];
				// $cartItemKey will be unique joined string of products_id:hash for cart, eg: 17054:be19531ba04f4dc3fd33bca49a16dca8 
				$prid = zen_get_prid( $cartItemKey );

				// products price
				$product = $this->getProductObject( $prid );
				// sometimes 0 hash things can get stuck in cart.
				if( $product && $product->isValid() ) {
					// make sure this file is included. weird state had it missing
					require_once(DIR_FS_FUNCTIONS . 'functions_taxes.php');
					$productAttributes = !empty( $this->contents[$cartItemKey]['attributes'] ) ? $this->contents[$cartItemKey]['attributes'] : array();
					$products_tax = zen_get_tax_rate($product->getField('products_tax_class_id'));
					$purchasePrice = $product->getPurchasePrice( $qty, $productAttributes );
					$onetimeCharges = $product->getOneTimeCharges( $qty, $productAttributes );

					$productWeight = $product->getWeight( $qty, $productAttributes );
					$productsTotal = zen_add_tax( (($purchasePrice * $qty) + $onetimeCharges), $products_tax);

					// shipping adjustments
					if (($product->getField('product_is_always_free_ship') == 1) || $product->isVirtual( $this->contents[$cartItemKey] ) || (preg_match( '/^GIFT/', (string)$product->getField( 'products_model', '' ) ))) {
						$this->free_shipping_item += $qty;
						$this->free_shipping_price += $productsTotal;
						$this->free_shipping_weight += $productWeight;
					}

					$this->total += $productsTotal;
					$this->subtotal += $productsTotal;
					$this->weight += $productWeight;
					$this->quantity += $qty;
				}
			}
		}
	}

	public function getProductHash( $pProductsKey ) {
		 global $gBitProduct, $currencies;

		$productHash = array();

		$product = $this->getProductObject( $pProductsKey );
		if( $product && $product->isValid() ) {
			$prid = $product->mProductsId;

			$productHash = $product->mInfo;
			$productHash['attributes'] = $this->contents[$pProductsKey]['attributes'];
			$productHash['attributes_values'] = $this->getParameter( $this->contents[$pProductsKey], 'attributes_values' );
			// this is the stock quantity coming out of mInfo
			unset( $productHash['products_quantity'] );
			$productHash['id'] = $pProductsKey;
			$productHash['name'] = $product->getField('products_name');
			$productHash['purchase_group_id'] = $product->getField('purchase_group_id');
			$productHash['model'] = $product->getField('products_model');
			$productHash['display_url'] = $product->getDisplayUrl();
			$productHash['image'] = $product->getField('products_image');
			$productHash['image_url'] = $product->getImageUrl();
			$productHash['products_quantity'] = (!empty( $this->contents[$pProductsKey]['products_quantity'] ) ? $this->contents[$pProductsKey]['products_quantity'] : NULL);
			$productHash['commission'] = $product->getCommissionUserCharges();
			$productHash['weight'] = $product->getWeight( $productHash['products_quantity'], $productHash['attributes'] );
			$productHash['price'] = $product->getPurchasePrice( $productHash['products_quantity'], $productHash['attributes'] );
			$productHash['quantity_discount'] = 0;
			// the one-unit price is what the line would pay without its quantity tier; a caller's combined-quantity
			// floor (CommerceProduct::setDiscountQuantityFloor) is suspended for that comparison so the tier shows
			$floor = CommerceProduct::$sDiscountQuantityFloor;
			CommerceProduct::$sDiscountQuantityFloor = array();
			$basePrice = $product->getPurchasePrice( 1, $productHash['attributes'] );
			CommerceProduct::$sDiscountQuantityFloor = $floor;
			if( $basePrice > $productHash['price'] ) {
				$productHash['quantity_discount'] = 100 - round( $productHash['price'] / $basePrice * 100 );
			}

			$productHash['tax_rate'] = zen_get_tax_rate( $product->getField( 'products_tax_class_id' ) );
			$productHash['final_price'] = $productHash['price'];
			$productHash['final_price_display'] = $currencies->display_price( $productHash['final_price'] , $productHash['tax_rate'], $productHash['products_quantity'] );
			$productHash['onetime_charges'] = $product->getOneTimeCharges( $productHash['products_quantity'], $productHash['attributes'] );
			$productHash['onetime_charges_display'] = $currencies->display_price($productHash['onetime_charges'], $productHash['tax_rate'], 1);
			$productHash['tax_class_id'] = $product->getField('products_tax_class_id');
			$productHash['tax'] = $product->getField('tax_rate');
			$productHash['tax_description'] = $product->getField('tax_description');
		}

		return $productHash;
	}


	function show_total() {
		$this->calculate();

		return $this->total;
	}

	function show_weight( $pUnit=NULL ) {
		$this->calculate();
		$ret = $this->weight;
		if( strtolower( $pUnit ?? '' ) == 'kg' ) {
			$ret *= .45359;
		}

		return $ret;
	}

	function generate_cart_id($length = 5) {
		return zen_create_random_value($length, 'digits');
	}

	function get_content_type($gv_only = 'false') {

		$this->content_type = false;
		$gift_voucher = 0;

		if ( $this->count_contents() > 0 ) {
			reset($this->contents);
			foreach( array_keys( $this->contents ) as $cartItemKey ) {
				if( $product = $this->getProductObject( $cartItemKey ) ) {
					if( preg_match( '/^GIFT/', (string)$product->getField( 'products_model', '' ) ) ) {
						$gift_voucher += $product->getPurchasePrice( $this->contents[$cartItemKey]['products_quantity'], $this->contents[$cartItemKey]['attributes'] );
					}
					if (isset($this->contents[$cartItemKey]['attributes'])) {
						reset($this->contents[$cartItemKey]['attributes']);
						foreach( $this->contents[$cartItemKey]['attributes'] as $value ) {
							$virtual_check_query = "SELECT COUNT(*) as `total`
													FROM " . TABLE_PRODUCTS_ATTRIBUTES . " pa
														INNER JOIN " . TABLE_PRODUCTS_ATTRIBUTES_DOWNLOAD . " pad ON(pa.`products_options_values_id` = pad.`products_options_values_id`)
													WHERE pa.`products_options_values_id` = ?";

							$virtualCount = $this->mDb->getOne( $virtual_check_query, array( (int)$value ) );

							if ($virtualCount > 0) {
								switch ($this->content_type) {
									case 'physical':
										$this->content_type = 'mixed';
											if ($gv_only == 'true') {
												return $gift_voucher;
											} else {
												return $this->content_type;
											}
										break;
									default:
										$this->content_type = 'virtual';
										break;
								}
							} else {
								switch ($this->content_type) {
									case 'virtual':
										if ($product->getField( 'products_virtual' ) == '1') {
											$this->content_type = 'virtual';
										} else {
											$this->content_type = 'mixed';
											if ($gv_only == 'true') {
												return $gift_voucher;
											} else {
												return $this->content_type;
											}
										}
										break;
									case 'physical':
										if ($product->getField( 'products_virtual' ) == '1') {
											$this->content_type = 'mixed';
											if ($gv_only == 'true') {
												return $gift_voucher;
											} else {
												return $this->content_type;
											}
										} else {
											$this->content_type = 'physical';
										}
										break;
									default:
										if ($product->getField( 'products_virtual' ) == '1') {
											$this->content_type = 'virtual';
										} else {
											$this->content_type = 'physical';
										}
								}
							}
						}
					} else {
						switch ($this->content_type) {
							case 'virtual':
								if ($product->getField( 'products_virtual' ) == '1') {
									$this->content_type = 'virtual';
								} else {
									$this->content_type = 'mixed';
									if ($gv_only == 'true') {
										return $gift_voucher;
									} else {
										return $this->content_type;
									}
								}
								break;
							case 'physical':
								if ($product->getField( 'products_virtual' ) == '1') {
									$this->content_type = 'mixed';
									if ($gv_only == 'true') {
										return $gift_voucher;
									} else {
										return $this->content_type;
									}
								 } else {
									$this->content_type = 'physical';
								 }
								break;
							default:
								if( $product->getField( 'products_virtual' ) == '1') {
									$this->content_type = 'virtual';
								 } else {
									$this->content_type = 'physical';
								 }
						}
					}
				}
			}
		} else {
			$this->content_type = 'physical';
		}

		if ($gv_only == 'true') {
			return $gift_voucher;
		} else {
			return $this->content_type;
		}
	}

	function __sleep() {
		unset( $this->mProductObjects );
		return array( 'contents', 'total', 'weight', 'content_type' );
	}

	function unserialize($broken) {
		foreach ($broken as $key => $value) {
			if (gettype($this->$key) != "user function")
				$this->$key = $value;
		}
	}

	// check mixed min/units
	function in_cart_mixed($pProductsKey) {
		// if nothing is in cart return 0
		if (!is_array($this->contents)) return 0;

		if( is_array( $pProductsKey ) ) {
			$pProductsKey = current( $pProductsKey );
		}
		// check if mixed is on
		$productQtyMixed = $this->mDb->GetOne("select `products_quantity_mixed` from " . TABLE_PRODUCTS .  " where `products_id` ='" .	zen_get_prid( $pProductsKey ) . "'");

		// if mixed attributes is off return qty for current attribute selection
		if( $productQtyMixed == '0' ) {
			return $this->get_quantity($pProductsKey);
		}

		// compute total quantity regardless of attributes
		$in_cart_mixed_qty = 0;
		$chk_products_id= zen_get_prid($pProductsKey);

		// reset($this->contents); // breaks cart
		$check_contents = $this->contents;
		foreach( array_keys( $check_contents ) AS $pProductsKey ) {
			$test_id = zen_get_prid($pProductsKey);
			if ($test_id == $chk_products_id) {
				$in_cart_mixed_qty += $check_contents[$pProductsKey]['products_quantity'];
			}
		}
		return $in_cart_mixed_qty;
	}

	// check mixed discount_quantity
	function in_cart_mixed_discount_quantity( $pProductsId ) {
		// if nothing is in cart return 0
		$ret = 0;

		if( is_array( $this->contents ) ) {
			// check if mixed is on
			$chk_products_id= zen_get_prid( $pProductsId );
			if( $hasMixedQuantity = $this->mDb->getOne("select `products_mixed_discount_qty` from " . TABLE_PRODUCTS . " where `products_id` =?", array( zen_get_prid( $chk_products_id ) ) ) ) {
				// compute total quantity regardless of attributes
				// reset($this->contents); // breaks cart
				$check_contents = $this->contents;
				foreach( array_keys( $check_contents ) as $products_key ) {
					$test_id = zen_get_prid($products_key);
					if ($test_id == $chk_products_id) {
						$ret += $check_contents[$products_key]['products_quantity'];
					}
				}
			} else {
				$ret = $this->get_quantity( $pProductsId );
			}
		}
				
		return $ret;
	}

	// $check_what is the fieldname example: 'products_is_free'
	// $check_value is the value being tested for - default is 1
	// Syntax: $gBitCustomer->mCart->in_cart_check('product_is_free','1');
	function in_cart_check($check_what, $check_value='1') {
		// if nothing is in cart return 0
		if (!is_array($this->contents)) return 0;

		// compute total quantity for field
		$in_cart_check_qty=0;

		reset($this->contents);
		foreach( array_keys( $this->contents ) AS $cartItemKey ) {
			$testing_id = zen_get_prid($cartItemKey);
			// check if field it true
			$product_check = $this->mDb->getOne("select " . $check_what . " as `check_it` from " . TABLE_PRODUCTS .  " where `products_id` = ?" , array( $testing_id ) );
			if( $product_check == $check_value ) {
				$in_cart_check_qty += $this->contents[$cartItemKey]['products_quantity'];
			}
		}
		return $in_cart_check_qty;
	}

	// gift voucher only
	function gv_only() {
		$gift_voucher = $this->get_content_type(true);
		return $gift_voucher;
	}

}

