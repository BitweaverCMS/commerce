<?php
/**
 * Product title search. Its own permission keeps crawlers from finding products the site does not list.
 */
global $gBitSystem, $gBitUser, $gBitProduct, $gBitSmarty, $gCommerceSystem;

$gBitSystem->verifyPermission( 'p_bitcommerce_product_search' );

define( 'NAVBAR_TITLE', tra( 'Search Products' ) );
$gCommerceSystem->setHeadingTitle( NAVBAR_TITLE );
require_once( DIR_FS_MODULES . 'require_languages.php' );
$breadcrumb->add( NAVBAR_TITLE );

$gBitSmarty->assign( 'metaNoIndex', 1 );

$find = BitBase::getParameter( $_GET, 'find', '' );
// setup_inc.php HTML-encodes $_GET, titles are stored plain. Also drop bytes that are not UTF-8 or that the database refuses
$find = is_string( $find ) ? trim( str_replace( "\0", '', mb_scrub( mb_substr( htmlspecialchars_decode( $find, ENT_NOQUOTES ), 0, BIT_CONTENT_MAX_TITLE_LEN, 'UTF-8' ), 'UTF-8' ) ) ) : '';
$_GET['find'] = $find; // the page links are built from it
$gBitSmarty->assign( 'searchFind', $find );

if( $find !== '' ) {
	$listHash = array(
		'find' => $find,
		'max_records' => 50,
		'page' => BitBase::getParameter( $_GET, 'page' ),
		'sort_mode' => BitBase::getParameter( $_REQUEST, 'sort_mode', CommerceProduct::LIST_HUMAN_SORT ),
		'skip_thumb_refresh' => TRUE,
		'pagination_append_sort' => TRUE,
		'pagination_nofollow' => TRUE,
	);
	$listHash[$gBitUser->hasPermission( 'p_bitcommerce_admin' ) ? 'all_status' : 'include_own'] = TRUE;

	$gBitSmarty->assign( 'listProducts', $gBitProduct->getList( $listHash ) );
	$gBitSmarty->assign( 'listInfo', $listHash );
	$gBitSmarty->assign( 'listTitle', tra( 'Search Products' ) );
}
