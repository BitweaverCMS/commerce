<?php
//
// +----------------------------------------------------------------------+
// |zen-cart Open Source E-commerce
// +----------------------------------------------------------------------+
// | Copyright (c) 2003 The zen-cart developers
// |
// | http://www.zen-cart.com/index.php
// |
// | Portions Copyright (c) 2003 osCommerce
// +----------------------------------------------------------------------+
// | This source file is subject to version 2.0 of the GPL license,
// | that is bundled with this package in the file LICENSE, and is
// | available through the world-wide-web at the following url:
// | http://www.zen-cart.com/license/2_0.txt.
// | If you did not receive a copy of the zen-cart license and are unable
// | to obtain it through the world-wide-web, please send a note to
// | license@zen-cart.com so we can mail you a copy immediately.
// +----------------------------------------------------------------------+
//	$Id: orders.php,v 1.61 2010/07/14 15:19:58 spiderr Exp $
//


require('includes/application_top.php');

require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceOrderManager.php' );

global $gBitThemes;
$gBitThemes->loadJavascript( CONFIG_PKG_PATH.'themes/bootstrap/bootstrap-datepicker/js/bootstrap-datepicker.js', FALSE, 600, TRUE, FALSE );
$gBitThemes->loadCss( CONFIG_PKG_PATH.'themes/bootstrap/bootstrap-datepicker/css/bootstrap-datepicker3.css', TRUE, 300, TRUE, FALSE, FALSE );
$gBitThemes->loadAjax( 'jquery', array( UTIL_PKG_PATH.'javascript/jquery/plugins/colorbox/jquery.colorbox-min.js' ), NULL, FALSE, FALSE );
$gBitThemes->loadCss( UTIL_PKG_PATH.'javascript/jquery/plugins/colorbox/colorbox.css', FALSE, 300, FALSE, FALSE, FALSE );

// Request-only: do not mutate mConfig (APCu-cached BitSystem singleton).
$gBitSystem->setRequestConfig( 'layout-body', '-fluid' );

$currencies = new currencies();

// Put this after header.php because we have a custom <header> when viewing an order
define('HEADING_TITLE', ( (!empty( $_REQUEST['oID'] )) ? ' #'.$_REQUEST['oID'] : tra( 'Orders' )));


