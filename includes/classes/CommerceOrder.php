<?php
//
// +------------------------------------------------------------------------+
// |zen-cart Open Source E-commerce											|
// +------------------------------------------------------------------------+
// | Copyright (c) 2003 The zen-cart developers								|
// |																		|
// | http://www.zen-cart.com/index.php										|
// |																		|
// | Portions Copyright (c) 2003 osCommerce									|
// +------------------------------------------------------------------------+
// | This source file is subject to version 2.0 of the GPL license,			|
// | that is bundled with this package in the file LICENSE, and is			|
// | available through the world-wide-web at the following url:				|
// | http://www.zen-cart.com/license/2_0.txt.								|
// | If you did not receive a copy of the zen-cart license and are unable 	|
// | to obtain it through the world-wide-web, please send a note to			|
// | license@zen-cart.com so we can mail you a copy immediately.			|
// +------------------------------------------------------------------------+
// $Id$
//

require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceOrderBase.php' );

class CommerceOrder extends CommerceOrderBase {
	public $mOrdersId;
	public $info, $totals, $customer, $content_type, $email_low_stock, $products_ordered_attributes, $products_ordered_email, $mPayments = array();

	function __construct() {
		parent::__construct();
		$this->init();
	}

	protected function init() {
		$this->info = array();
		$this->totals = array();
		$this->subtotal = 0;
		$this->contents = array();
		$this->customer = array();
	}

	// Abstract methods implementation
	public function getDelivery() {
		return $this->delivery;
	}

	public function getBilling() {
		return $this->billing;
	}

	public function getProductHash( $pProductsKey ) {
		return BitBase::getParameter( $this->contents, $pProductsKey );
	}

	// Called at various times. This function calulates the total value of the order that the
	// credit will be appled aginst. This varies depending on whether the credit class applies
	// to shipping & tax
	function getField( $pFieldName, $pDefault = NULL ) {
		$ret = (isset( $this->info[$pFieldName] ) && (!empty( $this->info[$pFieldName] ) || is_numeric( $this->info[$pFieldName] )) ? $this->info[$pFieldName] : $pDefault );
		return $ret;
	}
	public function displayOrderProductData( $opid ) {
		if( $this->isValid() && $this->contents[$opid] ) {
			$ordersProduct = $this->contents[$opid];
			if( $productObject = $this->getProductObject( $ordersProduct['products_id'] ) ) {
				$ordersProductFile = BITCOMMERCE_PKG_PATH.'pages/'.$ordersProduct['type_handler'].'_info/orders_product_inc.php';
				$productObject->displayOrderData( $ordersProduct );
			}
		}
	}

	// Option ids from the query string, long text from the request body.
	// A posted `id` array replaces the same option key; nested text merges.
	public static function mergeRequestOptionIds() {
		$selected = array();
		if( !empty( $_GET['id'] ) && is_array( $_GET['id'] ) ) {
			$selected = $_GET['id'];
		}
		if( !empty( $_POST['id'] ) && is_array( $_POST['id'] ) ) {
			foreach( $_POST['id'] as $optionId => $value ) {
				if( is_array( $value ) && isset( $selected[$optionId] ) && is_array( $selected[$optionId] ) ) {
					foreach( $value as $valueId => $valueText ) {
						$selected[$optionId][$valueId] = $valueText;
					}
				} else {
					$selected[$optionId] = $value;
				}
			}
		}
		return $selected;
	}

	// Cart field names for one purchased line. Numeric option values go on the
	// query string. Text (and any saved free-text) stays off that string.
	public static function reorderCartFields( $pAttributes ) {
		$textType = defined( 'PRODUCTS_OPTIONS_TYPE_TEXT' ) ? (int)PRODUCTS_OPTIONS_TYPE_TEXT : 1;
		$checkType = defined( 'PRODUCTS_OPTIONS_TYPE_CHECKBOX' ) ? (int)PRODUCTS_OPTIONS_TYPE_CHECKBOX : 3;
		$fileType = defined( 'PRODUCTS_OPTIONS_TYPE_FILE' ) ? (int)PRODUCTS_OPTIONS_TYPE_FILE : 4;
		$readType = defined( 'PRODUCTS_OPTIONS_TYPE_READONLY' ) ? (int)PRODUCTS_OPTIONS_TYPE_READONLY : 5;
		$fields = array();
		$query = array();
		$scalar = array();
		$skippedFile = FALSE;
		if( is_array( $pAttributes ) ) {
			foreach( $pAttributes as $attr ) {
				if( empty( $attr['products_options_id'] ) || empty( $attr['products_options_values_id'] ) ) {
					continue;
				}
				$optionId = (int)$attr['products_options_id'];
				$valueId = (int)$attr['products_options_values_id'];
				$type = isset( $attr['products_options_type'] ) ? (int)$attr['products_options_type'] : -1;
				if( $type === $fileType ) {
					$skippedFile = TRUE;
					continue;
				}
				if( $type === $readType ) {
					continue;
				}
				$text = isset( $attr['products_options_values_text'] ) ? (string)$attr['products_options_values_text'] : '';
				if( $type === $textType || $text !== '' ) {
					$fields[] = array( 'name' => 'id['.$optionId.']['.$valueId.']', 'value' => $text );
					continue;
				}
				if( $type === $checkType ) {
					$fields[] = array( 'name' => 'id['.$optionId.']['.$valueId.']', 'value' => (string)$valueId );
					$query['id'][$optionId][$valueId] = $valueId;
					continue;
				}
				$scalar[$optionId] = $valueId;
			}
		}
		foreach( $scalar as $optionId => $valueId ) {
			$fields[] = array( 'name' => 'id['.$optionId.']', 'value' => (string)$valueId );
			$query['id'][$optionId] = $valueId;
		}
		return array(
			'fields' => $fields,
			'query' => !empty( $query ) ? http_build_query( $query ) : '',
			'skipped_file' => $skippedFile,
		);
	}

	// `id[opt]` and `id[opt][value]` names from reorderCartFields(), as addToCart() expects them.
	public static function attributeHashFromReorderFields( $pFields ) {
		$hash = array();
		if( is_array( $pFields ) ) {
			foreach( $pFields as $field ) {
				if( empty( $field['name'] ) || !preg_match( '/^id\[(\d+)\](?:\[(\d+)\])?$/', $field['name'], $match ) ) {
					continue;
				}
				if( isset( $match[2] ) && $match[2] !== '' ) {
					$hash[$match[1]][$match[2]] = $field['value'];
				} else {
					$hash[$match[1]] = $field['value'];
				}
			}
		}
		return $hash;
	}

	// Add every purchased line to the cart at the ordered quantity and options.
	public function addLinesToCart( $pCart ) {
		$added = 0;
		if( is_object( $pCart ) && is_array( $this->contents ) ) {
			foreach( $this->contents as $line ) {
				if( empty( $line['products_id'] ) ) {
					continue;
				}
				$qty = !empty( $line['products_quantity'] ) ? $line['products_quantity'] : 1;
				$attrs = 0;
				if( !empty( $line['reorder']['fields'] ) ) {
					$attrs = self::attributeHashFromReorderFields( $line['reorder']['fields'] );
					if( empty( $attrs ) ) {
						$attrs = 0;
					}
				}
				$pCart->addToCart( $line['products_id'], $qty, $attrs );
				$added++;
			}
		}
		return $added;
	}

	public static function optionTypeMap() {
		global $gBitDb;
		$langId = !empty( $_SESSION['languages_id'] ) ? (int)$_SESSION['languages_id'] : 1;
		$map = array();
		if( $rows = $gBitDb->getAll( "SELECT `products_options_id`, `products_options_type` FROM " . TABLE_PRODUCTS_OPTIONS . " WHERE `language_id`=?", array( $langId ) ) ) {
			foreach( $rows as $row ) {
				$map[$row['products_options_id']] = $row['products_options_type'];
			}
		}
		return $map;
	}

	/**
	 * Bind value for com_orders.orders_id (signed 32-bit). Longer digit strings
	 * such as phone numbers overflow integer and abort the list query.
	 *
	 * @param string $pValue
	 * @return string|null
	 */
	protected static function searchIdBind( $pValue ) {
		$value = trim( (string)$pValue );
		if( !preg_match( '/^\d+$/', $value ) ) {
			return NULL;
		}
		$significant = ltrim( $value, '0' );
		if( $significant === '' ) {
			$significant = '0';
		}
		if( strlen( $significant ) > 10 || ( strlen( $significant ) === 10 && strcmp( $significant, '2147483647' ) > 0 ) ) {
			return NULL;
		}
		return $value;
	}

	/**
	 * Bind value for com_orders.order_total numeric(14,2): at most 12 digits
	 * before the decimal point and 2 after.
	 *
	 * @param string $pValue
	 * @return string|null
	 */
	protected static function searchTotalBind( $pValue ) {
		$value = trim( (string)$pValue );
		if( !preg_match( '/^-?\d+(?:\.\d+)?$/', $value ) ) {
			return NULL;
		}
		$unsigned = ltrim( $value, '-' );
		$parts = explode( '.', $unsigned, 2 );
		$whole = ltrim( $parts[0], '0' );
		if( $whole === '' ) {
			$whole = '0';
		}
		if( strlen( $whole ) > 12 ) {
			return NULL;
		}
		if( isset( $parts[1] ) && strlen( $parts[1] ) > 2 ) {
			return NULL;
		}
		return $value;
	}

	/**
	 * Telephone columns are stored with or without punctuation. Strip the
	 * common separators so a digit search matches either form.
	 *
	 * @param string $pColumn qualified column, already quoted by the caller
	 * @return string
	 */
	protected static function phoneDigitsExpr( $pColumn ) {
		$expr = $pColumn;
		foreach( array( '-', ' ', '(', ')', '+', '.' ) as $char ) {
			$expr = "REPLACE($expr, '$char', '')";
		}
		return $expr;
	}

	public static function getList( $pListHash ) {
		global $gBitDb, $gBitSystem;
		$bindVars = array();
		$ret = array();
		$selectSql = ''; $joinSql = ''; $whereSql = '';

		$comparison = $pListHash['orders_status_comparison'] ?? '=';
		if( !in_array( $comparison, array( '=', '<', '>', '<=', '>=', '<>', '!=' ), TRUE ) ) {
			$comparison = '=';
		}

		if( !empty( $pListHash['user_id'] ) ) {
			$whereSql .= ' AND `customers_id`=? ';
			$bindVars[] = $pListHash['user_id'];
		}

		if( isset( $pListHash['orders_status_id'] ) ) {
			$whereSql .= ' AND co.`orders_status_id`'.$comparison.'? ';
			$bindVars[] = $pListHash['orders_status_id'];
		}

		if( empty( $pListHash['sort_mode'] ) ) {
			$pListHash['sort_mode'] = 'co.orders_id_desc';
		}
		if( empty( $pListHash['max_records'] ) ) {
			$pListHash['max_records'] = -1;
		}

		if( !empty( $pListHash['search'] ) ) {
			if( !empty( $pListHash['search_scope'] ) && $pListHash['search_scope'] == 'history' ) {
				$joinSql .= " INNER JOIN " . TABLE_ORDERS_STATUS_HISTORY . " osh ON(osh.`orders_id`=co.`orders_id`) ";
				$whereSql .= " AND LOWER(osh.`comments`) LIKE ? ";
				$bindVars[] = '%'.strtolower( $pListHash['search'] ).'%';
			} else {
				$whereSql .= " AND ( ";
				$whereSql .= " LOWER(`delivery_name`) like ? OR ";
				$bindVars[] = '%'.strtolower( $pListHash['search'] ).'%';
				$whereSql .= " LOWER(`billing_name`) like ? OR ";
				$bindVars[] = '%'.strtolower( $pListHash['search'] ).'%';
				$whereSql .= " LOWER(uu.`email`) like ? OR ";
				$bindVars[] = '%'.strtolower( $pListHash['search'] ).'%';
				foreach( array( 'customers_telephone', 'billing_telephone', 'delivery_telephone' ) as $phoneColumn ) {
					$whereSql .= " co.`$phoneColumn` LIKE ? OR ";
					$bindVars[] = '%'.$pListHash['search'].'%';
				}
				$phoneDigits = preg_replace( '/\D/', '', (string)$pListHash['search'] );
				if( is_string( $phoneDigits ) && strlen( $phoneDigits ) >= 7 ) {
					foreach( array( 'customers_telephone', 'billing_telephone', 'delivery_telephone' ) as $phoneColumn ) {
						$whereSql .= ' '.self::phoneDigitsExpr( 'co.`'.$phoneColumn.'`' ).' LIKE ? OR ';
						$bindVars[] = '%'.$phoneDigits.'%';
					}
				}
				$totalBind = self::searchTotalBind( $pListHash['search'] );
				if( $totalBind !== NULL ) {
					$whereSql .= " co.`order_total` = ? OR ";
					$bindVars[] = $totalBind;
				}
				$idBind = self::searchIdBind( $pListHash['search'] );
				if( $idBind !== NULL ) {
					$whereSql .= " co.`orders_id` = ? OR ";
					$bindVars[] = $idBind;
				}
				$whereSql .= " LOWER(uu.`real_name`) like ? ";
				$bindVars[] = '%'.strtolower( $pListHash['search'] ).'%';
				$whereSql .= " ) ";
			}
		}

		if( !empty( $pListHash['products_options_values_id'] ) ) {
			$joinSql .= " INNER JOIN " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " opa ON(opa.`orders_id`=co.`orders_id`) ";
			$whereSql .= ' AND opa.`products_options_values_id` = ?';
			$bindVars[] = $pListHash['products_options_values_id'];
		}

		if( !empty( $pListHash['products_type'] ) ) {
			$joinSql .= " INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(cop.`orders_id`=co.`orders_id`) INNER JOIN " . TABLE_PRODUCTS . " cp ON(cp.`products_id`=cop.`products_id`) ";
			$whereSql .= ' AND cp.`products_type` = ?';
			$bindVars[] = $pListHash['products_type'];
		}

		if( !empty( $pListHash['interests_id'] ) ) {
			$joinSql .= " INNER JOIN " . TABLE_CUSTOMERS_INTERESTS_MAP . " cim ON(cim.`customers_id`=co.`customers_id`)
						INNER JOIN " . TABLE_CUSTOMERS_INTERESTS . " ci ON(ci.`interests_id`=cim.`interests_id`) ";
			$whereSql .= ' AND cim.`interests_id` = ?';
			$bindVars[] = $pListHash['interests_id'];
		}

		if( !empty( $pListHash['period'] ) && !empty( $pListHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$gBitDb->SQLDate( zen_report_period( $pListHash['period'] ), '`date_purchased`' ).' = ?';
			$bindVars[] = $pListHash['timeframe'];
		}

		if( $gBitSystem->isPackageActive( 'stats' ) ) {
			$selectSql .= " , sru.`referer_url` ";
			$joinSql .= " LEFT JOIN `".BIT_DB_PREFIX."stats_referer_users_map` srum ON (srum.`user_id`=uu.`user_id`) 
							LEFT JOIN `".BIT_DB_PREFIX."stats_referer_urls` sru ON (sru.`referer_url_id`=srum.`referer_url_id`) ";
		}

		if( !empty( $whereSql ) ) {
			$whereSql =  preg_replace('/^ AND /',' WHERE ', $whereSql);
		}

		$listOrder = $gBitDb->convertListSortMode( $pListHash['sort_mode'], array(
			'co.orders_id', 'co.date_purchased', 'co.orders_status_id', 'co.order_total',
			'co.delivery_name', 'co.billing_name', 'uu.real_name', 'uu.email',
			'os.orders_status_name', 'purchase_time',
		), 'co.orders_id_desc' );
		$query = "SELECT co.`orders_id` AS `hash_key`, ot.`text` AS `order_total`, co.*, uu.*, os.*, ".$gBitDb->SQLDate( 'Y-m-d H:i', 'co.`date_purchased`' )." AS `purchase_time` $selectSql
					FROM " . TABLE_ORDERS . " co
						INNER JOIN " . TABLE_ORDERS_STATUS . " os ON(co.`orders_status_id`=os.`orders_status_id`)
						INNER JOIN `" . BIT_DB_PREFIX . "users_users` uu ON(co.`customers_id`=uu.`user_id`)
					$joinSql
						LEFT JOIN " . TABLE_ORDERS_TOTAL . " ot on (co.`orders_id` = ot.`orders_id` AND `class` = 'ot_total')
					$whereSql
					ORDER BY ".$listOrder;
		if( $rs = $gBitDb->query( $query, $bindVars, $pListHash['max_records'] ) ) {
			while( $row = $rs->fetchRow() ) {
				$ret[$row['orders_id']] = $row;
				if( !empty( $pListHash['recent_comment'] ) ) {
					if( $lastComment = $gBitDb->getRow( "SELECT osh.*, cu.`login` AS `comments_login`, ".$gBitDb->SQLDate( 'Y-m-d H:i', 'osh.`date_added`' )." as comments_time FROM " . TABLE_ORDERS_STATUS_HISTORY . " osh LEFT JOIN `" . BIT_DB_PREFIX . "users_users` cu ON (cu.`user_id`=osh.`user_id`) WHERE osh.`orders_id`=? AND osh.`comments` IS NOT NULL ORDER BY osh.`orders_status_history_id` DESC", array( $row['orders_id'] ) ) ) {
						$ret[$row['orders_id']]['comments_time'] = $lastComment['comments_time'];
						$ret[$row['orders_id']]['comments'] = $lastComment['comments'];
						$ret[$row['orders_id']]['format_guid'] = isset( $lastComment['format_guid'] ) ? $lastComment['format_guid'] : NULL;
						$ret[$row['orders_id']]['comments_html'] = self::formatHistoryComment( $lastComment );
						// Who wrote it: the order's customer, or anyone else (staff). Empty when no user is recorded.
						$ret[$row['orders_id']]['comments_by'] = empty( $lastComment['user_id'] ) ? '' : ($lastComment['user_id'] == $row['customers_id'] ? 'customer' : 'staff');
						$ret[$row['orders_id']]['comments_login'] = $lastComment['comments_login'] ?? '';
					}
				}
			}
		}
		if( !empty( $pListHash['orders_products'] ) && !empty( $ret ) ) {
			self::attachOrderProducts( $ret );
		}

		return( $ret );
	}

	/**
	 * Attach line items, attributes, reorder fields, and a thumbnail URL.
	 * Line items and attributes are loaded for the whole list, not once per order.
	 * skip_thumb_refresh keeps getImageUrlFromHash from loading each product.
	 */
	public static function attachOrderProducts( &$pOrders ) {
		global $gBitDb;
		$optionTypes = self::optionTypeMap();
		foreach( array_keys( $pOrders ) as $ordersId ) {
			$pOrders[$ordersId]['products'] = array();
		}
		$thumbByProduct = array();
		foreach( array_chunk( array_keys( $pOrders ), 500 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '?' ) );
			$sql = "SELECT cop.`orders_products_id` AS `hash_key`, cp.*, cop.*, lc.`user_id`, COALESCE(lcp.`pref_value`,'1') AS `print_version`, pt.`default_image`, pt.`type_class`, pt.`type_class_file`
					FROM " . TABLE_ORDERS_PRODUCTS . " cop
						INNER JOIN " . TABLE_PRODUCTS . " cp ON (cp.`products_id`=cop.`products_id`)
						INNER JOIN `" . BIT_DB_PREFIX . "liberty_content` lc ON (lc.`content_id`=cp.`content_id`)
						LEFT JOIN `" . BIT_DB_PREFIX . "liberty_content_prefs` lcp ON (lcp.`content_id`=lc.`content_id` AND lcp.`pref_name`='book_version')
						INNER JOIN " . TABLE_PRODUCT_TYPES . " pt ON (pt.`type_id`=cp.`products_type`)
					WHERE cop.`orders_id` IN ($in)";
			$lines = $gBitDb->getAssoc( $sql, $chunk );
			if( empty( $lines ) ) {
				$lines = array();
			}
			foreach( $lines as $lineId => $line ) {
				$ordersId = $line['orders_id'];
				if( !isset( $pOrders[$ordersId] ) ) {
					continue;
				}
				$line['skip_thumb_refresh'] = TRUE;
				$thumbKey = $line['products_id'] . ':' . $line['print_version'];
				if( !array_key_exists( $thumbKey, $thumbByProduct ) ) {
					$thumbByProduct[$thumbKey] = self::orderLineThumbUrl( $line );
				}
				if( !empty( $thumbByProduct[$thumbKey] ) ) {
					$line['products_image_url'] = $thumbByProduct[$thumbKey];
				}
				$pOrders[$ordersId]['products'][$lineId] = $line;
			}

			$sql = "SELECT copa.`orders_products_attributes_id` AS `hash_key`, copa.*
					FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " copa
					WHERE copa.`orders_id` IN ($in)";
			$orderAttributes = $gBitDb->getAssoc( $sql, $chunk );
			if( empty( $orderAttributes ) ) {
				continue;
			}
			$reorderRows = array();
			foreach( $orderAttributes as $att ) {
				$ordersId = $att['orders_id'];
				$lineId = $att['orders_products_id'];
				if( empty( $pOrders[$ordersId]['products'][$lineId] ) ) {
					continue;
				}
				$att['products_options_type'] = isset( $optionTypes[$att['products_options_id']] ) ? $optionTypes[$att['products_options_id']] : NULL;
				$label = $att['products_options_values_name'];
				if( !empty( $att['products_options_values_text'] ) ) {
					$label = $att['products_options_values_text'];
				}
				$pOrders[$ordersId]['products'][$lineId]['attributes'][$att['products_options_values_id']] = $label;
				$reorderRows[$ordersId][$lineId][] = $att;
			}
			foreach( $reorderRows as $ordersId => $linesForOrder ) {
				foreach( $linesForOrder as $lineId => $lineAttributes ) {
					$pOrders[$ordersId]['products'][$lineId]['reorder'] = self::reorderCartFields( $lineAttributes );
				}
			}
		}
	}

