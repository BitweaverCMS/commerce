<?php

//
// +----------------------------------------------------------------------+
// | bitcommerce                                                          |
// +----------------------------------------------------------------------+
// | Copyright (c) 2007 bitcommerce.org                                   |
// |                                                                      |
// | http://www.bitcommerce.org                                           |
// +----------------------------------------------------------------------+
// | This source file is subject to version 2.0 of the GPL license        |
// +----------------------------------------------------------------------+
//  $Id$
//
require_once( KERNEL_PKG_CLASS_PATH.'BitSingleton.php' );

class CommerceOrderManager extends BitSingleton {

	function __construct() {
		parent::__construct();
	}

	public function __wakeup() {
		parent::__wakeup();
	}

	public function __sleep() {
		return parent::__sleep();
	}


	public function getPaymentTypes() {
		$paymentTypes = $this->mDb->getCol( "SELECT DISTINCT payment_type FROM " . TABLE_ORDERS_PAYMENTS . " ORDER BY payment_type" );
		$ret = array_merge( array( '', 'Check', 'Cash', 'Credit' ), $paymentTypes );
		return $ret;
	}

	public function getProductHistory( $pListHash ) {
		$whereSql = '';
		$bindVars = array();
		if( @BitBase::verifyId( $pListHash['products_id'] ) ) {
			$whereSql = 'cop.`products_id`=?';
			$bindVars[] = $pListHash['products_id'];
		}
		if( @BitBase::verifyId( $pListHash['user_id'] ) ) {
			$whereSql = 'lc.`user_id`=?';
			$bindVars[] = $pListHash['user_id'];
		}

		if( $whereSql ) {
			$sql = "SELECT cop.`orders_products_id` AS `hash_key`, co.*, cop.*,".$this->mDb->SQLDate( 'Y-m-d H:i', 'co.`date_purchased`' )." AS `purchase_time` 
					FROM " . TABLE_ORDERS . " co 
						INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(co.`orders_id`=cop.`orders_id`)
						LEFT OUTER JOIN " . TABLE_PRODUCTS . " cp ON(cp.`products_id`=cop.`products_id`)
						LEFT OUTER JOIN `".BIT_DB_PREFIX."liberty_content` lc ON(lc.`content_id`=cp.`content_id`)
					WHERE $whereSql
					ORDER BY co.`orders_id` DESC";
			$ret = $this->mDb->getAssoc( $sql, $bindVars  );
		}

		return $ret;
	}

	public function getOrdersToAddress( $pAddress, $pFromStatusId ) {
		$ret = array();

		$addressHash = array();
		$bindVars = array( $pFromStatusId );
		foreach( array( 'street_address'=>'street_address', 'suburb'=>'suburb', 'city'=>'city', 'postcode'=>'postcode', 'state'=>'state', 'countries_name' => 'country' ) as $key=>$col ) {
			if( isset( $pAddress[$key] ) ) {
				$addressHash[$col] = $pAddress[$key];
				$bindVars[] = $pAddress[$key];
			}
		}

		if( !empty( $addressHash ) ) {
			$sql = "SELECT orders_id FROM " . TABLE_ORDERS . " WHERE orders_status_id > 0 AND orders_status_id <= ? AND delivery_".implode( '=? AND delivery_', array_keys( $addressHash ) ).'=? ORDER BY orders_id';
			$ret = $this->mDb->getCol( $sql, $bindVars, -1, -1, -1 );
		}

		return $ret;
	}

	/**
	 * Orders in the combine status (COMBINE_ORDERS_STATUS_ID) that share a delivery address, matched the way
	 * CommerceOrder::combineOrders() matches it (trimmed street, suburb, city, postcode, state, country).
	 * An order with no street address is never grouped.
	 *
	 * @return array destination orders_id => orders_id list ascending; the destination is the lowest
	 */
	public function getCombinableGroups() {
		global $gCommerceSystem;
		$ret = array();
		$addressCols = array( 'delivery_street_address', 'delivery_suburb', 'delivery_city', 'delivery_postcode', 'delivery_state', 'delivery_country' );
		$statusId = $gCommerceSystem->getConfig( 'COMBINE_ORDERS_STATUS_ID', DEFAULT_ORDERS_STATUS_ID );
		$groups = array();
		if( $rs = $this->mDb->query( "SELECT `orders_id`, `".implode( '`, `', $addressCols )."` FROM " . TABLE_ORDERS . " WHERE `orders_status_id`=? ORDER BY `orders_id`", array( $statusId ) ) ) {
			while( $row = $rs->fetchRow() ) {
				if( trim( (string)$row['delivery_street_address'] ) === '' ) {
					continue;
				}
				$key = array();
				foreach( $addressCols as $col ) {
					$key[] = trim( (string)$row[$col] );
				}
				$groups[implode( "\n", $key )][] = (int)$row['orders_id'];
			}
		}
		foreach( $groups as $orderIds ) {
			if( count( $orderIds ) > 1 ) {
				$ret[$orderIds[0]] = $orderIds;
			}
		}
		return $ret;
	}

	/**
	 * Combine each requested group into its destination, one CommerceOrder::combineOrders() per other order.
	 * Groups are rebuilt here, so a posted id that is no longer a group destination is skipped. A failed merge
	 * stops its group; merges already made stay (each one commits or rolls back by itself).
	 *
	 * @param array $pDestOrderIds destination orders_id of each group to combine
	 * @param bool $pNotify email the customer on each merge
	 * @return array one row per merge or skipped group: dest_orders_id, source_orders_id, success, message
	 */
	public function combineGroups( $pDestOrderIds, $pNotify ) {
		require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceOrder.php' );
		$ret = array();
		$groups = $this->getCombinableGroups();
		foreach( array_unique( array_map( 'intval', (array)$pDestOrderIds ) ) as $destId ) {
			if( empty( $groups[$destId] ) ) {
				$ret[] = array( 'dest_orders_id' => $destId, 'source_orders_id' => NULL, 'success' => FALSE, 'message' => "Order $destId no longer has another order to combine at its address." );
				continue;
			}
			foreach( array_slice( $groups[$destId], 1 ) as $sourceId ) {
				// A fresh object per merge: the previous merge changed the destination's totals and history.
				$destOrder = new order( $destId );
				$combineHash = array( 'source_orders_id' => $sourceId, 'dest_orders_id' => $destId, 'combine_notify' => $pNotify );
				if( $destOrder->combineOrders( $combineHash ) ) {
					$ret[] = array( 'dest_orders_id' => $destId, 'source_orders_id' => $sourceId, 'success' => TRUE, 'message' => "Order $sourceId was combined into order $destId." );
				} else {
					$ret[] = array( 'dest_orders_id' => $destId, 'source_orders_id' => $sourceId, 'success' => FALSE, 'message' => "Order $sourceId was not combined into order $destId: ".BitBase::getParameter( $destOrder->mErrors, 'combine', 'Combine failed.' ) );
					break;
				}
			}
		}
		return $ret;
	}
}

CommerceOrderManager::loadSingleton();