if( !empty( $order ) && is_a( $order, 'CommerceOrder' ) ) {
	$gBitSmarty->assign( 'orderStatuses', commerce_get_statuses( TRUE ) );
	$gBitSmarty->assignByRef( 'order', $order ); 
	$gBitSmarty->assignByRef( 'currencies', $currencies ); 
	$gBitSmarty->assignByRef( 'order', $order );
	$combineOrdersStatusId = $gCommerceSystem->getConfig( 'COMBINE_ORDERS_STATUS_ID', DEFAULT_ORDERS_STATUS_ID );
	$gBitSmarty->assign( 'combineOrdersStatusName', zen_get_order_status_name( $combineOrdersStatusId ) ); 
	require_once( BITCOMMERCE_PKG_CLASS_PATH.'CommerceProductManager.php' );
	$productManager = new CommerceProductManager();

	if( $gBitThemes->isAjaxRequest() ) {

		if( !empty( $_REQUEST['new_option_id'] ) ) {
			if( $optionValues = $productManager->getOptionsList( array( 'products_options_id' => $_REQUEST['new_option_id'] ) ) ) {
				$optionComment = '';
				if( !empty( $optionValues[$_REQUEST['new_option_id']]['values'] ) ) {
					foreach( $optionValues[$_REQUEST['new_option_id']]['values'] as $optValId=>$optVal ) {
						$optionValuesList[$optValId] = $optVal['products_options_values_name'].' ('.$optValId.')';
						if( $optVal['products_options_values_comment'] ) {
							$optionComment .= '<span class="help-block">'.$optVal['products_options_values_comment'].'</span>';
						}
					}
				} else {
	//				$optionValuesList[$optionValues[$_REQUEST['new_option_id']]['products_options_values_id']] = $optionValues[$_REQUEST['new_option_id']]['products_options_values_name'];
				}
				$existingSameOption = array();
				if( BitBase::verifyId( $_REQUEST['orders_products_id'] ?? 0 ) ) {
					$existingSameOption = $gBitDb->getAll(
						"SELECT `orders_products_attributes_id`, `products_options_name`, `products_options_values_name`, `products_options_values_id`
						 FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . "
						 WHERE `orders_id`=? AND `orders_products_id`=? AND `products_options_id`=?",
						array( $_REQUEST['oID'], $_REQUEST['orders_products_id'], $_REQUEST['new_option_id'] )
					);
				}
				if( !empty( $optionValuesList ) ) {
					$gBitSmarty->loadPlugin( 'smarty_function_html_options' );
					$nullTempalte = new Smarty_Internal_Template( "bitpackage:themes/null.tpl", $gBitSmarty );
					print smarty_function_html_options(array( 'options'			=> $optionValuesList,
																'name'			=> 'add_order_povid',
																'class'			=> 'form-control',
																'print_result'	=> FALSE ), $nullTempalte );
				}
				if( $optionValues[$_REQUEST['new_option_id']]['products_options_types_id'] == PRODUCTS_OPTIONS_TYPE_TEXT ) {
					print '<input type="text" class="form-control" name="add_order_povid_text">';
				}
				if( !empty( $existingSameOption ) ) {
					$replaceLabels = array();
					foreach( $existingSameOption as $existingOpt ) {
						$replaceLabels[] = $existingOpt['products_options_name'].': '.$existingOpt['products_options_values_name'].' ('.$existingOpt['products_options_values_id'].')';
					}
					$replaceNoteId = 'replace-option-note-'.(int)$_REQUEST['orders_products_id'];
					print '<div class="checkbox"><label><input type="checkbox" name="replace_existing_option" value="1" checked="checked" onchange="document.getElementById(\''.$replaceNoteId.'\').style.display=this.checked?\'\':\'none\';"> '.tra( 'Replace existing option' ).'</label></div>';
					print '<p class="help-block text-warning" id="'.$replaceNoteId.'">'.htmlspecialchars( tra( 'This will replace the existing option on this line:' ).' '.implode( '; ', $replaceLabels ) ).'</p>';
				}
				if( BitBase::verifyId( $_REQUEST['orders_products_id'] ?? 0 ) ) {
					print '<input class="btn btn-sm btn-primary" type="submit" value="save" name="save_new_option">';
				} else {
					print '<button class="btn btn-sm btn-primary" type="button" onclick="addNewProductOption();">'.tra( 'Add option' ).'</button>';
				}
				print $optionComment;
			} else {
				print "<span class='alert alert-danger'>Unkown Option</span>";
			}
		} else {
			$addressType = BitBase::getParameter( $_REQUEST, 'address_type', 'billing' );
			$entry = $order->$addressType;
			if( isset( $entry['countries_id'] ) ) {
				$countryId =	$entry['countries_id'];
			} elseif( is_string( $entry ) ) {
				$countryId = zen_get_country_id( $entry );
			} else {
				$countryId = NULL;
			}
			if( defined( 'ACCOUNT_STATE' ) && ACCOUNT_STATE == 'true' ) {
				$statePullDown = zen_draw_input_field('address_state', $entry['state'] );
				$gBitSmarty->assign( 'statePullDown', $statePullDown );
			}

			$gBitSmarty->assign( 'countryPullDown', zen_get_country_list('address_country_id', $countryId, 'autocomplete="'.$addressType.' country-name" ' ) );
			$gBitSmarty->assignByRef( 'address', $entry );
			$gBitSmarty->assign( 'customerAddressIds', $order->matchingAddressBookIds( $addressType ) );

			if( !empty( $_REQUEST['address_type'] ) ) {
				$gBitSmarty->display( 'bitpackage:bitcommerce/order_address_edit.tpl' );
			} else {
				print "<span class='alert alert-danger'>Empty Option</span>";
			}
		}

		exit;
	} else {

		require(DIR_FS_ADMIN_INCLUDES . 'header.php');

		require( BITCOMMERCE_PKG_CLASS_PATH.'CommerceReview.php' );
		$reviewListHash = array( 'customers_id' => $order->customer['customers_id'] );
		$gBitSmarty->assign( 'orderReviews', CommerceReview::getList( $reviewListHash ) );

		$optionsList = $productManager->getOptions();
		$optionsList[0] = "Add new order option...";
		$gBitSmarty->assignByRef( 'optionsList', $optionsList );

		if( !empty( $_REQUEST['del_ord_prod_att_id'] ) ) {
			$gBitDb->StartTrans();
			$delOption = $gBitDb->getRow( "SELECT * FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " WHERE `orders_products_attributes_id`=? AND `orders_id`=? ", array( $_REQUEST['del_ord_prod_att_id'], $_REQUEST['oID'] ) );
			$rs = $gBitDb->query( "DELETE FROM " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " WHERE `orders_products_attributes_id`=? AND `orders_id`=? ", array( $_REQUEST['del_ord_prod_att_id'], $_REQUEST['oID'] ) );
			$order->updateStatus( array( 'comments' => 'Deleted Product Option: '.$delOption['products_options_name'].' => '.$delOption['products_options_values_name'].' ('.$_REQUEST['del_ord_prod_att_id'].')' ) );
			$gBitDb->CompleteTrans();
			bit_redirect( $_SERVER['SCRIPT_NAME'].'?oID='.$_REQUEST['oID'] );
		}

		if( !empty( $_REQUEST['action'] ) ) {
		switch( $_REQUEST['action'] ) {
			case 'process':
				if( $order->getField( 'orders_status_id' ) == $gCommerceSystem->getConfig( 'DEFAULT_ORDERS_STATUS_ID' ) ) {
					$order->updateStatus( array( 'status' => $gCommerceSystem->getConfig( 'PROCESSING_ORDERS_STATUS_ID', $gCommerceSystem->getConfig( 'DEFAULT_ORDERS_STATUS_ID' ) ) ) );
				}
				break;
			case 'save_new_option':
				$gBitDb->StartTrans();
				$historyBits = $order->storeOrderProductAttribute(
					$_REQUEST['orders_products_id'] ?? 0,
					$_REQUEST['add_order_povid'] ?? 0,
					BitBase::getParameter( $_REQUEST, 'add_order_povid_text', '' ),
					!empty( $_REQUEST['replace_existing_option'] )
				);
				if( $historyBits === FALSE ) {
					$gBitDb->FailTrans();
					$messageStack->add_session( 'The option was not added: unknown option or line item.', 'error' );
				} elseif( !empty( $historyBits ) ) {
					$order->updateStatus( array(
						'comments' => 'Product Option: '.implode( '; ', $historyBits ),
						'notify' => FALSE,
					) );
				}
				$gBitDb->CompleteTrans();
				bit_redirect( BITCOMMERCE_PKG_URL.'admin/orders.php?oID='.$_REQUEST['oID'] );
				break;
			case 'save_new_product':
				$newQuantity = BitBase::getParameter( $_REQUEST, 'new_quantity', 1 );
				$newProductId = BitBase::getParameter( $_REQUEST, 'new_product_id' );
				$newPovids = BitBase::getParameter( $_REQUEST, 'new_order_povid', array() );
				if( !is_array( $newPovids ) ) {
					$newPovids = ( $newPovids === '' || $newPovids === NULL ) ? array() : array( $newPovids );
				}
				if( BitBase::verifyId( $_REQUEST['add_order_povid'] ?? 0 ) ) {
					$newPovids[] = $_REQUEST['add_order_povid'];
				}
				$newPovidTexts = BitBase::getParameter( $_REQUEST, 'new_order_povid_text', array() );
				if( !is_array( $newPovidTexts ) ) {
					$newPovidTexts = array();
				}
				$addPovidText = trim( (string)BitBase::getParameter( $_REQUEST, 'add_order_povid_text', '' ) );
				if( $addPovidText !== '' && BitBase::verifyId( $_REQUEST['add_order_povid'] ?? 0 ) ) {
					$newPovidTexts[$_REQUEST['add_order_povid']] = $addPovidText;
				}
				if( $order->addProductToOrder( $newProductId, $newQuantity, $newPovids, $newPovidTexts ) ) {
					$comment = 'Added Product to order: '.$newQuantity.' x '.$newProductId;
					if( !empty( $order->mAddedProductOptions ) ) {
						$comment .= '; '.implode( '; ', $order->mAddedProductOptions );
					}
					$order->updateStatus( array( 'comments' => $comment, 'notify' => FALSE ) );
					bit_redirect( $_SERVER['SCRIPT_NAME'].'?oID='.$_REQUEST['oID'] );
				} else {
					$feedback = $order->mErrors['new_product'];
				}
				break;
			case 'save_payment':
				if( $gCommerceOrderManager->storeOrdersPayment( $_REQUEST, $order ) ) {
					$messageStack->add_session( SUCCESS_ORDER_UPDATED, 'success' );
				} else {
					$messageStack->add_session( 'The payment was not recorded: '.BitBase::getParameter( $order->mErrors, 'status' ), 'error' );
				}
				zen_redirect( zen_href_link_admin( FILENAME_ORDERS, zen_get_all_get_params( array('action') ), 'SSL') );
				break;
			case 'save_address':
				$addressType = $_REQUEST['address_type'];
				if( $addressType !== 'delivery' && $addressType !== 'billing' ) {
					break;
				}
				$customerAddressIds = array();
				if( !empty( $_REQUEST['update_customer_address'] ) ) {
					$customerAddressIds = $order->matchingAddressBookIds( $addressType );
				}
				$statusMsg = 'Updated '.$addressType." address. Previously:\n\n".$order->getFormattedAddress( $addressType, "\n" );
				if( !empty( $customerAddressIds ) ) {
					$statusMsg .= "\nUpdated customer address ".implode( ', ', $customerAddressIds ).'.';
				}
				$order->updateStatus( array( 'comments' => $statusMsg ) );
				$saveAddress[$addressType.'_name'] = $_REQUEST['address_name'];
				$saveAddress[$addressType.'_company'] = $_REQUEST['address_company'];
				$saveAddress[$addressType.'_street_address'] = $_REQUEST['address_street_address'];
				$saveAddress[$addressType.'_suburb'] = $_REQUEST['address_suburb'];
				$saveAddress[$addressType.'_city'] = $_REQUEST['address_city'];
				$saveAddress[$addressType.'_state'] = $_REQUEST['address_state'];
				$saveAddress[$addressType.'_postcode'] = $_REQUEST['address_postcode'];
				$saveAddress[$addressType.'_country'] = zen_get_country_name( $_REQUEST['address_country_id'] );
				$saveAddress[$addressType.'_telephone'] = $_REQUEST['address_telephone'];
				$gBitDb->StartTrans();
				$gBitDb->associateUpdate( TABLE_ORDERS, $saveAddress, array( 'orders_id'=>$_REQUEST['oID'] ) );
				if( !empty( $customerAddressIds ) ) {
					$order->storeCustomerAddressBook( $customerAddressIds, array(
						'name' => $_REQUEST['address_name'],
						'company' => $_REQUEST['address_company'],
						'street_address' => $_REQUEST['address_street_address'],
						'suburb' => $_REQUEST['address_suburb'],
						'city' => $_REQUEST['address_city'],
						'state' => $_REQUEST['address_state'],
						'postcode' => $_REQUEST['address_postcode'],
						'country_id' => $_REQUEST['address_country_id'],
						'telephone' => $_REQUEST['address_telephone'],
					) );
				}
				$gBitDb->CompleteTrans();
				bit_redirect( $_SERVER['SCRIPT_NAME'].'?oID='.$_REQUEST['oID'] );
				exit;
				break;
			case 'update_deadline':
				if( empty( $dateTime = BitBase::getParameter( $_REQUEST, 'deadline_date', NULL ) ) ) {
					$dateTime = NULL;
					$statusMsg = 'Removed order deadline of '.$order->getField( 'deadline_date' );
				} else {
					$statusMsg = 'Set order deadline of '.$dateTime;
				}
				if( $order->updateOrder( array( 'deadline_date' => $dateTime ) ) ) {
					$order->updateStatus( array( 'comments' => $statusMsg ) );
				} else {
					$messageStack->add_session( 'The deadline was not changed: '.BitBase::getParameter( $order->mErrors, 'deadline' ), 'error' );
				}
				zen_redirect(zen_href_link_admin(FILENAME_ORDERS, zen_get_all_get_params(array('action')), 'SSL'));
				break;
			case 'update_order':
				if( $order->adjustOrder( $_REQUEST, $_SESSION ) ) {
					$messageStack->add_session( SUCCESS_ORDER_UPDATED, 'success' );
					// Problems reported by order services (commerce_order_status_function)
					foreach( $order->mErrors as $errorKey => $errorText ) {
						if( $errorKey != 'status' && is_string( $errorText ) ) {
							$messageStack->add_session( $errorText, 'warning' );
						}
					}
				} else {
					$messageStack->add_session( 'The order was not updated: '.BitBase::getParameter( $order->mErrors, 'status' ), 'error' );
				}
				zen_redirect( zen_href_link_admin( FILENAME_ORDERS, zen_get_all_get_params( array('action') ), 'SSL') );
				break;
			case 'update_history':
				$gBitUser->verifyTicket();
				if( $order->updateHistoryComment( $_REQUEST ) ) {
					$messageStack->add_session( tra( 'The note was saved.' ), 'success' );
				} else {
					$messageStack->add_session( tra( 'The note was not saved' ).': '.BitBase::getParameter( $order->mErrors, 'history' ), 'error' );
				}
				zen_redirect( zen_href_link_admin( FILENAME_ORDERS, zen_get_all_get_params( array('action') ), 'SSL') );
				break;
			case 'email':
				if( validate_email_syntax( $_REQUEST['email'] ) ) {
					$order->sendOrderEmail( $_REQUEST['email'], $_REQUEST['email_format'] );
					$messageStack->add_session('Copy of receipt emailed to '.$_REQUEST['email'], 'success');
					bit_redirect( BITCOMMERCE_PKG_URL.'admin/orders.php?oID='.$_REQUEST['oID'] );
				}
				break;
			case 'combine':
				if( !BitBase::verifyId( BitBase::getParameter( $_REQUEST, 'combine_order_id' ) ) ) {
					$messageStack->add_session( 'Combine failed: enter a valid destination order number.', 'error' );
					bit_redirect( BITCOMMERCE_PKG_URL.'admin/orders.php?oID='.$_REQUEST['oID'] );
				}
				$combineOrder = new order( $_REQUEST['combine_order_id'] );
				$combineHash['source_orders_id'] = $_REQUEST['oID'];
				$combineHash['dest_orders_id'] = $_REQUEST['combine_order_id'];
				$combineHash['combine_notify'] = !empty( $_REQUEST['combine_notify'] );
				if( $combineOrder->combineOrders( $combineHash ) ) {
					$messageStack->add_session( 'Order '.$_REQUEST['oID'].' was combined into order '.$_REQUEST['combine_order_id'].'.', 'success' );
					bit_redirect( BITCOMMERCE_PKG_URL.'admin/orders.php?oID='.$_REQUEST['combine_order_id'] );
				}
				$messageStack->add_session( BitBase::getParameter( $combineOrder->mErrors, 'combine', 'Combine failed.' ), 'error' );
				bit_redirect( BITCOMMERCE_PKG_URL.'admin/orders.php?oID='.$_REQUEST['oID'] );
				break;
			case 'delete':
				$formHash['action'] = 'deleteconfirm';
				$formHash['oID'] = $oID;
				$gBitSystem->confirmDialog( $formHash, array( 'confirm_item' => 'Are you sure you want to delete order #'.$oID.'?', 'error' => 'This cannot be undone!' ) );
				break;
			case 'deleteconfirm':
				$gBitUser->verifyTicket();
				if( $order->expunge( !empty( $_POST['restock'] ) ) ) {
					bit_redirect( BITCOMMERCE_PKG_URL.'admin/' );
				}
				break;
			default:
				// reset single download to on
				if( !empty( $_REQUEST['ord_prod_att_id'] ) ) {
					
				}
				if( !empty( $_GET['download_reset_on'] ) ) {
					// adjust download_maxdays based on current date
					$check_status = $gBitDb->Execute("select customers_name, customers_email_address, orders_status_id,
												date_purchased from " . TABLE_ORDERS . "
												where `orders_id` = '" . $_REQUEST['oID'] . "'");
					$zc_max_days = zen_date_diff($check_status->fields['date_purchased'], date('Y-m-d H:i:s', time())) + DOWNLOAD_MAX_DAYS;

					$update_downloads_query = "update " . TABLE_ORDERS_PRODUCTS_DOWNLOAD . " set download_maxdays='" . $zc_max_days . "', download_count='" . DOWNLOAD_MAX_COUNT . "' where `orders_id`='" . $_REQUEST['oID'] . "' and orders_products_download_id='" . $_GET['download_reset_on'] . "'";
					$gBitDb->Execute($update_downloads_query);
					unset($_GET['download_reset_on']);

					$messageStack->add_session(SUCCESS_ORDER_UPDATED_DOWNLOAD_ON, 'success');
					zen_redirect(zen_href_link_admin(FILENAME_ORDERS, zen_get_all_get_params(array('action')), 'SSL'));
				}
				// reset single download to off
				if( !empty( $_GET['download_reset_off'] ) ) {
					// adjust download_maxdays based on current date
					$update_downloads_query = "update " . TABLE_ORDERS_PRODUCTS_DOWNLOAD . " set download_maxdays='0', download_count='0' where `orders_id`='" . $_REQUEST['oID'] . "' and orders_products_download_id='" . $_GET['download_reset_off'] . "'";
					unset($_GET['download_reset_off']);
					$gBitDb->Execute($update_downloads_query);

					$messageStack->add_session(SUCCESS_ORDER_UPDATED_DOWNLOAD_OFF, 'success');
					zen_redirect(zen_href_link_admin(FILENAME_ORDERS, zen_get_all_get_params(array('action')), 'SSL'));
				}
				break;
			}
		}
		if( !empty( $_REQUEST['delete_status'] ) ) {
			if( $gBitUser->isAdmin() ) {
				$order->expungeStatus( $_REQUEST['delete_status'] );
				bit_redirect( $_SERVER['SCRIPT_NAME'].'?oID='.$_REQUEST['oID'] );
			}
		}

		$gBitSmarty->assign( 'customerStats', zen_get_customers_stats( $order->customer['customers_id'] ) );
	}
}

if( $order_exists ) {
	if( $paymentModule = $order->getPaymentModule() ) {
		if( method_exists( $paymentModule, 'admin_notification' ) ) {
			$gBitSmarty->assign( 'notificationBlock', $paymentModule->admin_notification($oID) );
		}
	}

	$siblingOrderIds = array();
/*
	if( $gCommerceSystem->getConfig( 'DEFAULT_ORDERS_STATUS_ID' ) == $order->getStatus() ) {
		$siblingOrderIds = $gCommerceOrderManager->getOrdersToAddress( $order->delivery, $order->getStatus() );
	}
*/
	$siblingOrderIds = $gCommerceOrderManager->getOrdersToAddress( $order->delivery, 39 ); // Crude hard code 
	$gBitSmarty->assign( 'siblingOrderIds', $siblingOrderIds );
	// Prefill only with an order combineOrders() accepts: the earliest sibling in
	// the combine status (COMBINE_ORDERS_STATUS_ID, default New). Empty when the
	// order on screen is that sibling or none has the status.
	$combineOrderIdDefault = '';
	if( !empty( $siblingOrderIds ) ) {
		$bindVars = array_map( 'intval', $siblingOrderIds );
		$bindVars[] = $gCommerceSystem->getConfig( 'COMBINE_ORDERS_STATUS_ID', DEFAULT_ORDERS_STATUS_ID );
		$earliestSiblingId = (int)$gBitDb->getOne( "SELECT MIN(`orders_id`) FROM " . TABLE_ORDERS . " WHERE `orders_id` IN (" . implode( ',', array_fill( 0, count( $siblingOrderIds ), '?' ) ) . ") AND `orders_status_id`=?", $bindVars );
		if( $earliestSiblingId && $earliestSiblingId != (int)$order->mOrdersId ) {
			$combineOrderIdDefault = $earliestSiblingId;
		}
	}
	$gBitSmarty->assign( 'combineOrderIdDefault', $combineOrderIdDefault );

	$gBitSmarty->assign( 'isForeignCurrency', !empty( $order->info['currency'] ) && $order->info['currency'] != DEFAULT_CURRENCY );
	$gBitSmarty->assign( 'customersInterests', CommerceCustomer::getCustomerInterests( $order->customer['customers_id'] ) );

	print '<div class="row">';
	print '<div class="col-md-8">'.$gBitSmarty->fetch( 'bitpackage:bitcommerce/admin_order.tpl' );

	include( DIR_WS_MODULES."orders_download.php" );

	global $gBitUser;
	// only super admin's can monkey with 
	if( $gBitUser->hasPermission( 'p_admin' ) ) {
		// scan fulfillment modules
		$fulfillmentFiles = array();
		$fulfillDir = DIR_FS_MODULES . 'fulfillment/';
		if( is_readable( $fulfillDir ) && $fulfillHandle = opendir( $fulfillDir ) ) {
			while( $ffFile = readdir( $fulfillHandle ) ) {
				if( is_file( $fulfillDir.$ffFile.'/admin_order_inc.php' ) ) {
					include( $fulfillDir.$ffFile.'/admin_order_inc.php' );
				}
			}
		}
	}

	print '</div>';
	print '<div class="col-md-4 pt-1">'.$gBitSmarty->fetch( 'bitpackage:bitcommerce/admin_order_status_history_inc.tpl' ).'</div>';
	print '</div>';

	// check if order has open gv
	$gv_check = $gBitDb->query("SELECT `order_id`, `unique_id` FROM " . TABLE_COUPON_GV_QUEUE ." WHERE `order_id` = ? AND `release_flag`='N'", array( $_REQUEST['oID'] ) );
	if ($gv_check->RecordCount() > 0) {
		echo '<a class="btn btn-default btn-sm" href="' . zen_href_link_admin(FILENAME_GV_QUEUE, 'order=' . $_REQUEST['oID']) . '">' . tra( 'Gift Queue' ) . '</a>';
	}
}

require(DIR_FS_ADMIN_INCLUDES . 'footer.php'); 
require(DIR_FS_ADMIN_INCLUDES . 'application_bottom.php'); 