	protected static function orderLineThumbUrl( $pLine ) {
		$typeClass = !empty( $pLine['type_class'] ) ? $pLine['type_class'] : 'CommerceProduct';
		if( !class_exists( $typeClass ) && !empty( $pLine['type_class_file'] ) && file_exists( BIT_ROOT_PATH . $pLine['type_class_file'] ) ) {
			require_once( BIT_ROOT_PATH . $pLine['type_class_file'] );
		}
		if( !class_exists( $typeClass ) || !is_callable( array( $typeClass, 'getImageUrlFromHash' ) ) ) {
			return NULL;
		}
		return $typeClass::getImageUrlFromHash( $pLine, 'icon' );
	}

	/**
	 * Create an export hash from the data
	 *
	 * @access public
	 * @return export data
	 */
	function exportHash() {
		$ret = array();
		if( $this->isValid() ) {
			$ret = array_merge( array( 'orders_id' => $this->mOrdersId, 'info' => $this->info), array( 'delivery' => $this->delivery ), array( 'billing' => $this->billing ) );
		}
		return $ret;
	}

	protected function load() {
		global $gBitSystem;
		$ret = FALSE;

		if( $this->isValid() ) {
			$selectSql = '';
			$joinSql = '';

			if( $gBitSystem->isPackageActive( 'stats' ) ) {
				$selectSql .= " , sru.`referer_url` ";
				$joinSql .= " LEFT JOIN `".BIT_DB_PREFIX."stats_referer_users_map` srum ON (srum.`user_id`=uu.`user_id`) 
								LEFT JOIN `".BIT_DB_PREFIX."stats_referer_urls` sru ON (sru.`referer_url_id`=srum.`referer_url_id`) ";
			}

			$order_query = "SELECT co.*, uu.* $selectSql
							FROM " . TABLE_ORDERS . " co
								INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON(uu.`user_id`=co.`customers_id`)
								$joinSql
							WHERE co.`orders_id` = ?";
			$order = $this->mDb->query( $order_query, array( $this->mOrdersId ) );
			if( $order->RecordCount() ) {
				$totals_query = "SELECT `title`, `text`, `class`, `orders_value` FROM " . TABLE_ORDERS_TOTAL . " where `orders_id`=? ORDER BY `sort_order`";
				$totals = $this->mDb->query($totals_query, array( $this->mOrdersId ) );

				while (!$totals->EOF) {
					$this->totals[] = array('title' => $totals->fields['title'],
											'text' => $totals->fields['text'],
											'class' => $totals->fields['class'],
											'orders_value' => $totals->fields['orders_value']);
					$totals->MoveNext();
				}

				$this->mPayments = $this->mDb->getAssoc( "SELECT `orders_payments_id`, * FROM " . TABLE_ORDERS_PAYMENTS . " copay LEFT OUTER JOIN `".BIT_DB_PREFIX."users_users` uu ON( uu.`user_id`=copay.`user_id` ) WHERE `orders_id`=? ORDER BY payment_date", array(  $this->mOrdersId ) ); 

				$this->info = array('currency' => $order->fields['currency'],
									'currency_value' => $order->fields['currency_value'],
									'payment_method' => $order->fields['payment_method'],
									'payment_module_code' => $order->fields['payment_module_code'],
									'shipping_method' => $order->fields['shipping_method'],
									'shipping_method_code' => $order->fields['shipping_method_code'],
									'shipping_module_code' => $order->fields['shipping_module_code'],
									'shipping_tracking_number' => $order->fields['shipping_tracking_number'],
									'deadline_date' => $order->fields['deadline_date'],
									'estimated_ship_date' => $order->fields['estimated_ship_date'],
									'estimated_arrival_date' => $order->fields['estimated_arrival_date'],
									'coupon_code' => $order->fields['coupon_code'],
									'payment_type' => $order->fields['payment_type'],
									'payment_owner' => $order->fields['payment_owner'],
									'payment_number' => $order->fields['payment_number'],
									'payment_expires' => $order->fields['payment_expires'],
									'date_purchased' => $order->fields['date_purchased'],
									'orders_status_id' => $order->fields['orders_status_id'],
									'orders_status_name' => zen_get_order_status_name( $order->fields['orders_status_id'] ),
									'last_modified' => $order->fields['last_modified'],
									'total' => $order->fields['order_total'],
									'amount_due' => $order->fields['amount_due'],
									'tax' => $order->fields['order_tax'],
									'ip_address' => $order->fields['ip_address']
									);

				$this->info['shipping_cost'] =	$this->mDb->getOne( "SELECT `orders_value` AS `shipping_cost` FROM " . TABLE_ORDERS_TOTAL . " WHERE `orders_id` = ? AND class = 'ot_shipping'", array( $this->mOrdersId ) );

				$this->customer = array('customers_id' => $order->fields['customers_id'],
										'user_id' => $order->fields['user_id'],
										'name' => $order->fields['customers_name'],
										'real_name' => $order->fields['real_name'],
										'login' => $order->fields['login'],
										'company' => $order->fields['customers_company'],
										'street_address' => $order->fields['customers_street_address'],
										'suburb' => $order->fields['customers_suburb'],
										'city' => $order->fields['customers_city'],
										'postcode' => $order->fields['customers_postcode'],
										'state' => $order->fields['customers_state'],
										'countries_name' => $order->fields['customers_country'],
										'format_id' => $order->fields['customers_address_format_id'],
										'telephone' => $order->fields['customers_telephone'],
										'email_address' => $order->fields['email']); // 'email' comes from users_users, which is always most current

				if( !empty( $order->fields['referer_url'] ) ) {
					$this->customer['referer_url'] = $order->fields['referer_url'];
				}

				foreach( array( 'delivery', 'billing' ) as $addressType ) {
					$this->$addressType = array_merge(
										array ( 'name' => $order->fields[$addressType.'_name'],
												'company' => $order->fields[$addressType.'_company'],
												'street_address' => $order->fields[$addressType.'_street_address'],
												'suburb' => $order->fields[$addressType.'_suburb'],
												'city' => $order->fields[$addressType.'_city'],
												'postcode' => $order->fields[$addressType.'_postcode'],
												'state' => $order->fields[$addressType.'_state'],
												'telephone' => $order->fields[$addressType.'_telephone'],
												'format_id' => $order->fields[$addressType.'_address_format_id'] ),
									  );
					if( $order->fields[$addressType.'_country'] ) {
						$this->$addressType = array_merge( $this->$addressType, zen_get_countries( $order->fields[$addressType.'_country'] ) );
					}

					if( $order->fields[$addressType.'_state'] ) {
						$this->$addressType = array_merge( $this->$addressType,  zen_get_zone_by_name( $this->$addressType['countries_id'], $order->fields[$addressType.'_state'] ) );
					}

					if( strpos( $this->$addressType['name'], ' ' ) ) {
						list( $this->$addressType['first_name'], $this->$addressType['last_name'] ) = explode( ' ', $this->$addressType['name'],  2 );
					}
				}

				// nullify street address if empty
				if (empty($this->delivery['name']) && empty($this->delivery['street_address'])) {
					$this->delivery = false;
				}

				$orders_products_query = 	"SELECT op.*, pt.*, p.content_id, p.related_content_id, lc.user_id
											FROM " . TABLE_ORDERS_PRODUCTS . " op
												LEFT OUTER JOIN	" . TABLE_PRODUCTS . " p ON ( op.`products_id`=p.`products_id` )
												LEFT OUTER JOIN	" . TABLE_PRODUCT_TYPES . " pt ON ( p.`products_type`=pt.`type_id` )
												LEFT OUTER JOIN	`" . BIT_DB_PREFIX . "liberty_content` lc ON ( lc.`content_id`=p.`content_id` )
											WHERE `orders_id` = ?
											ORDER BY op.`orders_products_id`";
				$orders_products = $this->mDb->query( $orders_products_query, array( $this->mOrdersId ) );

				$orderAttributes = array();
				$optionTypes = self::optionTypeMap();
				$attributes_query = "SELECT opa.*, `orders_products_attributes_id` AS `products_attributes_id`
									 FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " opa
									 WHERE `orders_id` = ?
									 ORDER BY `orders_products_id`";
				if( $attrRows = $this->mDb->getArray( $attributes_query, array( $this->mOrdersId ) ) ) {
					foreach( $attrRows as $attribute ) {
						$orderAttributes[$attribute['orders_products_id']][] = $attribute;
					}
				}

				while (!$orders_products->EOF) {
					// convert quantity to proper decimals - account history
					if (QUANTITY_DECIMALS != 0) {
						$fix_qty = $orders_products->fields['products_quantity'];
						switch (true) {
						case (!strstr($fix_qty, '.')):
							$new_qty = $fix_qty;
							break;
						default:
							$new_qty = preg_replace('/[0]+$/', '', $orders_products->fields['products_quantity']);
							break;
						}
					} else {
						$new_qty = $orders_products->fields['products_quantity'];
					}

					$new_qty = round($new_qty, QUANTITY_DECIMALS);

					if ($new_qty == (int)$new_qty) {
						$new_qty = (int)$new_qty;
					}

					$productsKey = $orders_products->fields['orders_products_id'];
					$this->contents[$productsKey] = $orders_products->fields;
					$this->contents[$productsKey]['products_quantity'] = $new_qty;
					$this->contents[$productsKey]['id'] = $orders_products->fields['products_id'];
					$this->contents[$productsKey]['name'] = $orders_products->fields['products_name'];
					$this->contents[$productsKey]['model'] = $orders_products->fields['products_model'];
					$this->contents[$productsKey]['tax'] = (!empty( $orders_products->fields['tax_rate'] ) ? $orders_products->fields['tax_rate'] : NULL);
					$this->contents[$productsKey]['price'] = $orders_products->fields['products_price'];

					if( !empty( $orderAttributes[$orders_products->fields['orders_products_id']] ) ) {
						foreach( $orderAttributes[$orders_products->fields['orders_products_id']] as $attribute ) {
							$this->contents[$productsKey]['attributes'][] = array( 'products_options_id' => $attribute['products_options_id'],
																					'products_options_values_id' => $attribute['products_options_values_id'],
																					'products_options_type' => (isset( $optionTypes[$attribute['products_options_id']] ) ? $optionTypes[$attribute['products_options_id']] : NULL),
																					'products_options_name' => $attribute['products_options_name'],
																					'products_options_values_name' => $attribute['products_options_values_name'],
																					'products_options_values_text' => (isset( $attribute['products_options_values_text'] ) ? $attribute['products_options_values_text'] : NULL),
																					'price_prefix' => $attribute['price_prefix'],
																					'final_price' => $this->getOrderAttributePrice( $attribute, $this->contents[$productsKey] ),
																					'price' => $attribute['options_values_price'],
																					'orders_products_attributes_id' => $attribute['orders_products_attributes_id'] );

						}
						$this->contents[$productsKey]['reorder'] = self::reorderCartFields( $this->contents[$productsKey]['attributes'] );
					}

					$this->info['tax_groups']["{$this->contents[$productsKey]['tax']}"] = '1';

					$orders_products->MoveNext();
				}
				$ret = TRUE;
			}
		}
		return $ret;
	}

