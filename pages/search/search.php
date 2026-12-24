<?php
$gBitSmarty->display( 'bitpackage:bitcommerce/mod_search.tpl' );
if( $find !== '' ) {
	$gBitSmarty->display( 'bitpackage:bitcommerce/list_products.tpl' );
}