	function hasViewPermission() {
		global $gBitUser;
		$ret = FALSE;
		if( $this->isValid() && self::verifyIdParameter( $this->customer, 'user_id' ) ) {
			$ret = ($gBitUser->mUserId == $this->customer['user_id']) || $gBitUser->hasPermission( 'p_bitcommerce_admin' );
		}
		return $ret;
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
			foreach( array_keys( $this->contents ) as $productsKey ) {
				$qty = $this->contents[$productsKey]['products_quantity'];
				// $productsKey will be orders_products_id for an order
				$prid = $this->contents[$productsKey]['products_id'];

				// products price
				$product = $this->getProductObject( $prid );
				// sometimes 0 hash things can get stuck in cart.
				if( $product && $product->isValid() ) {
					$productAttributes = array();
					if( !empty( $this->contents[$productsKey]['attributes'] ) ) {
						foreach( $this->contents[$productsKey]['attributes'] as $attribute ) {
							$productAttributes[$attribute['products_options_id']] = $attribute['products_options_values_id'];
						}
					}

					$productsTotal = $this->contents[$productsKey]['price'] * $qty;
					$productWeight = $product->getWeight( $qty, $productAttributes );

					// shipping adjustments
					if (($product->getField('product_is_always_free_ship') == 1) || $product->isVirtual( $this->contents[$productsKey] ) || (preg_match('/^GIFT/', addslashes($product->getField('products_model'))))) {
						$this->free_shipping_item += $qty;
						$this->free_shipping_price += $this->contents[$productsKey]['price'] * $qty;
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

	function expunge( $pRestock=FALSE ) {
		global $gBitProduct;
		$ret = NULL;

		if( BitBase::verifyId( $this->mOrdersId ) ) {
			$this->StartTrans();
			if ($pRestock == 'on') {
				if( $products = $this->mDb->getAssoc("SELECT `products_id`, `products_quantity` FROM " . TABLE_ORDERS_PRODUCTS . " WHERE `orders_id` = ?", array( $this->mOrdersId ) ) ) {
					foreach( $products AS $productsId=>$productsQuantity	) {
						$this->mDb->query("update " . TABLE_PRODUCTS . " set `products_quantity` = `products_quantity` + ?, `products_ordered` = `products_ordered` - ? WHERE `products_id` = ?", array( $productsQuantity, $productsQuantity, $productsId ) );
					}
				}
			}

			$gBitProduct->invokeServices( 'commerce_expunge_order_function', $this );

			$this->mDb->query("DELETE FROM " . TABLE_COUPON_REDEEM_TRACK . " WHERE `order_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_COUPON_GV_QUEUE . " WHERE `order_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " WHERE `orders_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_ORDERS_PRODUCTS . " WHERE `orders_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_ORDERS_STATUS_HISTORY . " WHERE `orders_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_ORDERS_TOTAL . " WHERE `orders_id` = ?", array( $this->mOrdersId ) );
			$this->mDb->query("DELETE FROM " . TABLE_ORDERS . " WHERE `orders_id` = ?", array( $this->mOrdersId ) );

			$this->CompleteTrans();
			$ret = TRUE;
		}

		return $ret;
	}

	function getOrderAttributePrice( $pAttributeHash, $pProductHash ) {
		$ret = 0;
		// normal attributes price
		if( $pAttributeHash["price_prefix"] == '-' ) {
			$ret -= $pAttributeHash["options_values_price"];
		} else {
			$ret += $pAttributeHash["options_values_price"];
		}
		// qty discounts
		$ret += zen_get_attributes_qty_prices_onetime( $pAttributeHash["attributes_qty_prices"], $pProductHash['products_quantity'] );

		// price factor
		$display_normal_price = $pProductHash['price'];

		$ret += zen_get_attributes_price_factor( $pProductHash['price'], $pProductHash['price'], $pAttributeHash["attributes_price_factor"], $pAttributeHash["attributes_pf_offset"] );

		// per word and letter charges
		if (zen_get_attributes_type($pAttributeHash['products_attributes_id']) == PRODUCTS_OPTIONS_TYPE_TEXT) {
		// calc per word or per letter
		}

		return $ret;
	}

	function loadHistory() {
		$this->mHistory = array();
		if( $this->isValid() ) {
			$sql = "SELECT *
					FROM " . TABLE_ORDERS_STATUS_HISTORY . " osh 
						INNER JOIN " . TABLE_ORDERS_STATUS . " os ON( osh.`orders_status_id` = os.`orders_status_id` )
						LEFT OUTER JOIN `".BIT_DB_PREFIX."users_users` uu ON( uu.`user_id`=osh.`user_id` )
					WHERE osh.`orders_id` = ?
					ORDER BY osh.`date_added`";

			if( $rs = $this->mDb->query($sql, array( $this->mOrdersId ) ) ) {
				while( !$rs->EOF ) {
					$row = $rs->fields;
					$row['comments_html'] = self::formatHistoryComment( $row );
					array_push( $this->mHistory, $row );
					$rs->MoveNext();
				}
			}
		}
		return( count( $this->mHistory ) );
	}

	public static function orderFromCart( $pCart, &$pSessionParams ) {
		$ret = new order();
		$ret->loadFromCart( $pCart, $pSessionParams );
		return $ret;
	}

	private function loadFromCart( $pCart, &$pSessionParams ) {
		global $currencies, $gBitUser, $gBitCustomer, $gCommerceSystem;
		$this->content_type = $pCart->get_content_type();

		$shippingAddress = $pCart->getDelivery();
		$billingAddress = $pCart->getBilling();

		$taxAddress = zen_get_tax_locations();

		$coupon_code = NULL;
		if( !empty( $pSessionParams['cc_id'] ) ) {
			$coupon_code_query = "SELECT `coupon_code` FROM " . TABLE_COUPONS . " WHERE `coupon_id` = ?";
			$coupon_code = $this->mDb->GetOne($coupon_code_query, array( (int)$pSessionParams['cc_id'] ) );
		} elseif( !empty( $pSessionParams['dc_redeem_code'] ) ) {
			$coupon_code = $pSessionParams['dc_redeem_code'];
		}

		$quote = array();
		if( !empty( $pSessionParams['shipping_quote'] ) ) {
			$shippingQuote = $pSessionParams['shipping_quote'];
			if( $shippingQuote === 'free_free' || $shippingQuote === 'freeshipper_free' ) {
				$pSessionParams['shipping'] = array(
					'id' => 'freeshipper_free',
					'title' => defined( 'FREE_SHIPPING_TITLE' ) ? FREE_SHIPPING_TITLE : tra( 'Free Shipping' ),
					'cost' => 0,
					'code' => 'FREESHIP',
				);
			} else {
				require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceShipping.php');
				global $gCommerceShipping;
				list($module, $method) = explode( '_', $shippingQuote, 2 );
				$quote = $gCommerceShipping->quote( $pCart, $method, $module );
				$quoteHash = $gCommerceShipping->quoteToHash( $quote );
				if( isset( $quote['error'] ) || empty( $quoteHash ) ) {
					$pSessionParams['shipping'] = array();
					$this->mErrors['shipping'] = 'Could not quote shipping method: '.$shippingQuote.' ['.BitBase::getParameter( $quote, 'error', 'Unknown quote error' ).']';
				} else {
					$pSessionParams['shipping'] = $quoteHash;
				}
			}
		}
		$shippingHash = is_array( BitBase::getParameter( $pSessionParams, 'shipping' ) ) ? $pSessionParams['shipping'] : array();

		$this->info = array('orders_status_id' => DEFAULT_ORDERS_STATUS_ID, // may be adjusted below
							'currency' => !empty( $pSessionParams['currency'] ) ? $pSessionParams['currency'] : NULL,
							'currency_value' => !empty( $pSessionParams['currency'] ) ? $currencies->currencies[$pSessionParams['currency']]['currency_value'] : NULL,
							'payment_method' => '',
							'payment_module_code' => '',
							'coupon_code' => $coupon_code,
							'shipping_method' => BitBase::getParameter( $shippingHash, 'title', '' ),
							'shipping_method_code' => BitBase::getParameter( $shippingHash, 'code', '' ),
							'shipping_module_code' => BitBase::getParameter( $shippingHash, 'id', '' ),
							'shipping_cost' => BitBase::getParameter( $shippingHash, 'cost', 0 ),
							'estimated_ship_date' => BitBase::getParameter( $shippingHash, 'ship_date' ),
							'estimated_arrival_date' => BitBase::getParameter( $shippingHash, 'delivery_date' ),
							'deadline_date' => $this->getParameter( $pSessionParams, 'deadline_date', NULL ),
							'subtotal' => 0,
							'tax' => 0,
							'total' => 0,
							'tax_groups' => array(),
							'comments' => $this->getParameter( $pSessionParams, 'comments' ),
							'ip_address' => $_SERVER['REMOTE_ADDR']
							);

		// Christmas Mode choice goes into the first status comment, like ot_expedite's EXPEDITE ORDER line.
		// A Christmas order (by Christmas or rush) always starts with a tree, even with no customer comment.
		if( BitBase::getParameter( $_REQUEST, 'main_page' ) == 'checkout_process' && CommerceShoppingCart::isChristmasMode() ) {
			$christmasDelivery = BitBase::getParameter( $pSessionParams, 'christmas_delivery' );
			if( $christmasDelivery == 'before' || $christmasDelivery == 'rush' ) {
				$this->info['comments'] = trim( "\u{1F384} ".trim( (string)$this->info['comments'] ) );
			} elseif( $christmasDelivery == 'after' && CommerceShoppingCart::getChristmasPhase() == 'open' ) {
				// Only a customer who picked After Christmas; after the last order day nobody chose it, so no line.
				$this->info['comments'] = trim( "AFTER CHRISTMAS OK\n\n".$this->info['comments'] );
			}
		}

		if( $defaultAddress = $gBitCustomer->getAddress( $gBitCustomer->getDefaultAddressId() ) ) {
			$this->customer = array('firstname' => $defaultAddress['entry_firstname'],
									'lastname' => $defaultAddress['entry_lastname'],
									'customers_id' => $defaultAddress['customers_id'],
									'user_id' => $defaultAddress['customers_id'],
									'company' => $defaultAddress['entry_company'],
									'street_address' => $defaultAddress['entry_street_address'],
									'suburb' => $defaultAddress['entry_suburb'],
									'city' => $defaultAddress['entry_city'],
									'postcode' => $defaultAddress['entry_postcode'],
									'state' => (!empty( $defaultAddress['entry_state'] ) ? $defaultAddress['entry_state'] : NULL),
									'zone_id' => $defaultAddress['entry_zone_id'],
									'countries_name' => $defaultAddress['countries_name'],
									'countries_id' => $defaultAddress['countries_id'],
									'countries_iso_code_2' => $defaultAddress['countries_iso_code_2'],
									'countries_iso_code_3' => $defaultAddress['countries_iso_code_3'],
									'format_id' => $defaultAddress['address_format_id'],
									'telephone' => $defaultAddress['entry_telephone'],
									'email_address' => $gBitUser->getField( 'email' )
									 );
		} else {
			$this->customer = array('firstname' => $gBitCustomer->getField( 'customers_firstname' ),
									'lastname' => $gBitCustomer->getField( 'customers_lastname' ),
									'user_id' => $gBitCustomer->getField( 'customers_id' ),
									'email_address' => $gBitCustomer->getField('customers_email_address' ),
									'customers_id' => $gBitCustomer->mCustomerId
									);
		}

		if( !empty( $shippingAddress ) ) {
			$this->delivery = array('firstname' => $shippingAddress['firstname'],
									'lastname' => $shippingAddress['lastname'],
									'company' => $this->getParameter( $shippingAddress, 'company' ),
									'street_address' => $shippingAddress['street_address'],
									'suburb' => $this->getParameter( $shippingAddress, 'suburb' ),
									'city' => $shippingAddress['city'],
									'postcode' => $shippingAddress['postcode'],
									'state' => (!empty( $shippingAddress['state'] ) ? $shippingAddress['state'] : NULL),
									'zone_id' => BitBase::getParameter( $shippingAddress, 'zone_id', NULL),
									'countries_id' => $shippingAddress['countries_id'],
									'countries_name' => $shippingAddress['countries_name'],
									'countries_iso_code_2' => $shippingAddress['countries_iso_code_2'],
									'countries_iso_code_3' => $shippingAddress['countries_iso_code_3'],
									'country_id' => $shippingAddress['country_id'],
									'telephone' => $this->getParameter( $shippingAddress, 'telephone' ),
									'format_id' => $this->getParameter( $shippingAddress, 'address_format_id' ));
		}

		if( !empty( $billingAddress ) ) {
			$this->billing = array('firstname' => $billingAddress['firstname'],
									'lastname' => $billingAddress['lastname'],
									'company' => $this->getParameter( $billingAddress, 'company', NULL ),
									'street_address' => $billingAddress['street_address'],
									'suburb' => $this->getParameter( $billingAddress, 'suburb', NULL ),
									'city' => $billingAddress['city'],
									'postcode' => $billingAddress['postcode'],
									'state' => (!empty( $billingAddress['state'] ) ? $billingAddress['state'] : ''),
									'zone_id' => $billingAddress['zone_id'],
									'countries_id' => $billingAddress['countries_id'],
									'countries_name' => $billingAddress['countries_name'],
									'countries_iso_code_2' => $billingAddress['countries_iso_code_2'],
									'countries_iso_code_3' => $billingAddress['countries_iso_code_3'],
									'country_id' => $billingAddress['country_id'],
									'telephone' => $this->getParameter( $billingAddress, 'telephone' ),
									'format_id' => $this->getParameter( $billingAddress, 'address_format_id' ));
		}

		foreach( array_keys( $pCart->contents ) as $cartItemKey ) {
			if( $productHash = $pCart->getProductHash( $cartItemKey ) ) {
				$this->contents[$cartItemKey] = $productHash;
				if( !empty( $taxAddress ) ) {
					$this->contents[$cartItemKey]['tax'] = zen_get_tax_rate( $this->contents[$cartItemKey]['tax_class_id'], $taxAddress['country_id'], $taxAddress['zone_id'] );
					$this->contents[$cartItemKey]['tax_description'] = zen_get_tax_description( $this->contents[$cartItemKey]['tax_class_id'], $taxAddress['country_id'], $taxAddress['zone_id'] );
				}

				if ( !empty( $this->contents[$cartItemKey]['attributes'] ) ) {
					$attributes	= $this->contents[$cartItemKey]['attributes'];
					$this->contents[$cartItemKey]['attributes'] = array();
					$subindex = 0;
					foreach( $attributes as $optionKey=>$valueHash ) {
						list( $optionId, $keyValueId ) = explode( '=', $optionKey );
						$this->contents[$cartItemKey]['attributes'][$subindex] = zen_get_option_value( $optionId, (int)$valueHash['products_options_values_id'] );
						// Determine if attribute is a text attribute and change products array if it is.
	if( empty( $this->contents[$cartItemKey]['attributes'][$subindex]['products_options_values_name'] ) ) { eb( 'EMTPY', $attributes,  $this->contents[$cartItemKey]['attributes']  ); }
						$attrValue = $this->contents[$cartItemKey]['attributes'][$subindex]['products_options_values_name']; 
						if( !empty( $valueHash['products_options_values_text'] ) ) {
							$this->contents[$cartItemKey]['attributes'][$subindex]['products_options_values_text'] = $valueHash['products_options_values_text'];
						}
						$this->contents[$cartItemKey]['attributes'][$subindex]['value'] = $attrValue;
						$subindex++;
					}
				}

				$shown_price = (zen_add_tax($this->contents[$cartItemKey]['final_price'], $this->contents[$cartItemKey]['tax']) * $this->contents[$cartItemKey]['products_quantity'])
								+ zen_add_tax($this->contents[$cartItemKey]['onetime_charges'], $this->contents[$cartItemKey]['tax']);
				$this->subtotal += $shown_price;

				$products_tax = $this->contents[$cartItemKey]['tax'];
				$products_tax_description = $this->contents[$cartItemKey]['tax_description'];
				if (DISPLAY_PRICE_WITH_TAX == 'true') {
					$this->info['tax'] += $shown_price - ($shown_price / (($products_tax < 10) ? "1.0" . str_replace('.', '', $products_tax) : "1." . str_replace('.', '', $products_tax)));
					if (isset($this->info['tax_groups']["$products_tax_description"])) {
						$this->info['tax_groups']["$products_tax_description"] += $shown_price - ($shown_price / (($products_tax < 10) ? "1.0" . str_replace('.', '', $products_tax) : "1." . str_replace('.', '', $products_tax)));
					} else {
						$this->info['tax_groups']["$products_tax_description"] = $shown_price - ($shown_price / (($products_tax < 10) ? "1.0" . str_replace('.', '', $products_tax) : "1." . str_replace('.', '', $products_tax)));
					}
				} else {
					$this->info['tax'] += ($products_tax / 100) * $shown_price;
					if (isset($this->info['tax_groups']["$products_tax_description"])) {
						$this->info['tax_groups']["$products_tax_description"] += ($products_tax / 100) * $shown_price;
					} else {
						$this->info['tax_groups']["$products_tax_description"] = ($products_tax / 100) * $shown_price;
					}
				}
				$this->info['tax'] = zen_round($this->info['tax'],2);
			}
		}

		$this->info['total'] = (double)$this->subtotal + $this->getField( 'shipping_cost', 0.0 );

		if (DISPLAY_PRICE_WITH_TAX != 'true') {
			$this->info['total'] += $this->info['tax'];
		}

		if ($this->info['total'] == 0 && ($zeroBalanceStatusId = $gCommerceSystem->getConfig( 'DEFAULT_ZERO_BALANCE_ORDERS_STATUS_ID' )) ) {
			$this->info['orders_status_id'] = $zeroBalanceStatusId ;
		}

		return count( $this->mErrors ) == 0;
	}

	public function getNextOrderId() {
		$ret = NULL;

		do {
			$ret = $this->mDb->GenID( 'com_orders_orders_id_seq' );
		} while( $this->mDb->getOne( "SELECT * FROM " . TABLE_ORDERS . " WHERE orders_id=?", array( $ret ) ) );

		return $ret;
	}

	function getPaymentModule() {
		if( $this->isValid() ) {
			return $this->loadPaymentModule( $this->info['payment_module_code'] );
		}
	}

	function loadPaymentModule( $pModule ) {
		return CommerceSystem::loadModule( 'payment', $pModule );
	}

	function process( $pRequestParams, &$pSessionParams ) {
		$ret = FALSE;
		if( !empty( $this->mErrors['shipping'] ) ) {
			return $ret;
		}
		require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceShipping.php' );
		$shippingQuote = BitBase::getParameter( $pSessionParams, 'shipping_quote' );
		$shippingModule = (string)BitBase::getParameter( $this->info, 'shipping_module_code', '' );
		if( strpos( $shippingModule, '_' ) !== false ) {
			$shippingModule = substr( $shippingModule, 0, strpos( $shippingModule, '_' ) );
		}
		$allowZeroCost = ( $shippingQuote === 'free_free' || $shippingQuote === 'freeshipper_free'
			|| CommerceShipping::isZeroCostShippingAllowed( $shippingModule ) );
		if( !$allowZeroCost && (float)BitBase::getParameter( $this->info, 'shipping_cost', 0 ) <= 0 ) {
			$this->mErrors['shipping'] = 'Shipping quote has no charge';
			return $ret;
		}
		// load selected payment module
		require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommercePaymentManager.php' );
		$paymentManager = new CommercePaymentManager( BitBase::getParameter( $pSessionParams, 'payment_method') );
		// Order Totals may effect processing, e.g. group pricing, coupons, expedite, etc.
		$this->otProcess( $pRequestParams, $pSessionParams );
		// Mush together request and Session data and send it for payment processing
		$paymentParams = array_merge( $pRequestParams, $pSessionParams );
		if( !$this->hasPaymentDue( $paymentParams ) || (!empty( $paymentParams['payment_method'] ) && $paymentManager->processPayment( $this, $paymentParams, $pSessionParams )) ) {
			// Set Payment status
			$this->info['payment_method'] = BitBase::getParameter( $paymentParams, 'payment_method', '' );
			$this->info['payment_module_code'] = BitBase::getParameter( $paymentParams, 'payment_module_code' );
			$this->info['orders_status_id'] = BitBase::getParameter( $paymentParams, 'processed_orders_status_id' );
			global $gBitUser, $gCommerceSystem;
			if( $gBitUser->hasPermission( 'p_bitcommerce_auto_orders' ) ) {
				if( $autoOrdersStatusId = $gCommerceSystem->getConfig( 'AUTOPROCESSING_ORDERS_STATUS_ID' ) ) {
					$this->info['orders_status_id'] = $autoOrdersStatusId;
				}
			}

			$newOrderId = $this->create( $paymentParams, $pSessionParams );
			$paymentParams['result']['orders_id'] = $this->mOrdersId;
			if( $this->hasPaymentDue( $paymentParams ) ) {
				$paymentManager->storeOrdersPayment( $paymentParams['result'], $this);
			}

			$paymentManager->after_order_create( $newOrderId, $this );

			if( empty( $pRequestParams['no_order_email'] ) ) {
				$this->sendOrderEmail();
			}
/*
				global $currencies;
				$paymentModule = $this->getPaymentModule();
				$adjustmentText = tra( 'Order Payment' ).' - '.date('Y-m-d H:i');
				$formatCharge = $currencies->format( $pSessionParams['charge_amount'], FALSE, BitBase::getParameter( $pSessionParams, 'charge_currency' ) );
//				$statusMsg = trim( $statusMsg."\n\n".tra( 'A payment has been made to this order for the following amount:' )."\n".$formatCharge );
//				$statusMsg .= "\n\n".tra( 'Transaction ID:' )." ".$paymentModule->getTransactionReference();
				$adjustmentText .= ' - '.tra( 'Transaction ID:' )." ".$paymentModule->getTransactionReference();

				$otPayment['orders_id'] = $newOrderId;
				$otPayment['class'] = 'ot_payment';
				$otPayment['title'] = tra( 'Order Payment' );
				$otPayment['text'] = $adjustmentText;
				$otPayment['sort_order'] = $paymentModule->getSortOrder() + 1;
				$otPayment['orders_value'] = $pSessionParams['charge_amount'];
				$this->mDb->associateInsert( TABLE_ORDERS_TOTAL, $otPayment );
*/
			$ret = TRUE;
		} else {
			$this->mErrors = array_merge( $this->mErrors, $paymentManager->mErrors );
		}

		return $ret;
	}

	function getDeductionTotal() {
		$ret = 0;

		if( !empty( $this->info['deductions'] ) ) {
			foreach( array_keys( $this->info['deductions'] ) as $otClass ) {
				foreach( $this->info['deductions'][$otClass] as $key=>$amount ) {
					$ret += $amount;
				}
			}
		}

		return $ret;
	}

	protected function create( $pPaymentParams, $pSessionParams ) {
		global $gBitCustomer;

		$this->StartTrans();

		if( !empty( $pSessionParams['shipping_quote'] ) && $pSessionParams['shipping_quote'] == 'free_free') {
			$this->info['shipping_module_code'] = $pSessionParams['shipping_quote'];
		}

		$this->mOrdersId =  (!empty( $pPaymentParams['orders_id'] ) ? $pPaymentParams['orders_id'] : $this->getNextOrderId());

		$sql_data_array = array('orders_id' => $this->mOrdersId,
							'customers_id' => $gBitCustomer->mCustomerId,
/* TOODO 2016-DEC-15 - spiderr - data is unpopulated
							'customers_company' => $this->customer['company'],
							'customers_street_address' => $this->customer['street_address'],
							'customers_suburb' => $this->customer['suburb'],
							'customers_city' => $this->customer['city'],
							'customers_postcode' => $this->customer['postcode'],
							'customers_state' => $this->customer['state'],
							'customers_country' => $this->customer['countries_name'],
							'customers_telephone' => $this->customer['telephone'],
							'customers_address_format_id' => $this->customer['format_id'],
*/
							'customers_name' => trim( $this->customer['firstname'] . ' ' . $this->customer['lastname'] ),
							'customers_email_address' => $this->customer['email_address'],
							'delivery_name' => $this->delivery['firstname'] . ' ' . $this->delivery['lastname'],
							'delivery_company' => $this->delivery['company'],
							'delivery_street_address' => $this->delivery['street_address'],
							'delivery_suburb' => $this->delivery['suburb'],
							'delivery_city' => $this->delivery['city'],
							'delivery_postcode' => $this->delivery['postcode'],
							'delivery_state' => $this->delivery['state'],
							'delivery_country' => $this->delivery['countries_name'],
							'delivery_telephone' => $this->delivery['telephone'],
							'delivery_address_format_id' => $this->delivery['format_id'],
							'billing_name' => $this->billing['firstname'] . ' ' . $this->billing['lastname'],
							'billing_company' => $this->billing['company'],
							'billing_street_address' => $this->billing['street_address'],
							'billing_suburb' => $this->billing['suburb'],
							'billing_city' => $this->billing['city'],
							'billing_postcode' => $this->billing['postcode'],
							'billing_state' => $this->billing['state'],
							'billing_country' => $this->billing['countries_name'],
							'billing_telephone' => $this->billing['telephone'],
							'billing_address_format_id' => $this->billing['format_id'],
							'shipping_method' => $this->info['shipping_method'],
							'shipping_method_code' => $this->info['shipping_method_code'],
							'shipping_module_code' => (strpos($this->info['shipping_module_code'], '_') > 0 ? substr($this->info['shipping_module_code'], 0, strpos($this->info['shipping_module_code'], '_')) : $this->info['shipping_module_code']),
							'estimated_arrival_date' => $this->info['estimated_arrival_date'],
							'estimated_ship_date' => $this->info['estimated_ship_date'],
							'coupon_code' => $this->info['coupon_code'],
							'date_purchased' => $this->mDb->NOW(),
							'orders_status_id' => $this->getField( 'orders_status_id', DEFAULT_ORDERS_STATUS_ID ),
							'order_total' => $this->info['total'],
							'order_tax' => $this->info['tax'],
							'amount_due' => BitBase::getParameter( $this->info, 'amount_due', NULL ),
							'currency' => $this->info['currency'],
							'currency_value' => $this->info['currency_value'],
							'payment_method' => $this->info['payment_method'],
							'payment_module_code' => $this->info['payment_module_code'],
							'ip_address' => $_SERVER['REMOTE_ADDR']
							);

		if( $deadlineDate = BitBase::getParameter( $pPaymentParams, 'deadline_date', BitBase::getParameter( $pSessionParams, 'deadline_date', NULL ) ) ) {
			$sql_data_array['deadline_date'] = $deadlineDate;
		}

		if( !empty( $sql_data_array['deadline_date'] ) ) {	
			list($yyyy,$mm,$dd) = explode( '-', $sql_data_array['deadline_date'] );
			if( !checkdate( $mm,$dd,$yyyy ) ) {
				$sql_data_array['deadline_date'] = NULL;
			} else {
				$date = strtotime( $sql_data_array['deadline_date'] );
				// clear deadline if not between now and +2 years
				if( ($date < time()) || ($date > (time() + 63072000)) ) {
					$sql_data_array['deadline_date'] = NULL;
				} else {
					// Ensure database safe format
					$sql_data_array['deadline_date'] = date( 'Y-m-d', $date );
				}
			}
		}
/*
		if( $paymentModule = $this->loadPaymentModule( BitBase::getParameter( $pPaymentParams, 'payment' ) ) ) {
			$sql_data_array['payment_number'] = $paymentModule->getPaymentNumber( $pPaymentParams, TRUE );
			$sql_data_array['payment_expires'] = $paymentModule->getPaymentExpires( $pPaymentParams );
			$sql_data_array['payment_type'] = $paymentModule->getPaymentType( $pPaymentParams );
			$sql_data_array['payment_owner'] = $paymentModule->getPaymentOwner( $pPaymentParams );
			$sql_data_array['payment_method'] = $paymentModule->title;
			$sql_data_array['payment_module_code'] = $paymentModule->code;
		}
*/
		$this->mDb->associateInsert(TABLE_ORDERS, $sql_data_array);

		$this->CompleteTrans();

		$this->StartTrans();
		$this->otApplyCredit( $pSessionParams );
		$this->CompleteTrans();

		$this->StartTrans();

		foreach( array_keys( $this->mOtProcessModules ) as $key ) {
			if( $this->mOtProcessModules[$key]['code'] == 'ot_total' ) {
				if( $this->mOtProcessModules[$key]['value'] != $this->info['total'] ) {
					// discounting or credits affected final order_total
					$this->mDb->query( "UPDATE " . TABLE_ORDERS . " SET `order_total`=? WHERE `orders_id`=?", array( $this->mOtProcessModules[$key]['value'], $this->mOrdersId ) );
				}
			}
			$sqlParams = array( 'orders_id' => $this->mOrdersId,
								'title' => $this->mOtProcessModules[$key]['title'],
								'text' => $this->mOtProcessModules[$key]['text'],
								'orders_value' => (is_numeric( $this->mOtProcessModules[$key]['value'] ) ? $this->mOtProcessModules[$key]['value'] : 0),
								'class' => $this->mOtProcessModules[$key]['code'],
								'sort_order' => $this->mOtProcessModules[$key]['sort_order'] );
			$this->mDb->associateInsert(TABLE_ORDERS_TOTAL, $sqlParams );
		}

		$customer_notification = (SEND_EMAILS == 'true') ? '1' : '0';
		$sqlParams = array( 'orders_id' => $this->mOrdersId,
							'orders_status_id' => $this->info['orders_status_id'],
							'user_id' => $gBitCustomer->mCustomerId,
							'date_added' => $this->mDb->NOW(),
							'customer_notified' => $customer_notification,
							'comments' => $this->info['comments'] );
		$this->mDb->associateInsert(TABLE_ORDERS_STATUS_HISTORY, $sqlParams );

		$this->createAddProducts( $this->mOrdersId );

		foreach( array_keys( $this->contents ) as $cartItemKey ) {
			if( $addProduct = CommerceProduct::getCommerceObject( array( 'products_id' => $this->contents[$cartItemKey]['products_id'] ) ) ) {
				$addProduct->productPurchased( $this, $this->contents[$cartItemKey] );
			}
		}
		$this->CompleteTrans();

		return( $this->mOrdersId );
	}

	// Entered charge is in $pCurrency. com_orders.order_total and orders_value are DEFAULT_CURRENCY.
	// A non-default order keeps its purchase currency_value; orders_value is N(15,4) so the
	// order page (orders_value * that rate) rounds back to the amount that was entered.
	protected function chargeAmountInDefaultCurrency( $pAmount, $pCurrency ) {
		global $currencies;
		$amount = (float)$pAmount;
		$currency = $pCurrency ? $pCurrency : $this->getField( 'currency', DEFAULT_CURRENCY );
		if( !$currency || $currency == DEFAULT_CURRENCY ) {
			return round( $amount, (int)$currencies->get_decimal_places( DEFAULT_CURRENCY ) );
		}
		$orderCurrency = $this->getField( 'currency', DEFAULT_CURRENCY );
		$orderRate = (float)$this->getField( 'currency_value' );
		if( $currency == $orderCurrency && $orderRate > 0 ) {
			return round( $amount / $orderRate, 4 );
		}
		return $currencies->convert( $amount, DEFAULT_CURRENCY, $currency );
	}

	public function adjustOrder( &$pPaymentParams, &$pSessionParams ) {

		// A locked order is not cancelled: refuse before any payment is adjusted
		if( $lockError = $this->getLockedStatusError( BitBase::getParameter( $pPaymentParams, 'status' ) ) ) {
			$this->mErrors['status'] = $lockError;
			return FALSE;
		}

		$ret = TRUE;
		$adjustmentText = tra( 'Order Payment Adjustment' ).' - '.date('Y-m-d H:i');
		$statusMsg = BitBase::getParameter( $pPaymentParams, 'comments' );

		global $currencies, $messageStack;
		if( !empty( $pPaymentParams['charge_amount'] ) ) {
			$formatCharge = $currencies->format( $pPaymentParams['charge_amount'], FALSE, BitBase::getParameter( $pPaymentParams, 'charge_currency' ) );
			$statusMsg = trim( $statusMsg."\n\n".tra( 'A payment adjustment has been made to this order for the following amount:' )."\n".$formatCharge );

			if( !empty( $pPaymentParams['additional_charge'] ) ) { 
				if( $paymentModule = $this->getPaymentModule() ) {
//					$pPaymentParams['payment_ref_id'] = $this->info['payment_ref_id'];
					// Mush together request and Session data and send it for payment processing
					$paymentParams = array_merge( $pPaymentParams, $pSessionParams );
					if( $paymentModule->processPayment( $this, $paymentParams, $pSessionParams ) ) {
						$statusMsg .= "\n\n".tra( 'Transaction ID:' )." ".$paymentModule->getTransactionReference();
						$adjustmentText .= ' - '.tra( 'Transaction ID:' )." ".$paymentModule->getTransactionReference();
						$pPaymentParams['comments'] = (!empty( $pPaymentParams['comments'] ) ? $pPaymentParams['comments']."\n\n" : '').$statusMsg;
						
					} else {
						$statusMsg = tra( 'Additional charge could not be made:' ).' '.$formatCharge.'<br/>'.implode( '<br/>', $paymentModule->mErrors );
						$ret = FALSE;
						$messageStack->add_session( $statusMsg, 'error');
						$this->updateStatus( array( 'comments' => $statusMsg, 'format_guid' => 'html' ) );
						require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommercePaymentManager.php' );
						$failManager = new CommercePaymentManager( $paymentModule->code );
						$failManager->recordFailedPayment( $this, $paymentParams, $paymentModule );
					}
				} else {
					$statusMsg = tra( 'Payment Module could not be loaded.' ).' ('.$this->info['payment_module_code'].')';
					$ret = FALSE;
					$messageStack->add_session( $statusMsg, 'error');
				}
			}
		}

		// Always run: with no comment and no status change updateStatus() writes nothing,
		// but order services still see the form (e.g. a package's own checkbox).
		$pPaymentParams['comments'] = $statusMsg;
		if( self::historyCommentHasMarkup( $statusMsg ) ) {
			$pPaymentParams['format_guid'] = 'html';
		}
		$this->updateStatus( $pPaymentParams );

		if( $ret ) {
			if( $adjustTotal = (BitBase::getParameter( $pPaymentParams, 'adjust_total' ) == 'y') ) {
				// The form amount is in the order currency. Totals are stored in DEFAULT_CURRENCY
				// and the order page multiplies orders_value by the order's currency_value.
				$chargeCurrency = BitBase::getParameter( $pPaymentParams, 'charge_currency', $this->getField( 'currency', DEFAULT_CURRENCY ) );
				$baseAmount = $this->chargeAmountInDefaultCurrency( BitBase::getParameter( $pPaymentParams, 'charge_amount', 0 ), $chargeCurrency );
				$newTotal = round( $baseAmount + (float)$this->getField( 'total' ), (int)$currencies->get_decimal_places( DEFAULT_CURRENCY ) );
				$maxSortOrder = $this->mDb->getOne( "SELECT MAX(sort_order) + 1 FROM " . TABLE_ORDERS_TOTAL . " WHERE `orders_id`=? ", array( $this->mOrdersId ) );
				$this->mDb->query( "UPDATE " . TABLE_ORDERS_TOTAL . " SET `class`=?, title=? WHERE `orders_id`=? AND class='ot_total'", array( 'ot_subtotal', 'Previous Total', $this->mOrdersId ) );
				$sqlParams = array( 'orders_id' => $this->mOrdersId,
									'title' => $adjustmentText, //$this->mOtClasses[$key]->title,
									'text' => $adjustmentText,
									'orders_value' => $baseAmount,
									'class' => 'ot_subtotal',
									'sort_order' => $maxSortOrder++,
								  );
				$this->mDb->associateInsert(TABLE_ORDERS_TOTAL, $sqlParams );
				$this->mDb->query( "UPDATE " . TABLE_ORDERS . " SET `order_total`=? WHERE `orders_id`=?", array( $newTotal, $this->mOrdersId ) );
				$sqlParams = array( 'orders_id' => $this->mOrdersId,
									'title' => 'Total',
									'text' => $currencies->format( $newTotal, TRUE, $this->getField( 'currency', DEFAULT_CURRENCY ), $this->getField( 'currency_value' ) ),
									'orders_value' => $newTotal,
									'class' => 'ot_total',
									'sort_order' => $maxSortOrder++
								  );
				$this->mDb->associateInsert(TABLE_ORDERS_TOTAL, $sqlParams );
			}
		}
//eb( $ret, $statusMsg, $pPaymentParams, $this->info, $newTotal );
		return $ret;
	}

	private function createAddProducts($pOrdersId) {
		global $gBitUser, $currencies;

		$this->StartTrans();
		// initialized for the email confirmation

		$this->products_ordered_html = '';

		// lowstock email report
		$this->email_low_stock = '';
		$this->total_weight = 0;

		foreach( array_keys( $this->contents ) as $cartItemKey ) {
			$stockQty = $this->mDb->getOne( "SELECT `products_quantity` FROM " . TABLE_PRODUCTS . " WHERE `products_id` = ?", array( zen_get_prid($this->contents[$cartItemKey]['id']) ) );

			if ( $stockQty ) {
//				$this->contents[$cartItemKey]['stock_value'] = $stockValues['products_quantity'];
				$this->mDb->query("update " . TABLE_PRODUCTS . " set `products_quantity` = ? where `products_id` = ?", array( $stockQty, zen_get_prid($this->contents[$cartItemKey]['id']) ) );
				if ($stockQty < 1) { // && (STOCK_ALLOW_CHECKOUT == 'false') ) 
					// only set status to off when not displaying sold out
					if (SHOW_PRODUCTS_SOLD_OUT == '0') {
						$this->mDb->query("update " . TABLE_PRODUCTS . " set `products_status` = '0' where `products_id` = ?", array( zen_get_prid($this->contents[$cartItemKey]['id']) ) );
					}
				}

				// for low stock email
				if ( $stockQty <= STOCK_REORDER_LEVEL ) {
					// WebMakers.com Added: add to low stock email
					$this->email_low_stock .=	'ID# ' . zen_get_prid($this->contents[$cartItemKey]['id']) . "\t\t" . $this->contents[$cartItemKey]['model'] . "\t\t" . $this->contents[$cartItemKey]['name'] . "\t\t" . ' Qty Left: ' . $stock_left . "\n";
				}
			}

			// Update products_ordered (for bestsellers list)
			$this->mDb->query( "UPDATE " . TABLE_PRODUCTS . " SET `products_ordered` = `products_ordered` + ? WHERE `products_id` = ?", array( sprintf('%f', $this->contents[$cartItemKey]['products_quantity'] ), zen_get_prid( $this->contents[$cartItemKey]['id'] ) ) );

			$sql_data_array = array('orders_id' => $pOrdersId,
								'products_id' => zen_get_prid($this->contents[$cartItemKey]['id']),
								'products_model' => $this->contents[$cartItemKey]['model'],
								'products_name' => $this->contents[$cartItemKey]['name'],
								'products_price' => $this->contents[$cartItemKey]['price'],
								'products_cogs' => $this->contents[$cartItemKey]['products_cogs'],
								'products_wholesale' => $this->contents[$cartItemKey]['products_wholesale'],
								'products_commission' => $this->contents[$cartItemKey]['commission'],
								'final_price' => $this->contents[$cartItemKey]['final_price'],
								'onetime_charges' => $this->contents[$cartItemKey]['onetime_charges'],
								'products_tax' => $this->contents[$cartItemKey]['tax'],
								'products_quantity' => $this->contents[$cartItemKey]['products_quantity'],
								'products_priced_by_attribute' => $this->contents[$cartItemKey]['products_priced_by_attribute'],
								'product_is_free' => $this->contents[$cartItemKey]['product_is_free'],
								'products_discount_type' => $this->contents[$cartItemKey]['products_discount_type'],
								'products_discount_type_from' => $this->contents[$cartItemKey]['products_discount_type_from']);

			$this->mDb->associateInsert(TABLE_ORDERS_PRODUCTS, $sql_data_array);
			$this->contents[$cartItemKey]['orders_products_id'] = zen_db_insert_id( TABLE_ORDERS_PRODUCTS, 'orders_products_id' );

			$this->otUpdateCreditAccount( $cartItemKey );

			if( !empty( $this->contents[$cartItemKey]['purchase_group_id'] ) ) {
				$gBitUser->addUserToGroup( $gBitUser->mUserId, $this->contents[$cartItemKey]['purchase_group_id'] );
			}

			//------insert customer choosen option to order--------
			$attributes_exist = '0';
			$this->products_ordered_attributes = '';

			if( !empty($this->contents[$cartItemKey]['attributes']) ) {
				$attributes_exist = '1';
				foreach( $this->contents[$cartItemKey]['attributes'] as $j=>$attrHash ) {
					if( !empty( $attrHash['purchase_group_id'] ) ) {
						$gBitUser->addUserToGroup( $gBitUser->mUserId, $attrHash['purchase_group_id'] );
					}

					if( !empty( $attrHash['products_options_id'] ) ) {
						//clr 030714 update insert query.	changing to use values form $order->contents for products_options_values_name.
						$bindVars = array(  'orders_id' => $pOrdersId,
											'orders_products_id' => $this->contents[$cartItemKey]['orders_products_id'],
											'products_options_name' => $attrHash['products_options_name'],
											'products_options_values_name' => $this->contents[$cartItemKey]['attributes'][$j]['value'],
											'options_values_price' => $attrHash['options_values_price'],
											'options_values_cogs' => $attrHash['options_values_cogs'],
											'options_values_wholesale' => $attrHash['options_values_wholesale'],
											'price_prefix' => $attrHash['price_prefix'],
											'product_attribute_is_free' => $attrHash['product_attribute_is_free'],
											'products_attributes_wt' => $attrHash['products_attributes_wt'],
											'attributes_discounted' => (int)$attrHash['attributes_discounted'],
											'attributes_price_base_inc' => (int)$attrHash['attributes_price_base_inc'],
											'attributes_price_onetime' => $attrHash['attributes_price_onetime'],
											'attributes_price_factor' => $attrHash['attributes_price_factor'],
											'attributes_pf_offset' => $attrHash['attributes_pf_offset'],
											'attributes_pf_onetime' => $attrHash['attributes_pf_onetime'],
											'attributes_pf_onetime_offset' => $attrHash['attributes_pf_onetime_offset'],
											'attributes_qty_prices' => $attrHash['attributes_qty_prices'],
											'attributes_qty_prices_onetime' => $attrHash['attributes_qty_prices_onetime'],
											'attributes_price_words' => $attrHash['attributes_price_words'],
											'attributes_price_words_free' => $attrHash['attributes_price_words_free'],
											'attributes_price_letters' => $attrHash['attributes_price_letters'],
											'attributes_price_letters_free' => $attrHash['attributes_price_letters_free'],
											'products_options_id' => $attrHash['products_options_id'],
											'products_options_values_id' => $attrHash['products_options_values_id'],
										);
						if( !empty( $attrHash['products_options_values_text'] ) ) {
							$bindVars['products_options_values_text'] = $attrHash['products_options_values_text'];
						}
						$this->mDb->associateInsert(TABLE_ORDERS_PRODUCTS_ATTRIBUTES, $bindVars);
					}
					$this->products_ordered_attributes .= "\n\t" . $attrHash['products_options_name'] . ' ' . zen_decode_specialchars($this->contents[$cartItemKey]['attributes'][$j]['value']);
				}
			}

			//------insert customer choosen option eof ----
			$this->total_weight += ($this->contents[$cartItemKey]['products_quantity'] * $this->contents[$cartItemKey]['weight']);
//			$this->total_tax += zen_calculate_tax($total_products_price, $products_tax) * $this->contents[$cartItemKey]['products_quantity'];
//			$this->total_cost += $total_products_price;

			$this->products_ordered_html .=
			'<tr>' .
			'<td class="product-details alignright" valign="top" width="30">' . $this->contents[$cartItemKey]['products_quantity'] . '&nbsp;x</td>' .
			'<td class="product-details" valign="top">' . $this->contents[$cartItemKey]['name'] . ($this->contents[$cartItemKey]['model'] != '' ? ' (' . $this->contents[$cartItemKey]['model'] . ') ' : '') .
			'<span style="white-space:nowrap;"><small><em> '. $this->products_ordered_attributes .'</em></small></span></td>' .
			'<td class="product-details-num alignright" valign="top">' .
				$currencies->display_price($this->contents[$cartItemKey]['final_price'], $this->contents[$cartItemKey]['tax'], $this->contents[$cartItemKey]['products_quantity']) .
				($this->contents[$cartItemKey]['onetime_charges'] !=0 ?
						'</td></tr><tr><td class="product-details">' . TEXT_ONETIME_CHARGES_EMAIL . '</td>' .
						'<td>' . $currencies->display_price($this->contents[$cartItemKey]['onetime_charges'], $this->contents[$cartItemKey]['tax'], 1) : '') .
			'</td></tr>';
		}

		$this->CompleteTrans();
	}

	/**
	 * Catalogue option snapshot for an order line (`com_orders_products_att`).
	 *
	 * @param mixed $pPovid `products_options_values_id`
	 * @param mixed $pText optional free text appended to the value name with `~`
	 * @return array|null row ready for insert (no `orders_id` / `orders_products_id`), or null when unknown
	 */
	function lookupOrderAttribute( $pPovid, $pText = '' ) {
		if( !BitBase::verifyId( $pPovid ) ) {
			return NULL;
		}
		$query = "SELECT
			cpo.`products_options_name`,
			cpa.`products_options_values_name`,
			options_values_price,
			price_prefix,
			product_attribute_is_free,
			products_attributes_wt,
			attributes_discounted,
			attributes_price_base_inc,
			attributes_price_onetime,
			attributes_price_factor,
			attributes_pf_offset,
			attributes_pf_onetime,
			attributes_pf_onetime_offset,
			attributes_qty_prices,
			attributes_qty_prices_onetime,
			attributes_price_words,
			attributes_price_words_free,
			attributes_price_letters,
			attributes_price_letters_free,
			cpo.`products_options_id`,
			products_options_values_id
		FROM " . TABLE_PRODUCTS_OPTIONS . " cpo
			INNER JOIN " . TABLE_PRODUCTS_ATTRIBUTES . " cpa ON(cpa.products_options_id=cpo.products_options_id)
		WHERE cpa.`products_options_values_id`=?";
		$newOption = $this->mDb->getRow( $query, array( $pPovid ) );
		if( empty( $newOption ) ) {
			return NULL;
		}
		$povidText = trim( (string)$pText );
		if( $povidText !== '' ) {
			$newOption['products_options_values_name'] .= '~'.$povidText;
		}
		return $newOption;
	}

	/**
	 * Add or replace a snapshot option on an existing order line.
	 *
	 * Same `products_options_values_id` on the line is a no-op. When
	 * `$pReplaceExisting` is true, other values for that `products_options_id`
	 * on the line are deleted first.
	 *
	 * @return array history fragments, or FALSE when the value or line is unknown
	 */
	function storeOrderProductAttribute( $pOrdersProductsId, $pPovid, $pText = '', $pReplaceExisting = TRUE ) {
		if( !$this->isValid() || !BitBase::verifyId( $pOrdersProductsId ) ) {
			return FALSE;
		}
		$newOption = $this->lookupOrderAttribute( $pPovid, $pText );
		if( empty( $newOption ) ) {
			return FALSE;
		}
		$newOption['orders_id'] = $this->mOrdersId;
		$newOption['orders_products_id'] = $pOrdersProductsId;

		$existingSameOption = $this->mDb->getAll(
			"SELECT `orders_products_attributes_id`, `products_options_name`, `products_options_values_name`, `products_options_values_id`
			 FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . "
			 WHERE `orders_id`=? AND `orders_products_id`=? AND `products_options_id`=?",
			array( $newOption['orders_id'], $newOption['orders_products_id'], $newOption['products_options_id'] )
		);
		$historyBits = array();
		$skipInsert = FALSE;
		foreach( $existingSameOption as $existingOpt ) {
			if( (int)$existingOpt['products_options_values_id'] === (int)$newOption['products_options_values_id'] ) {
				$skipInsert = TRUE;
				$historyBits[] = 'Product Option already on line: '.$existingOpt['products_options_name'].' => '.$existingOpt['products_options_values_name'].' ('.$existingOpt['products_options_values_id'].')';
			} elseif( $pReplaceExisting ) {
				$this->mDb->query(
					"DELETE FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " WHERE `orders_products_attributes_id`=? AND `orders_id`=?",
					array( $existingOpt['orders_products_attributes_id'], $newOption['orders_id'] )
				);
				$historyBits[] = 'deleted '.$existingOpt['products_options_name'].' => '.$existingOpt['products_options_values_name'].' ('.$existingOpt['products_options_values_id'].')';
			}
		}
		if( !$skipInsert ) {
			$this->mDb->associateInsert( TABLE_ORDERS_PRODUCTS_ATTRIBUTES, $newOption );
			$historyBits[] = 'added '.$newOption['products_options_name'].' => '.$newOption['products_options_values_name'].' ('.$newOption['products_options_values_id'].')';
		}
		return $historyBits;
	}

	function addProductToOrder( $pProductsId, $pQuantity = 1, $pPovids=array(), $pPovidTexts=array() ) {
		$this->mAddedProductOptions = array();
		if( !is_array( $pPovids ) ) {
			$pPovids = ( $pPovids === '' || $pPovids === NULL ) ? array() : array( $pPovids );
		}
		if( !is_array( $pPovidTexts ) ) {
			$pPovidTexts = array();
		}

		$attrRows = array();
		foreach( $pPovids as $povid ) {
			if( !BitBase::verifyId( $povid ) ) {
				continue;
			}
			$text = '';
			if( isset( $pPovidTexts[$povid] ) ) {
				$text = $pPovidTexts[$povid];
			}
			$newOption = $this->lookupOrderAttribute( $povid, $text );
			if( empty( $newOption ) ) {
				$this->mErrors['new_product'] = 'Unknown option value: '.$povid;
				return FALSE;
			}
			$attrRows[$newOption['products_options_id']] = $newOption;
		}

		if( $this->isValid() && $newProduct = CommerceProduct::getCommerceObject( array( 'products_id' => $pProductsId ) ) ) {
			$this->mDb->StartTrans();
			$paramHash['orders_id'] = $this->mOrdersId;
			$paramHash['products_id'] = $newProduct->mProductsId;
			$paramHash['products_model'] = $newProduct->getProductsModel();
			$paramHash['products_name'] = $newProduct->getTitle();
			$paramHash['products_price'] = $newProduct->getPurchasePrice( $pQuantity, $attrRows );
			$paramHash['products_cogs'] = $newProduct->getCostPrice( $pQuantity, $attrRows );
			$paramHash['products_wholesale'] = $newProduct->getWholesalePrice( $pQuantity, $attrRows );
			$paramHash['products_commission'] = $newProduct->getCommissionUserCharges();
			$paramHash['final_price'] = $newProduct->getPurchasePrice( $pQuantity, $attrRows );
			$paramHash['onetime_charges'] = $newProduct->getOneTimeCharges( $pQuantity, $attrRows );
			$paramHash['products_quantity'] = $pQuantity;
			$paramHash['products_priced_by_attribute'] = $newProduct->getField( 'products_priced_by_attribute' );
			$paramHash['product_is_free'] = $newProduct->getField( 'product_is_free' );
			$paramHash['products_discount_type'] = $newProduct->getField( 'products_discount_type' );
			$paramHash['products_discount_type_from'] = $newProduct->getField( 'products_discount_type_from' );
			$this->mDb->associateInsert( TABLE_ORDERS_PRODUCTS, $paramHash );
			$ordersProductsId = zen_db_insert_id( TABLE_ORDERS_PRODUCTS, 'orders_products_id' );
			foreach( $attrRows as $newOption ) {
				$newOption['orders_id'] = $this->mOrdersId;
				$newOption['orders_products_id'] = $ordersProductsId;
				$this->mDb->associateInsert( TABLE_ORDERS_PRODUCTS_ATTRIBUTES, $newOption );
				$this->mAddedProductOptions[] = $newOption['products_options_name'].': '.$newOption['products_options_values_name'].' ('.$newOption['products_options_values_id'].')';
			}
			if( !$this->mDb->CompleteTrans() ) {
				$this->mErrors['new_product'] = 'Could not add product: '.$pProductsId;
			}
		} else {
			$this->mErrors['new_product'] = 'Product not found: '.$pProductsId;
		}
		return (count( $this->mErrors ) === 0);
	}

	function sendOrderEmail( $pEmailRecipient=NULL, $pFormat=NULL ) {
		global $currencies, $gBitCustomer;

		$language_page_directory = DIR_WS_LANGUAGES . $gBitCustomer->getLanguage() . '/' ;
		require_once( BITCOMMERCE_PKG_PATH . $language_page_directory . 'checkout_process.php' );
//		require_once( BITCOMMERCE_PKG_INCLUDE_PATH.'languages/en.php' );
		require_once( BITCOMMERCE_PKG_INCLUDE_PATH.'functions/functions_customers.php' );

		if( empty( $pEmailRecipient ) ) {
			$pEmailRecipient = $this->customer['email_address'];
		}

		if ($this->email_low_stock != '' and SEND_LOWSTOCK_EMAIL=='1') {
			// send an email
			$email_low_stock = SEND_EXTRA_LOW_STOCK_EMAIL_TITLE . "\n\n" . $this->email_low_stock;
			zen_mail('', SEND_EXTRA_LOW_STOCK_EMAILS_TO, EMAIL_TEXT_SUBJECT_LOWSTOCK, $email_low_stock, STORE_OWNER, EMAIL_FROM, array('EMAIL_MESSAGE_HTML' => nl2br($email_low_stock)),'low_stock','',$pFormat);
		}

		// lets start with the email confirmation
		// make an array to store the html version
		$emailVars=array();
		$emailVars['order'] = $this;

		//intro area
		if( !empty( $this->customer['firstname'] ) ) {
			$customerName = $this->customer['firstname'].' '.$this->customer['lastname'];
		} else {
			$customerName = BitUser::getDisplayNameFromHash( $this->customer, FALSE );
		}
		$emailVars['INTRO_URL_VALUE']			 = zen_get_page_uri( FILENAME_ACCOUNT_HISTORY_INFO, 'order_id=' . $this->mOrdersId);
		$emailVars['EMAIL_TEXT_HEADER']		 = EMAIL_TEXT_HEADER;
		$emailVars['EMAIL_TEXT_FROM']			 = EMAIL_TEXT_FROM;
		$emailVars['INTRO_STORE_NAME']			= STORE_NAME;
		$emailVars['EMAIL_THANKS_FOR_SHOPPING'] = EMAIL_THANKS_FOR_SHOPPING;
		$emailVars['EMAIL_DETAILS_FOLLOW']	= EMAIL_DETAILS_FOLLOW;
		$emailVars['INTRO_ORDER_NUM_TITLE'] = EMAIL_TEXT_ORDER_NUMBER;
		$emailVars['INTRO_ORDER_NUMBER']		= $this->mOrdersId;
		$emailVars['INTRO_DATE_TITLE']			= EMAIL_TEXT_DATE_ORDERED;
		$emailVars['INTRO_DATE_ORDERED']		= date(DATE_FORMAT_LONG);
		$emailVars['INTRO_URL_TEXT']				= EMAIL_TEXT_INVOICE_URL_CLICK;

		$email_order = $emailVars['EMAIL_TEXT_HEADER'] . ' ' . $emailVars['EMAIL_TEXT_FROM'] . ' ' . STORE_NAME . "\n\n" .
						$customerName . "\n\n" .
						$emailVars['EMAIL_THANKS_FOR_SHOPPING'] . "\n\n" . $emailVars['EMAIL_DETAILS_FOLLOW'] . "\n" .
						EMAIL_SEPARATOR . "\n" .
						$emailVars['INTRO_ORDER_NUM_TITLE'] . ' ' . $this->mOrdersId . "\n" .
						$emailVars['INTRO_DATE_TITLE'] . ' ' . date(DATE_FORMAT_LONG) . "\n" .
						$emailVars['INTRO_URL_TEXT'] . ' ' .  zen_get_page_uri( FILENAME_ACCOUNT_HISTORY_INFO, 'order_id=' . $this->mOrdersId ) . "\n\n";

		//comments area
		if( !empty( $this->info['comments'] ) ) {
			$email_order .= zen_db_output($this->info['comments']) . "\n\n";
			$emailVars['ORDER_COMMENTS'] = zen_db_output($this->info['comments']);
		} else {
			$emailVars['ORDER_COMMENTS'] = '';
		}

		//products area
		$email_order .= EMAIL_TEXT_PRODUCTS . "\n" . EMAIL_SEPARATOR . "\n";

		foreach( array_keys( $this->contents ) as $cartItemKey ) {
			$email_order .=	$this->contents[$cartItemKey]['products_quantity'] . ' x ' . $this->contents[$cartItemKey]['name'] . ($this->contents[$cartItemKey]['model'] != '' ? ' (' . $this->contents[$cartItemKey]['model'] . ') ' : '') . ' = ' .
							$currencies->display_price( $this->contents[$cartItemKey]['final_price'], $this->contents[$cartItemKey]['tax'], $this->contents[$cartItemKey]['products_quantity'], $this->getField( 'currency' ), $this->getField( 'currency_value' ) ) .
			($this->contents[$cartItemKey]['onetime_charges'] !=0 ? "\n" . TEXT_ONETIME_CHARGES_EMAIL . $currencies->display_price($this->contents[$cartItemKey]['onetime_charges'], $this->contents[$cartItemKey]['tax'], 1) : '');
			foreach( array_keys( $this->contents[$cartItemKey]['attributes'] ) as $j ) {
				$email_order .= "\n    + " . zen_decode_specialchars($this->contents[$cartItemKey]['attributes'][$j]['products_options_name']) . ' ' . zen_decode_specialchars($this->contents[$cartItemKey]['attributes'][$j]['products_options_values_name']);
			}
			$email_order .= "\n\n";
		}

		$email_order .= EMAIL_SEPARATOR . "\n";

		$emailVars['PRODUCTS_TITLE'] = EMAIL_TEXT_PRODUCTS;
		if( !empty( $this->products_ordered_html ) ) {
			$emailVars['PRODUCTS_DETAIL']='<table class="product-details" border="0" width="100%" cellspacing="0" cellpadding="2">' . $this->products_ordered_html . '</table>';
		}

//order totals area
		$html_ot = '<td class="order-totals-text alignright" width="100%">' . '&nbsp;' . '</td><td class="order-totals-num alignright" nowrap="nowrap">' . '---------' .'</td></tr><tr>';
		foreach( array_keys( $this->mOtProcessModules ) as $key ) {
			$email_order .= strip_tags($this->mOtProcessModules[$key]['title']) . ' ' . strip_tags( $this->mOtProcessModules[$key]['text'] ) . "\n";
			$html_ot .= '<td class="order-totals-text" align="right" width="100%">' . $this->mOtProcessModules[$key]['title'] . '</td><td class="order-totals-num" align="right" nowrap="nowrap">' . $this->mOtProcessModules[$key]['text'] .'</td></tr><tr>';
		}
		$emailVars['ORDER_TOTALS'] = '<table border="0" width="100%" cellspacing="0" cellpadding="2">' . $html_ot . '</table>';

//addresses area: Delivery
		$emailVars['HEADING_ADDRESS_INFORMATION']= tra( 'Address Information' );
		$emailVars['ADDRESS_DELIVERY_TITLE']		 = EMAIL_TEXT_DELIVERY_ADDRESS;
		$emailVars['ADDRESS_DELIVERY_DETAIL']		= ($this->content_type != 'virtual') ? zen_address_format( $this->delivery, true, '', "<br />") : 'n/a';
		$emailVars['SHIPPING_METHOD_TITLE']			= HEADING_SHIPPING_METHOD;
		$emailVars['SHIPPING_METHOD_DETAIL']		 = (!empty( $this->info['shipping_method'] ) ? $this->info['shipping_method'] : 'n/a');

		if ($this->content_type != 'virtual') {
			$email_order .= "\n" . EMAIL_TEXT_DELIVERY_ADDRESS . "\n" .	EMAIL_SEPARATOR . "\n" . zen_address_format( $this->delivery, FALSE, '', "\n" ) . "\n\n";
		}

		//addresses area: Billing
		$email_order .= "\n" . EMAIL_TEXT_BILLING_ADDRESS . "\n" .	EMAIL_SEPARATOR . "\n" . zen_address_format( $this->billing, FALSE, '', "\n" ) . "\n\n";
		$emailVars['ADDRESS_BILLING_TITLE']	 = EMAIL_TEXT_BILLING_ADDRESS;
		$emailVars['ADDRESS_BILLING_DETAIL']	= zen_address_format( $this->billing, true, '', "<br />");

		$emailVars['PAYMENT_METHOD_TITLE'] = $emailVars['PAYMENT_METHOD_DETAIL'] = $emailVars['PAYMENT_METHOD_FOOTER'] = '';
		if( $paymentModule = $this->getPaymentModule() ) {
			$email_order .= EMAIL_TEXT_PAYMENT_METHOD . "\n" .	EMAIL_SEPARATOR . "\n";
			$email_order .= $paymentModule->title . "\n\n";
			if( !empty( $paymentModule->email_footer ) ) {
				$email_order .= $paymentModule->email_footer . "\n\n";
			}
			$emailVars['PAYMENT_METHOD_TITLE'] = EMAIL_TEXT_PAYMENT_METHOD;
			$emailVars['PAYMENT_METHOD_DETAIL'] = $paymentModule->title;
			$emailVars['PAYMENT_METHOD_FOOTER'] = (!empty( $paymentModule->email_footer ) ? $paymentModule->email_footer : '');
		}

		// include disclaimer
		$email_order .= "\n-----\n" . sprintf(EMAIL_DISCLAIMER, STORE_OWNER_EMAIL_ADDRESS) . "\n\n";
		// include copyright
		$email_order .= "\n-----\n" . EMAIL_FOOTER_COPYRIGHT . "\n\n";

		while (strstr($email_order, '&nbsp;')) {
			$email_order = str_replace('&nbsp;', ' ', $email_order);
		}

		$emailVars['EMAIL_FIRST_NAME'] = $this->getFirstName();
//		$emailVars['EMAIL_LAST_NAME'] = $this->customer['lastname'];
//	$emailVars['EMAIL_TEXT_HEADER'] = EMAIL_TEXT_HEADER;
		$emailVars['EXTRA_INFO'] = '';
		zen_mail($customerName, $pEmailRecipient, EMAIL_TEXT_SUBJECT . EMAIL_ORDER_NUMBER_SUBJECT . $this->mOrdersId, $email_order, STORE_NAME, EMAIL_FROM, $emailVars, 'checkout','',$pFormat);

		// send additional emails
		if (SEND_EXTRA_ORDER_EMAILS_TO != '') {
			$extra_info=email_collect_extra_info('','', $customerName, $this->customer['email_address'], BitBase::getParameter( $this->customer, 'telephone' ) );
			$emailVars['EXTRA_INFO'] = $extra_info['HTML'];
			zen_mail('', SEND_EXTRA_ORDER_EMAILS_TO, tra( '[NEW ORDER]' ) . ' ' . EMAIL_TEXT_SUBJECT . EMAIL_ORDER_NUMBER_SUBJECT . $this->mOrdersId, $email_order . $extra_info['TEXT'], STORE_NAME, EMAIL_FROM, $emailVars, 'checkout_extra','',$pFormat);
		}
	}

	public function hasDifferentBillingAddress() {

		foreach( array_keys( $this->delivery ) as $addressKey ) {
			if( $this->delivery[$addressKey] != $this->billing[$addressKey] ) {
				return TRUE;
			}
		}

		return FALSE;
	}

	public static function addressPartKey( $pValue ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', (string)$pValue ) ) );
	}

	// Address-book rows for this customer that match the order snapshot.
	// Street, city, and postcode must match. Suburb and state must match when both sides have a value.
	public function matchingAddressBookIds( $pAddressType ) {
		$ids = array();
		if( ( $pAddressType !== 'delivery' && $pAddressType !== 'billing' ) || empty( $this->$pAddressType ) || !is_array( $this->$pAddressType ) ) {
			return $ids;
		}
		$customerId = !empty( $this->customer['user_id'] ) ? (int)$this->customer['user_id'] : 0;
		if( !self::verifyId( $customerId ) ) {
			return $ids;
		}
		$rows = CommerceCustomer::getAddressesFromId( $customerId );
		if( empty( $rows ) ) {
			return $ids;
		}
		$orderAddress = $this->$pAddressType;
		$street = self::addressPartKey( BitBase::getParameter( $orderAddress, 'street_address', '' ) );
		$city = self::addressPartKey( BitBase::getParameter( $orderAddress, 'city', '' ) );
		$postcode = self::addressPartKey( BitBase::getParameter( $orderAddress, 'postcode', '' ) );
		$suburb = self::addressPartKey( BitBase::getParameter( $orderAddress, 'suburb', '' ) );
		$state = self::addressPartKey( BitBase::getParameter( $orderAddress, 'state', '' ) );
		if( $street === '' || $city === '' || $postcode === '' ) {
			return $ids;
		}
		foreach( $rows as $row ) {
			if( self::addressPartKey( BitBase::getParameter( $row, 'street_address', '' ) ) !== $street ) {
				continue;
			}
			if( self::addressPartKey( BitBase::getParameter( $row, 'city', '' ) ) !== $city ) {
				continue;
			}
			if( self::addressPartKey( BitBase::getParameter( $row, 'postcode', '' ) ) !== $postcode ) {
				continue;
			}
			$bookSuburb = self::addressPartKey( BitBase::getParameter( $row, 'suburb', '' ) );
			if( $suburb !== '' && $bookSuburb !== '' && $suburb !== $bookSuburb ) {
				continue;
			}
			$bookState = self::addressPartKey( BitBase::getParameter( $row, 'state', '' ) );
			if( $state !== '' && $bookState !== '' && $state !== $bookState ) {
				continue;
			}
			$ids[] = (int)$row['address_book_id'];
		}
		return $ids;
	}

	// Write the edited order address onto the customer's matching address-book rows.
	public function storeCustomerAddressBook( $pAddressBookIds, $pHash ) {
		$customerId = !empty( $this->customer['user_id'] ) ? (int)$this->customer['user_id'] : 0;
		if( !self::verifyId( $customerId ) || empty( $pAddressBookIds ) || !is_array( $pHash ) ) {
			return array();
		}
		$name = trim( BitBase::getParameter( $pHash, 'name', '' ) );
		$first = $name;
		$last = '';
		if( strpos( $name, ' ' ) !== FALSE ) {
			list( $first, $last ) = explode( ' ', $name, 2 );
		}
		$countryId = (int)BitBase::getParameter( $pHash, 'country_id', 0 );
		$state = trim( BitBase::getParameter( $pHash, 'state', '' ) );
		$company = trim( BitBase::getParameter( $pHash, 'company', '' ) );
		$suburb = trim( BitBase::getParameter( $pHash, 'suburb', '' ) );
		$telephone = trim( BitBase::getParameter( $pHash, 'telephone', '' ) );
		$zoneId = NULL;
		if( $countryId && $state !== '' ) {
			$zoneId = $this->mDb->getOne(
				"SELECT `zone_id` FROM " . TABLE_ZONES . " WHERE `zone_country_id`=? AND (UPPER(`zone_name`)=? OR UPPER(`zone_code`)=?)",
				array( $countryId, strtoupper( $state ), strtoupper( $state ) )
			);
		}
		$store = array(
			'entry_firstname' => substr( $first, 0, 64 ),
			'entry_lastname' => substr( $last, 0, 64 ),
			'entry_company' => ( $company !== '' ? substr( $company, 0, 128 ) : NULL ),
			'entry_street_address' => substr( trim( BitBase::getParameter( $pHash, 'street_address', '' ) ), 0, 250 ),
			'entry_suburb' => ( $suburb !== '' ? substr( $suburb, 0, 64 ) : NULL ),
			'entry_city' => substr( trim( BitBase::getParameter( $pHash, 'city', '' ) ), 0, 64 ),
			'entry_state' => substr( $state, 0, 64 ),
			'entry_postcode' => substr( trim( BitBase::getParameter( $pHash, 'postcode', '' ) ), 0, 10 ),
			'entry_country_id' => $countryId,
			'entry_zone_id' => ( $zoneId ? $zoneId : NULL ),
			'entry_telephone' => ( $telephone !== '' ? substr( $telephone, 0, 32 ) : NULL ),
		);
		$updated = array();
		foreach( $pAddressBookIds as $addressBookId ) {
			$addressBookId = (int)$addressBookId;
			if( !self::verifyId( $addressBookId ) ) {
				continue;
			}
			$this->mDb->associateUpdate( TABLE_ADDRESS_BOOK, $store, array( 'address_book_id' => $addressBookId, 'customers_id' => $customerId ) );
			$updated[] = $addressBookId;
		}
		return $updated;
	}

	function getFormattedAddress( $pAddressHash, $pBreak='<br>' ) {
		$ret = '';
		if( $this->isValid() ) {
			$isHtml = strpos( '<', $pBreak ) !== FALSE;
			$ret = zen_address_format( $this->$pAddressHash, $isHtml, '', $pBreak );
		}
		return $ret;
	}

	function getDownloads() {
		$ret = array();
		if( $this->isValid() ) {
			$query = "SELECT ".$this->mDb->SQLDate('Y-m-d', 'o.date_purchased')." as `date_purchased_day`, opd.`download_maxdays`, op.`products_name`, opd.`orders_products_download_id`, opd.`orders_products_filename`, opd.`download_count`, opd.`download_maxdays`
						FROM " . TABLE_ORDERS . " o
						INNER JOIN " . TABLE_ORDERS_PRODUCTS . " op ON (o.`orders_id`=op.`orders_id`)
						INNER JOIN " . TABLE_ORDERS_PRODUCTS_DOWNLOAD . " opd ON (op.`orders_products_id`=opd.`orders_products_id`)
						WHERE o.`customers_id` = ? AND (o.`orders_status_id` >= ? AND o.`orders_status_id` <= ?) AND o.`orders_id` = ?	AND opd.`orders_products_filename` != ''
						ORDER BY op.`orders_products_id`";
			$ret = $this->mDb->getAll( $query, array( $this->getField('customers_id'), DOWNLOADS_CONTROLLER_ORDERS_STATUS, DOWNLOADS_CONTROLLER_ORDERS_STATUS_END, $this->mOrdersId ) );

// copies from includes/modules/downloads.php before git rm
/*
list($dt_year, $dt_month, $dt_day) = explode('-', $downloads->fields['date_purchased_day']);
$download_timestamp = mktime(23, 59, 59, $dt_month, $dt_day + $downloads->fields['download_maxdays'], $dt_year);
$download_expiry = date('Y-m-d H:i:s', $download_timestamp);

	echo '						<td align="center">' . zen_date_short($download_expiry) . '</td>' . "\n" .
		 '						<td align="center">' . $downloads->fields['download_count'] . '</td>' . "\n" .

// If there is a download in the order and they cannot get it, tell customer about download rules
$downloads_check_query = $this->mDb->query("select o.`orders_id`, opd.orders_products_download_id
																 from " .	TABLE_ORDERS . " o, " .	TABLE_ORDERS_PRODUCTS_DOWNLOAD . " opd
									 							 where o.`orders_id` = opd.`orders_id` and o.`orders_id` = ? and opd.orders_products_filename != '' ", array( $last_order ) );
*/

		}
		return $ret;
	}

	function getStatus() {
		$ret = NULL;
		if( !empty( $this->info['orders_status_id'] ) ) {
			$ret = $this->info['orders_status_id'];
		}
		return $ret;
	}

	// Successful charges with a gateway transaction id: the only payments an additional charge or credit can reference.
	// Excludes failed attempts, refunds (negative amounts), and purchase order / manual rows that have no transaction.
	public function getChargedPayments() {
		$ret = array();
		foreach( $this->mPayments as $paymentId => $paymentHash ) {
			if( BitBase::getParameter( $paymentHash, 'is_success' ) == 'y'
				&& BitBase::getParameter( $paymentHash, 'payment_mode' ) == 'charge'
				&& (float)BitBase::getParameter( $paymentHash, 'payment_amount', 0 ) > 0
				&& trim( (string)BitBase::getParameter( $paymentHash, 'payment_ref_id', '' ) ) !== '' ) {
				$ret[$paymentId] = $paymentHash;
			}
		}
		return $ret;
	}

	/**
	 * Replace the comment on one history row of this order. A row already emailed to the customer
	 * (customer_notified) keeps its sent text in a new, unnotified follow-up row.
	 */
	public function updateHistoryComment( $pParamHash ) {
		global $gBitUser;
		$ret = FALSE;
		$historyId = (int)BitBase::getParameter( $pParamHash, 'orders_status_history_id', 0 );
		$row = $this->mDb->getRow( "SELECT * FROM " . TABLE_ORDERS_STATUS_HISTORY . " WHERE `orders_status_history_id`=? AND `orders_id`=?", array( $historyId, $this->mOrdersId ) );
		if( empty( $row ) ) {
			$this->mErrors['history'] = tra( 'That history entry is not on this order.' );
			return $ret;
		}
		$oldComments = (string)$row['comments'];
		$newComments = zen_db_prepare_input( trim( (string)BitBase::getParameter( $pParamHash, 'comments', '' ) ) );
		if( $newComments === trim( $oldComments ) ) {
			$this->mErrors['history'] = tra( 'The note is unchanged.' );
			return $ret;
		}

		$this->StartTrans();
		$this->mDb->query( "UPDATE " . TABLE_ORDERS_STATUS_HISTORY . " SET `comments`=? WHERE `orders_status_history_id`=?", array( ( $newComments === '' ? NULL : $newComments ), $historyId ) );
		if( $row['customer_notified'] == '1' ) {
			// The follow-up keeps the old note's format so the sent text displays as the customer saw it.
			$formatGuid = self::normalizeHistoryFormatGuid( $row['format_guid'] );
			$userName = $gBitUser->getDisplayName();
			if( $formatGuid === 'html' || ( $formatGuid === NULL && self::historyCommentHasMarkup( $oldComments ) ) ) {
				$userName = htmlspecialchars( $userName, ENT_QUOTES, 'UTF-8' );
			}
			$followUp = $userName.' '.tra( 'updated the customer note on' ).' '.date( 'M j, Y g:i A', strtotime( $row['date_added'] ) ).', '.tra( 'previously' ).":\n\n"
				.( trim( $oldComments ) === '' ? tra( '(no note)' ) : $oldComments );
			$this->mDb->query( "INSERT INTO " . TABLE_ORDERS_STATUS_HISTORY . " (`orders_id`, `orders_status_id`, `date_added`, `customer_notified`, `comments`, `user_id`, `format_guid`)
								VALUES ( ?, ?, ?, ?, ?, ?, ? )", array( $this->mOrdersId, $this->getStatus(), $this->mDb->NOW(), '0', $followUp, $gBitUser->mUserId, $formatGuid ) );
		}
		$this->CompleteTrans();
		$ret = TRUE;
		return $ret;
	}

	function expungeStatus( $pOrdersStatusHistoryId ) {
		$this->mDb->query( "DELETE FROM " . TABLE_ORDERS_STATUS_HISTORY . " WHERE `orders_status_history_id`=?", array( $pOrdersStatusHistoryId ) );
	}

	/**
	 * Normalize a history format_guid for storage.
	 * Empty / omitted → NULL. markdown, simpletext, and html are stored.
	 * Unknown values are dropped (NULL) and logged.
	 */
	public static function normalizeHistoryFormatGuid( $pFormatGuid ) {
		if( $pFormatGuid === NULL || $pFormatGuid === FALSE ) {
			return NULL;
		}
		$guid = strtolower( trim( (string)$pFormatGuid ) );
		if( $guid === '' ) {
			return NULL;
		}
		if( $guid === 'markdown' || $guid === 'simpletext' || $guid === 'html' ) {
			return $guid;
		}
		bit_error_log( 'updateStatus unknown format_guid='.$guid );
		return NULL;
	}

	/**
	 * True when a comment already contains an HTML tag. Legacy rows (NULL
	 * format_guid) used this for currency spans and <br/> before formats existed.
	 */
	public static function historyCommentHasMarkup( $pComments ) {
		return is_string( $pComments ) && preg_match( '/<\/?[a-z][a-z0-9]*\b/i', $pComments );
	}

	/**
	 * Display HTML for a comment whose source is HTML. Drops active content.
	 * Keeps the inline tags currencies::format() writes (span, sup).
	 */
	public static function formatHistoryHtml( $pComments ) {
		$comments = preg_replace( '#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', (string)$pComments );
		$comments = strip_tags( $comments, '<span><sup><sub><br><b><strong><em><i><u><p><div><ul><ol><li><a><small><code><hr>' );
		$comments = preg_replace_callback( '/<([a-z0-9]+)(\s[^>]*)?>/i', function( $m ) {
			$tag = strtolower( $m[1] );
			$attrs = isset( $m[2] ) ? $m[2] : '';
			$keep = '';
			if( preg_match_all( '/\s+([a-z0-9:-]+)\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/i', $attrs, $found, PREG_SET_ORDER ) ) {
				foreach( $found as $attr ) {
					$name = strtolower( $attr[1] );
					$value = $attr[2];
					if( strncmp( $name, 'on', 2 ) === 0 ) {
						continue;
					}
					if( ( $name === 'href' || $name === 'src' ) && preg_match( '/^\s*["\']?\s*javascript:/i', $value ) ) {
						continue;
					}
					$allowed = ( $tag === 'a' ) ? array( 'href', 'title' ) : array( 'class', 'title' );
					if( !in_array( $name, $allowed, TRUE ) ) {
						continue;
					}
					$keep .= ' '.$name.'='.$value;
				}
			}
			$selfClose = ( $tag === 'br' || $tag === 'hr' ) ? ' /' : '';
			return '<'.$tag.$keep.$selfClose.'>';
		}, $comments );
		return nl2br( $comments, FALSE );
	}

	/**
	 * HTML for one history comment. Source stays in `comments`; this is display
	 * only. Does not run Liberty data plugins.
	 *
	 * simpletext / unknown / tag-free NULL → escaped nl2br.
	 * markdown → Parsedown, safe mode, raw HTML escaped.
	 * html, and NULL that already contains tags → sanitized HTML.
	 */
	public static function formatHistoryComment( $pRow ) {
		$comments = '';
		$guid = '';
		if( is_array( $pRow ) ) {
			$comments = isset( $pRow['comments'] ) ? (string)$pRow['comments'] : '';
			$guid = isset( $pRow['format_guid'] ) ? strtolower( trim( (string)$pRow['format_guid'] ) ) : '';
		} elseif( is_string( $pRow ) ) {
			$comments = $pRow;
		}
		if( $comments === '' ) {
			return '';
		}
		if( $guid === 'markdown' ) {
			require_once( UTIL_PKG_INCLUDE_PATH.'parsedown/Parsedown.php' );
			static $parser = NULL;
			if( $parser === NULL ) {
				$parser = new Parsedown();
				$parser->setSafeMode( TRUE );
				$parser->setMarkupEscaped( TRUE );
			}
			return $parser->text( $comments );
		}
		if( $guid === 'html' || ( $guid === '' && self::historyCommentHasMarkup( $comments ) ) ) {
			return self::formatHistoryHtml( $comments );
		}
		return nl2br( htmlspecialchars( $comments, ENT_QUOTES, 'UTF-8' ), FALSE );
	}

	function updateStatus( $pParamHash ) {
		global $gBitUser;

		$orderUpdated = FALSE;

		// a semaphore can be passed in to prevent two different people from updating the same order behind each other's back
		$statusCleared = TRUE;
		if( !empty( $pParamHash['last_status_id'] ) ) {
			$lastStatusId = $this->mDb->getOne( "SELECT `orders_status_history_id` FROM " . TABLE_ORDERS_STATUS_HISTORY . " WHERE `orders_id` = ? ORDER BY `date_added` DESC", array( $this->mOrdersId ) );
			if( !($statusCleared = ($lastStatusId == $pParamHash['last_status_id'])) ) {
				$this->mErrors['status'] = 'The status of this order has changed since it was opened. Please verify what has changed.';
			}
		}

		// default to order status if not specified
		$status = !empty( $pParamHash['status'] ) ? zen_db_prepare_input( $pParamHash['status'] ) : $this->getStatus();
		$comments = !empty( $pParamHash['comments'] ) ? zen_db_prepare_input( trim( $pParamHash['comments'] ) ) : NULL;
		$formatGuid = self::normalizeHistoryFormatGuid( isset( $pParamHash['format_guid'] ) ? $pParamHash['format_guid'] : NULL );

		$statusChanged = ($this->getStatus() != $status);

		if( $statusCleared && $statusChanged && ($lockError = $this->getLockedStatusError( $status )) ) {
			$this->mErrors['status'] = $lockError;
			$statusCleared = FALSE;
		}

		if( $statusCleared ) {
			if( $statusChanged || !empty( $comments ) ) {
				$this->StartTrans();
				$this->mDb->query( "UPDATE " . TABLE_ORDERS . " SET `orders_status_id` = ?, `last_modified` = ".$this->mDb->NOW()." WHERE `orders_id` = ?", array( $status, $this->mOrdersId ) );

				$this->info['orders_status_id'] = $status;
				$this->info['orders_status_name'] = zen_get_order_status_name( $status );
				$customer_notified = '0';
				if( isset( $pParamHash['notify'] ) && ( $pParamHash['notify'] == 'on' ) ) {
					$notify_comments = '';
					$notifyCommentsHtml = '';
					if( !empty( $comments ) ) {
						$notify_comments = $comments . "\n\n";
						$notifyCommentsHtml = self::formatHistoryComment( array(
							'comments' => $notify_comments,
							'format_guid' => $formatGuid,
						) );
					}

					//send emails
					$textMessage = STORE_NAME . "\n------------------------------------------------------\n" .
						tra( 'Order Number' ) . ': ' . $this->mOrdersId . "\n" .
						tra( 'Date Ordered' ) . ': ' . zen_date_long($this->info['date_purchased']) . "\n" .
						$this->getDisplayUrl() . "\n\n" .
						strip_tags( $notify_comments );
					
					if( $statusChanged ) {
						$textMessage .= tra( 'Your order has been updated to the following status' ) . ': ' . $this->info['orders_status_name'] . "\n\n";
					}
					$textMessage .= tra( 'Please reply to this email if you have any questions.' );

					$emailVars['EMAIL_CUSTOMERS_NAME']		= $this->customer['name'];
					$emailVars['EMAIL_TEXT_ORDER_NUMBER'] = tra( 'Order Number' ) . ': ' . $this->mOrdersId;
					$emailVars['EMAIL_TEXT_INVOICE_URL']	= $this->getDisplayLink();
					$emailVars['EMAIL_TEXT_DATE_ORDERED'] = tra( 'Date Ordered' ) . ': ' . zen_date_long( $this->info['date_purchased'] );
					$emailVars['EMAIL_TEXT_STATUS_COMMENTS'] = !empty( $notifyCommentsHtml ) ? $notifyCommentsHtml : nl2br( $notify_comments );
					if( $statusChanged ) {
						$emailVars['EMAIL_TEXT_STATUS_UPDATED'] = tra( 'Your order has been updated to the following status' ) . ': ';
						$emailVars['EMAIL_TEXT_NEW_STATUS'] = $this->info['orders_status_name'];
					}
					$emailVars['EMAIL_TEXT_STATUS_PLEASE_REPLY'] = tra( 'Please reply to this email if you have any questions.' );

					$emailVars['order'] = $this;
					zen_mail( $this->customer['name'], $this->customer['email_address'], STORE_NAME . ' ' . tra( 'Order Update' ) . ' #' . $this->mOrdersId, $textMessage, STORE_NAME, EMAIL_FROM, $emailVars, 'order_status');

					$customer_notified = '1';
					//send extra emails
					if (SEND_EXTRA_ORDERS_STATUS_ADMIN_EMAILS_TO_STATUS == '1' and SEND_EXTRA_ORDERS_STATUS_ADMIN_EMAILS_TO != '') {
						zen_mail('', SEND_EXTRA_ORDERS_STATUS_ADMIN_EMAILS_TO, SEND_EXTRA_ORDERS_STATUS_ADMIN_EMAILS_TO_SUBJECT . ' ' . EMAIL_TEXT_SUBJECT . ' #' . $this->mOrdersId, $textMessage, STORE_NAME, EMAIL_FROM, $emailVars, 'order_status_extra');
					}
				}

				$this->mDb->query( "INSERT INTO " . TABLE_ORDERS_STATUS_HISTORY . " (`orders_id`, `orders_status_id`, `date_added`, `customer_notified`, `comments`, `user_id`, `format_guid`)
									VALUES ( ?, ?, ?, ?, ?, ?, ? )", array( $this->mOrdersId, $status, $this->mDb->NOW(), $customer_notified, $comments, $gBitUser->mUserId, $formatGuid ) );

				$this->CompleteTrans();
				$orderUpdated = true;
			} else {
				$this->mErrors['status'] = 'Nothing to change.';
			}

			// Packages act on a status change, or on their own fields from the status form
			// (commerce_order_status_form_tpl). A service that did something sets 'handled'.
			$statusServiceHash = array(
				'params'         => $pParamHash,
				'status'         => $status,
				'status_changed' => $orderUpdated && $statusChanged,
				'order_updated'  => $orderUpdated,
				'handled'        => FALSE,
			);
			$this->invokeOrderServices( 'commerce_order_status_function', $statusServiceHash );
			if( !$orderUpdated && $statusServiceHash['handled'] ) {
				unset( $this->mErrors['status'] );
				$orderUpdated = TRUE;
			}
		}
		return $orderUpdated;
	}

	// Calls every active package service registered under $pServiceName as func( $order, &$pHash ).
	// Order hooks: commerce_order_status_function (updateStatus), commerce_checkout_process_function
	// (checkout_process after the order is created). A service reports problems in $order->mErrors.
	public function invokeOrderServices( $pServiceName, &$pHash ) {
		global $gLibertySystem;
		if( is_object( $gLibertySystem ) && ( $serviceFunctions = $gLibertySystem->getServiceValues( $pServiceName ) ) ) {
			foreach( $serviceFunctions as $func ) {
				if( function_exists( $func ) ) {
					$func( $this, $pHash );
				}
			}
		}
	}

	/**
	 * A locked order is at or past the status the store marked as the point of no return (config
	 * LOCKED_ORDERS_STATUS_ID, set on the Orders Status admin page; unset or 0 is never): work on it has
	 * begun. It cannot be moved to the cancelled status and its deadline cannot be changed. A store that
	 * has to cancel one first moves it back below the lock by whatever undoes that work.
	 */
	public function isLocked() {
		global $gCommerceSystem;
		$lockStatusId = (int)$gCommerceSystem->getConfig( 'LOCKED_ORDERS_STATUS_ID', 0 );
		return ( $lockStatusId > 0 && (int)$this->getStatus() >= $lockStatusId );
	}

	// The status a cancelled order has: config CANCELLED_ORDERS_STATUS_ID, -10 as installed
	public static function getCancelledStatusId() {
		global $gCommerceSystem;
		return (int)$gCommerceSystem->getConfig( 'CANCELLED_ORDERS_STATUS_ID', -10 );
	}

	// Why this order cannot be given $pStatusId, or NULL when the lock does not stop it
	public function getLockedStatusError( $pStatusId ) {
		$ret = NULL;
		if( $pStatusId !== NULL && $pStatusId !== '' && (int)$pStatusId == self::getCancelledStatusId() && (int)$this->getStatus() != (int)$pStatusId && $this->isLocked() ) {
			$ret = tra( 'This order is locked and cannot be cancelled: work on it has already begun.' );
		}
		return $ret;
	}

	function updateOrder( $pParamHash ) {
		$ret = FALSE;
		if( array_key_exists( 'deadline_date', $pParamHash ) && $this->isLocked() ) {
			$this->mErrors['deadline'] = tra( 'This order is locked and its deadline cannot be changed: work on it has already begun.' );
			return $ret;
		}
		if( $this->isValid() ) {
			$this->StartTrans();
			$this->mDb->associateUpdate( TABLE_ORDERS, $pParamHash, array( 'orders_id' => $this->mOrdersId ) );
			$this->CompleteTrans();
			$this->load( $this->mOrdersId );
			$ret = TRUE;
		}
		return $ret;
	}

	function changeShipping( $pQuote, $pParamHash ) {
		global $currencies;
		$this->StartTrans();
		$newTotal = 0;

		// assume a single method
		if( $newMethod = current( $pQuote['methods'] ) ) {
			foreach( array_keys( $this->totals ) as $k ) {
				if( $this->totals[$k]['class'] == 'ot_shipping' ) {
					$initialShipping = $this->totals[$k];
					$this->totals[$k]['title'] = $pQuote['module'].' '.$newMethod['title'];
					$this->totals[$k]['text'] = BitBase::getParameter( $newMethod, 'format_add_tax' );
					$this->totals[$k]['orders_value'] = BitBase::getParameter( $newMethod, 'cost_add_tax', 0 );
					$finalShipping = $this->totals[$k];
				}
				if( $this->totals[$k]['class'] == 'ot_total' ) {
					$initialTotal = $this->totals[$k]['orders_value'];
					$totalKey = $k;
				} else {
					$newTotal += $this->totals[$k]['orders_value'];
				}
			}

			$this->mDb->query( "UPDATE " . TABLE_ORDERS . " SET `shipping_module_code`=?, `shipping_method_code`=? WHERE `orders_id`=?", array( $pQuote['id'], $newMethod['code'], $this->mOrdersId ) );
			if( empty( $initialShipping ) ) {
				$finalShipping['orders_id'] = $this->mOrdersId;
				$finalShipping['class'] = 'ot_shipping';
				$finalShipping['title'] = $pQuote['module'].' '.$newMethod['title'];
				$finalShipping['text'] = $newMethod['format_add_tax'];
				$finalShipping['sort_order'] = 200;
				$finalShipping['orders_value'] = $newMethod['cost_add_tax'];
				$newTotal += $finalShipping['orders_value'];
				$this->mDb->associateInsert( TABLE_ORDERS_TOTAL, $finalShipping );
				$formatString = tra( "The shipping method was added '%s', %s for a cost change of %s. Previous order total was %s" );
				$message = sprintf( $formatString, $finalShipping['title'], $currencies->format( $finalShipping['orders_value'] ), $currencies->format( round( ($newTotal - $initialTotal), 2 ) ), $currencies->format( round( ($initialTotal), 2 ) ) );
			} else {
				$formatString = tra( "The shipping method was changed from '%s',%s to '%s',%s for a cost change of %s. Previous order total was %s" );
				$message = sprintf( $formatString, $initialShipping['title'], $currencies->format( $initialShipping['orders_value'] ), $finalShipping['title'], $currencies->format( $finalShipping['orders_value'] ), $currencies->format( round( ($newTotal - $initialTotal), 2 ) ), $currencies->format( round( ($initialTotal), 2 ) ) );
			}
			$this->totals[$totalKey]['orders_value'] = $newTotal;
			$this->totals[$totalKey]['text'] = $currencies->format( $newTotal );
			if( !empty( $_REQUEST['update_totals'] ) ) {
				$this->mDb->query( "UPDATE " . TABLE_ORDERS_TOTAL . " SET `title`=?, `orders_value`=?, `text`=? WHERE `orders_id`=? AND `class`=?", array( $finalShipping['title'], $finalShipping['orders_value'], $finalShipping['text'], $this->mOrdersId, 'ot_shipping' ) );
				$this->mDb->query( "UPDATE " . TABLE_ORDERS_TOTAL . " SET `title`=?, `orders_value`=?, `text`=? WHERE `orders_id`=? AND `class`=?", array( $this->totals[$totalKey]['title'], $this->totals[$totalKey]['orders_value'], $this->totals[$totalKey]['text'], $this->mOrdersId, 'ot_total' ) );
				$this->mDb->query( "UPDATE " . TABLE_ORDERS . " SET `order_total`=? WHERE `orders_id`=?", array( $newTotal, $this->mOrdersId ) );
			} else {
				$message .= "\n!!! ".tra( 'The order totals were NOT updated.' );
			}

			if( !empty( $pParamHash['comment'] ) ) {
				$message .= "\n--\n".trim( $pParamHash['comment'] );
			}
			$this->updateStatus( array( 'notify' => FALSE, 'comments' => $message, 'format_guid' => 'html' ) );
			$this->CompleteTrans();
		}
	}

	function combineOrders( $pParamHash ) {
		global $currencies, $gCommerceSystem, $gBitSystem;

		$sql = "SELECT * FROM " . TABLE_ORDERS . " WHERE `orders_id`=?";
		$sourceHash = $this->mDb->getRow( $sql, array( $pParamHash['source_orders_id'] ) );
		$destHash = $this->mDb->getRow( $sql, array( $pParamHash['dest_orders_id'] ) );

		$combineOrdersStatus = $gCommerceSystem->getConfig( 'COMBINE_ORDERS_STATUS_ID', DEFAULT_ORDERS_STATUS_ID );

		if( empty( $sourceHash ) ) {
			$this->mErrors['combine'] = "Order $pParamHash[source_orders_id] not found";
		} elseif( empty( $destHash ) ) {
			$this->mErrors['combine'] = "Order $pParamHash[dest_orders_id] not found";
		} elseif( $sourceHash['orders_status_id'] != $combineOrdersStatus ) {
			$this->mErrors['combine'] = "Order $pParamHash[source_orders_id] does not have status " . zen_get_order_status_name( $combineOrdersStatus );
		} elseif( $destHash['orders_status_id'] != $combineOrdersStatus ) {
			$this->mErrors['combine'] = "Order $pParamHash[dest_orders_id] does not have status " . zen_get_order_status_name( $combineOrdersStatus );
		} elseif( $pParamHash['dest_orders_id'] == $pParamHash['source_orders_id'] ) {
			$this->mErrors['combine'] = "Order $pParamHash[dest_orders_id] cannot be combined into itself";
		} elseif( trim( (string)$sourceHash['delivery_street_address'] ) == trim( (string)$destHash['delivery_street_address'] ) &&
			trim( (string)$sourceHash['delivery_suburb'] ) == trim( (string)$destHash['delivery_suburb'] ) &&
			trim( (string)$sourceHash['delivery_city'] ) == trim( (string)$destHash['delivery_city'] ) &&
			trim( (string)$sourceHash['delivery_postcode'] ) == trim( (string)$destHash['delivery_postcode'] ) &&
			trim( (string)$sourceHash['delivery_state'] ) == trim( (string)$destHash['delivery_state'] ) &&
			trim( (string)$sourceHash['delivery_country'] ) == trim( (string)$destHash['delivery_country'] ) ) {

			$this->StartTrans();
			// update new order with combined total and combined tax
			$this->mDb->query( "UPDATE ". TABLE_ORDERS . " SET `order_total`=?, `order_tax`=? WHERE `orders_id`=?", array( ($sourceHash['order_total'] + $destHash['order_total']), ($sourceHash['order_tax'] + $destHash['order_tax']), $pParamHash['dest_orders_id'] ) );
			$this->mDb->query( "UPDATE ". TABLE_ORDERS_PAYMENTS . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );

			// Move products and attributes over to new order
			$this->mDb->query( "UPDATE ". TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
			$this->mDb->query( "UPDATE ". TABLE_ORDERS_PRODUCTS . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
			$this->mDb->query( "UPDATE ". TABLE_ORDERS_PRODUCTS_DOWNLOAD . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
			$this->mDb->query( "UPDATE ". TABLE_REVIEWS . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );

			// Reassign fulfillment rows that FK to orders_id so source expunge can succeed
			if( !empty( $gBitSystem ) && $gBitSystem->isPackageActive( 'products' ) ) {
				$this->mDb->query( "UPDATE com_pod_transfers_items SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
				$this->mDb->query( "UPDATE com_pod_transfers SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
				$this->mDb->query( "UPDATE com_pod_reorders SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
			}

			if( empty( $destHash['currency'] ) ) {
				$destHash['currency'] = NULL;
				$destHash['currency_value'] = NULL;
			}

			if( $rs = $this->mDb->query( "SELECT cot.`orders_total_id`, cot.* FROM " . TABLE_ORDERS_TOTAL . " cot WHERE `orders_id`=?", array( $pParamHash['source_orders_id'] ) ) ) {
				while( $sourceTotal = $rs->fetchRow() ) {
					$destTotal = $this->mDb->getRow( "SELECT `class`, cot.* FROM " . TABLE_ORDERS_TOTAL . " cot WHERE `orders_id`=? AND `class`=?", array( $pParamHash['dest_orders_id'], $sourceTotal['class'] ) );
					if( empty( $destTotal ) ) {
						// Dest lacks this total class — move the source row onto dest
						$text = $currencies->format( $sourceTotal['orders_value'], true, $destHash['currency'], $destHash['currency_value'] );
						$this->mDb->query( "UPDATE ". TABLE_ORDERS_TOTAL . " SET `orders_id`=?, `text`=? WHERE `orders_total_id`=?", array( $pParamHash['dest_orders_id'], $text, $sourceTotal['orders_total_id'] ) );
					} else {
						$total = $sourceTotal['orders_value'] + $destTotal['orders_value'];
						$text = $currencies->format( $total, true, $destHash['currency'], $destHash['currency_value'] );
						$this->mDb->query( "UPDATE ". TABLE_ORDERS_TOTAL . " SET `orders_value`=?, `text`=? WHERE `orders_id`=? AND `class`=?", array( $total, $text, $pParamHash['dest_orders_id'], $sourceTotal['class'] ) );
					}
				}
			}

			// Move statuses over to dest
			$this->mDb->query( "UPDATE ". TABLE_ORDERS_STATUS_HISTORY . " SET `orders_id`=? WHERE `orders_id`=?", array( $pParamHash['dest_orders_id'], $pParamHash['source_orders_id'] ) );
			$this->updateStatus( array( 'notify' => !empty( $pParamHash['combine_notify'] ) , "comments" => "Order $pParamHash[source_orders_id] was combined with this order" ) );
			$delOrder = new order( $pParamHash['source_orders_id'] );
			$delOrder->expunge();
			// BitBase::CompleteTrans() does not return the ADOdb result — check mDb.
			if( !$this->mDb->CompleteTrans() ) {
				$this->mErrors['combine'] = "Combine of order $pParamHash[source_orders_id] into $pParamHash[dest_orders_id] failed and was rolled back.";
			}
		} else {
			$this->mErrors['combine'] = "Address mismatch. To combine orders, they must have the same delivery address.";
		}

		return empty( $this->mErrors['combine'] );
	}

	function isValid() {
		return $this->verifyId( $this->mOrdersId );
	}

	function getFirstName() {
		$ret = '';
		if( $this->isValid() ) {
			if( !empty( $this->customer['real_name'] ) ) {
				$names = explode(' ', $this->customer['real_name'], 2);
				$ret = $names[0];
			} elseif( !empty( $this->customer['real_name'] ) ) {
				$ret = explode(' ', $this->customer['real_name'], 1);
			} elseif( !empty( $this->billing['firstname'] ) ) {
				$ret = $this->billing['firstname'];
			} elseif( !empty( $this->delivery['firstname'] ) ) {
				$ret = $this->delivery['firstname'];
			} else {
				$ret = $this->customer['email_address'];
			}
		}
		return $ret;
	}

	function getDisplayLink() {
		$ret = '';
		if( $this->isValid() ) {
			$ret = '<a href="' .$this->getDisplayUrl() .'">'.str_replace( ':','',tra( 'Detailed Invoice:' ) ).( $this->isvalid() ? ' #'.$this->mOrdersId : '' ).'</a>';
		}
		return $ret;
	}

	function getDisplayUrl( $page = '', $parameters = '', $connection = 'NONSSL') {
		return zen_get_page_uri( 'account_history_info', 'order_id='.$this->mOrdersId );
	}

	static function getObjectByOrdersProduct( $pOrdersProductId, $pVerify=TRUE ) {
		global $gBitDb, $gBitUser;
		$ret = NULL;
		if( self::verifyId( $pOrdersProductId ) ) {
			$orderHash = $gBitDb->getRow( "SELECT co.`orders_id`, co.`customers_id` FROM " . TABLE_ORDERS . " co INNER JOIN " . TABLE_ORDERS_PRODUCTS . "cop ON (cop.`orders_id`=co.`orders_id`) WHERE `orders_products_id`=?", array( $pOrdersProductId ) );
			if( $orderHash['customers_id'] == $gBitUser->mUserId || $gBitUser->hasPermission( 'p_bitcommerce_admin' ) ) {
				$ret = new order( $orderHash['orders_id'] );
			}
		}
		return $ret;
	}


}

// maintained for backwards compatibility in the code. CommerceOrder should be invoked
class order extends CommerceOrder {

	function __construct( $pOrdersId=NULL ) {
		parent::__construct();

		if( self::verifyId( $pOrdersId ) ) {
			$this->mOrdersId = $pOrdersId;
			$this->load();
		}
	}
}

