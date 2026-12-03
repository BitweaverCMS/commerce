{if $searchScopes}
{form id="order-list-form" method="get"}
{assign var=currentScope value=$smarty.session.search_scope|default:'all'}
{assign var=currentComparison value=$smarty.session.orders_status_comparison|default:''}
<input type="checkbox" class="sr-only" id="oss-show"{if $smarty.session.search} checked{/if}>
{foreach from=$searchScopes key=scopeKey item=scopeLabel}<input type="radio" class="sr-only" name="search_scope" id="oss-{$scopeKey}" value="{$scopeKey}"{if $scopeKey == $currentScope} checked{/if}>{/foreach}
{foreach from=$statusComparisons key=compKey item=comp}<input type="radio" class="sr-only" name="orders_status_comparison" id="osc-{$compKey}" value="{$comp.value|escape}"{if $comp.value == $currentComparison} checked{/if}>{/foreach}
<style>
.oss-label { display:none; }
.order-toolbar .floaticon { line-height:30px; }
.order-toolbar .floaticon label { margin:0; font-weight:normal; }
.order-toolbar .floaticon .dropdown { display:inline-block; }
.order-toolbar .floaticon > .dropdown > .btn { padding:1px 5px; margin-left:5px; }
form:has(#oss-show:not(:checked)) .order-search { display:none; }
{foreach from=$searchScopes key=scopeKey item=scopeLabel}form:has(#oss-{$scopeKey}:checked) .oss-label-{$scopeKey} { display:inline; }
{/foreach}{foreach from=$statusComparisons key=compKey item=comp}form:has(#osc-{$compKey}:checked) .osc-label-{$compKey} { display:inline; }
{/foreach}
</style>
{if $orderFilters && $listOrders}{assign var=hasOrderFilters value=TRUE}{else}{assign var=hasOrderFilters value=FALSE}{/if}
{if $hasOrderFilters && $orderFilters.products}{assign var=hasProductFilters value=TRUE}{else}{assign var=hasProductFilters value=FALSE}{/if}
<div class="row order-toolbar">
	<div class="{if $hasOrderFilters}col-xs-12 col-sm-6{else}col-xs-10 col-sm-11{/if} form-group order-status">
		<div class="input-group input-group-sm">
			<div class="input-group-btn">
				<button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown">{foreach from=$statusComparisons key=compKey item=comp}<span class="oss-label osc-label-{$compKey}">{$comp.label|escape}</span>{/foreach} <span class="caret"></span></button>
				<ul class="dropdown-menu">{foreach from=$statusComparisons key=compKey item=comp}<li><label for="osc-{$compKey}" class="btn btn-link">{$comp.label|escape}</label></li>{/foreach}</ul>
			</div>
			{html_options class="form-control" name="orders_status_id" options=$commerceStatuses selected=$smarty.session.orders_status_id|default:'all'}
			<label class="input-group-addon"><input type="checkbox" name="orders_products" value="1" {if $smarty.session.orders_products}checked{/if}> <i class="fa fal fa-list"></i></label>
			<span class="input-group-btn"><input class="btn btn-default" type="submit" value="{tr}Show{/tr}" name="list_filter"/></span>
		</div>
	</div>
	{if $hasOrderFilters}
	<div class="col-xs-12 col-sm-6 form-group order-filters">
		<div class="floaticon"><span class="dropdown">
			<a href="#" class="dropdown-toggle ols-toggle" data-toggle="dropdown" title="{tr}Sort Order{/tr}">{booticon iname="fa-sort-amount-down"}<span class="ols-label ols-label-oldest"><span class="hidden-sm hidden-xs"> {tr}Oldest First{/tr}</span></span><span class="ols-label ols-label-deadline"><span class="hidden-sm hidden-xs"> {tr}Deadline{/tr}</span></span><span class="ols-label ols-label-price"><span class="hidden-sm hidden-xs"> {tr}Price{/tr}</span></span></a>
			<ul class="dropdown-menu dropdown-menu-right">
				<li><label for="olf-sort-any" class="btn btn-link btn-sm btn-block">{tr}Purchase Date{/tr} <span class="text-muted">{tr}Newest First{/tr}</span></label></li>
				<li><label for="olf-sort-oldest" class="btn btn-link btn-sm btn-block">{tr}Purchase Date{/tr} <span class="text-muted">{tr}Oldest First{/tr}</span></label></li>
				{if $orderFilters.deadline}<li><label for="olf-sort-deadline" class="btn btn-link btn-sm btn-block">{tr}Deadline{/tr} <span class="text-muted">{tr}Soonest First{/tr}</span></label></li>{/if}
				<li><label for="olf-sort-price" class="btn btn-link btn-sm btn-block">{tr}Price{/tr} <span class="text-muted">{tr}Highest First{/tr}</span></label></li>
			</ul>
		</span>{if $hasProductFilters}<label for="olf-show" class="icon" title="{tr}Product Options{/tr}">{booticon iname="fa-filter"}</label>{/if}{if $combineGroupCount && !$combinableView}<a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/index.php?combinable=1" class="icon combine-view-link" title="{tr}Combinable Orders{/tr}: {$combineGroupCount}">{booticon iname="fa-code-merge"}<span class="badge">{$combineGroupCount}</span></a>{/if}<label for="oss-show" class="icon" title="{tr}Search{/tr}">{booticon iname="fa-search"}</label></div>
		<input type="checkbox" id="olf-deadline" class="sr-only">{if $hasProductFilters}<input type="checkbox" id="olf-show" class="sr-only">{/if}
		<input type="radio" name="olf_sort" id="olf-sort-any" value="any" form="olf-none" class="sr-only" checked><input type="radio" name="olf_sort" id="olf-sort-oldest" value="oldest" form="olf-none" class="sr-only">{if $orderFilters.deadline}<input type="radio" name="olf_sort" id="olf-sort-deadline" value="deadline" form="olf-none" class="sr-only">{/if}<input type="radio" name="olf_sort" id="olf-sort-price" value="price" form="olf-none" class="sr-only">
		{foreach from=$orderFilters.groups key=groupKey item=group}
		<input type="radio" name="olf_{$groupKey}" id="olf-{$groupKey}-any" value="any" form="olf-none" class="sr-only" checked>
		{foreach from=$group.options key=optionKey item=option}<input type="radio" name="olf_{$groupKey}" id="olf-{$groupKey}-{$optionKey}" value="{$optionKey}" form="olf-none" class="sr-only">{/foreach}
		{/foreach}
		{foreach from=$orderFilters.groups key=groupKey item=group}{if !$group.product}
		<div class="btn-group">
			<button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" title="{$group.title|escape}">{if $group.icon}{booticon iname=$group.icon}<span class="sr-only">{$group.title|escape}</span>{else}{$group.title|escape}{/if} <span class="caret"></span></button>
			<ul class="dropdown-menu">{foreach from=$group.options key=optionKey item=option}<li><label for="olf-{$groupKey}-{$optionKey}" class="btn btn-link btn-sm btn-block"><span class="badge pull-right">{$option.count}</span> {$option.label|escape}</label></li>{/foreach}</ul>
		</div>
		{/if}{/foreach}
		{if $orderFilters.deadline}
		<label for="olf-deadline" class="btn btn-default btn-sm olf-deadline" title="{tr}Deadline{/tr}: {$orderFilters.deadline}"><i class="fa fal fa-clock"></i></label>
		<label for="olf-deadline" class="btn btn-primary btn-sm olf-chip olf-chip-deadline" title="{tr}Deadline{/tr}"><i class="fa fal fa-clock"></i> <i class="fa fal fa-times"></i></label>
		{/if}
		{foreach from=$orderFilters.groups key=groupKey item=group}{foreach from=$group.options key=optionKey item=option}<label for="olf-{$groupKey}-any" class="btn btn-primary btn-sm olf-chip olf-chip-{$groupKey}-{$optionKey}">{if $group.product}{$group.title|escape}: {/if}{$option.label|escape} <i class="fa fal fa-times"></i></label> {/foreach}{/foreach}
	</div>
	{else}
	<div class="col-xs-2 col-sm-1 form-group">
		<div class="floaticon">{if $combineGroupCount && !$combinableView}<a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/index.php?combinable=1" class="icon combine-view-link" title="{tr}Combinable Orders{/tr}: {$combineGroupCount}">{booticon iname="fa-code-merge"}<span class="badge">{$combineGroupCount}</span></a>{/if}<label for="oss-show" class="icon" title="{tr}Search{/tr}">{booticon iname="fa-search"}</label></div>
	</div>
	{/if}
</div>
{if $hasProductFilters}
<div class="row order-options">
	<div class="col-xs-12 form-group">
		{foreach from=$orderFilters.groups key=groupKey item=group}{if $group.product}
		<div class="btn-group">
			<button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown">{$group.title|escape} <span class="caret"></span></button>
			<ul class="dropdown-menu">{foreach from=$group.options key=optionKey item=option}<li><label for="olf-{$groupKey}-{$optionKey}" class="btn btn-link btn-sm btn-block"><span class="badge pull-right">{$option.count}</span> {$option.label|escape}</label></li>{/foreach}</ul>
		</div>
		{/if}{/foreach}
	</div>
</div>
{/if}
<div class="row order-search">
	<div class="col-xs-12 form-group">
		<div class="input-group input-group-sm">
			<div class="input-group-btn">
				<button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown">{foreach from=$searchScopes key=scopeKey item=scopeLabel}<span class="oss-label oss-label-{$scopeKey}">{$scopeLabel|escape}</span>{/foreach} <span class="caret"></span></button>
				<ul class="dropdown-menu">{foreach from=$searchScopes key=scopeKey item=scopeLabel}<li><label for="oss-{$scopeKey}" class="btn btn-link">{$scopeLabel|escape}</label></li>{/foreach}</ul>
			</div>
			<input type="text" class="form-control" name="search" value="{$smarty.session.search|default:$smarty.request.search}"/>
			<span class="input-group-btn"><input class="btn btn-default" type="submit" value="{tr}Search{/tr}" name="list_filter"/></span>
		</div>
	</div>
</div>
{/form}
{if $hasOrderFilters}
<style>
.order-filters .dropdown-menu .btn, .order-options .dropdown-menu .btn { text-align:left; }
form:has(#olf-show:not(:checked)) .order-options { display:none; }
.order-filters .ols-label { display:none; }
.order-filters:has(#olf-sort-oldest:checked) .ols-label-oldest, .order-filters:has(#olf-sort-deadline:checked) .ols-label-deadline, .order-filters:has(#olf-sort-price:checked) .ols-label-price { display:inline; }
.order-filters:has(#olf-sort-any:checked) label[for="olf-sort-any"], .order-filters:has(#olf-sort-oldest:checked) label[for="olf-sort-oldest"], .order-filters:has(#olf-sort-deadline:checked) label[for="olf-sort-deadline"], .order-filters:has(#olf-sort-price:checked) label[for="olf-sort-price"] { font-weight:bold; }
.order-filters .olf-chip, .order-filters:has(#olf-deadline:checked) .olf-deadline { display:none; }
.order-filters:has(#olf-deadline:checked) .olf-chip-deadline { display:inline-block; }
form:has(#olf-deadline:checked) ~ .order-list tr.order-entry:not(.has-deadline) { display:none; }
{foreach from=$orderFilters.groups key=groupKey item=group}{foreach from=$group.options key=optionKey item=option}
.order-filters:has(#olf-{$groupKey}-{$optionKey}:checked) .olf-chip-{$groupKey}-{$optionKey} { display:inline-block; }
form:has(#olf-{$groupKey}-{$optionKey}:checked) ~ .order-list tr.order-entry:not(.{$groupKey}-{$optionKey}) { display:none; }
{/foreach}{/foreach}
</style>
{/if}
{literal}<script>
/* Filter and sort state lives in the URL hash (#ship=…&price=…&deadline&opt12=345&sort=price) so the URL can be shared. CSS still does the filtering; the sort moves the rows already on the page and sends no request. */
(function() {
	var form = document.getElementById( 'order-list-form' );
	if( !form ) return;
	var radios = function() { return form.querySelectorAll( 'input[name^="olf_"]' ); };
	var sortGroups = null, sortTail = [], sortedBy = 'any';
	var sortCompare = {
		any: function( a, b ) { return a.index - b.index; },
		oldest: function( a, b ) { return b.index - a.index; },
		price: function( a, b ) { return b.price - a.price || a.index - b.index; },
		deadline: function( a, b ) { return a.deadline < b.deadline ? -1 : ( a.deadline > b.deadline ? 1 : a.index - b.index ); }
	};
	function applySort() {
		var picked = form.querySelector( 'input[name="olf_sort"]:checked' );
		var mode = picked && sortCompare[picked.value] ? picked.value : 'any';
		var toggle = form.querySelector( '.ols-toggle' );
		if( toggle ) {
			// A plain floaticon link by default; a small info button while a sort is active.
			[ 'btn', 'btn-info', 'btn-xs' ].forEach( function( name ) { toggle.classList.toggle( name, mode != 'any' ); } );
		}
		// The table follows this script, so the first pass waits for DOMContentLoaded.
		var table = document.querySelector( 'table.order-list' );
		if( document.readyState == 'loading' || !table || !table.tBodies.length || mode == sortedBy ) return;
		var body = table.tBodies[0];
		if( !sortGroups ) {
			// An order is its header row (data-order) plus the comment and line rows after it. The server order is the purchase date sort.
			sortGroups = [];
			Array.prototype.forEach.call( body.rows, function( row ) {
				if( row.hasAttribute( 'data-order' ) ) {
					// A dated deadline sorts first, then expedited orders with no date ('9'), then the rest ('z').
					sortGroups.push( { rows: [row], index: sortGroups.length, price: parseFloat( row.getAttribute( 'data-price' ) ) || 0, deadline: row.getAttribute( 'data-deadline' ) || ( row.classList.contains( 'has-deadline' ) ? '9' : 'z' ) } );
				} else if( sortGroups.length && row.classList.contains( 'order-entry' ) ) {
					sortGroups[sortGroups.length - 1].rows.push( row );
				} else {
					sortTail.push( row );
				}
			} );
		}
		var fragment = document.createDocumentFragment();
		sortGroups.slice().sort( sortCompare[mode] ).forEach( function( group ) {
			group.rows.forEach( function( row ) { fragment.appendChild( row ); } );
		} );
		sortTail.forEach( function( row ) { fragment.appendChild( row ); } );
		body.appendChild( fragment );
		sortedBy = mode;
	}
	function readHash() {
		var hash = {};
		location.hash.replace( /^#/, '' ).split( '&' ).forEach( function( part ) {
			if( part ) { var kv = part.split( '=' ); hash[decodeURIComponent( kv[0] )] = kv.length > 1 ? decodeURIComponent( kv[1] ) : ''; }
		} );
		radios().forEach( function( radio ) { radio.checked = radio.value == ( hash[radio.name.substr( 4 )] || 'any' ); } );
		var deadline = document.getElementById( 'olf-deadline' );
		if( deadline ) deadline.checked = ( 'deadline' in hash );
		var show = document.getElementById( 'olf-show' );
		if( show && Object.keys( hash ).some( function( key ) { return key.indexOf( 'opt' ) === 0; } ) ) show.checked = true;
		applySort();
	}
	function writeHash() {
		var parts = [];
		var deadline = document.getElementById( 'olf-deadline' );
		if( deadline && deadline.checked ) parts.push( 'deadline' );
		radios().forEach( function( radio ) { if( radio.checked && radio.value != 'any' ) parts.push( radio.name.substr( 4 ) + '=' + encodeURIComponent( radio.value ) ); } );
		history.replaceState( null, '', location.pathname + location.search + ( parts.length ? '#' + parts.join( '&' ) : '' ) );
	}
	readHash();
	document.addEventListener( 'DOMContentLoaded', applySort );
	window.addEventListener( 'hashchange', readHash );
	form.addEventListener( 'change', function( event ) {
		if( event.target.id == 'olf-deadline' ) {
			// The Deadline filter sorts soonest first unless another sort was picked; turning it off undoes that.
			var picked = form.querySelector( 'input[name="olf_sort"]:checked' );
			var pickedValue = picked ? picked.value : 'any';
			var next = event.target.checked ? ( pickedValue == 'any' ? 'deadline' : null ) : ( pickedValue == 'deadline' ? 'any' : null );
			var nextRadio = next && document.getElementById( 'olf-sort-' + next );
			if( nextRadio ) {
				nextRadio.checked = true;
				applySort();
			}
		}
		if( event.target.id == 'olf-deadline' || event.target.name && event.target.name.indexOf( 'olf_' ) === 0 ) writeHash();
		if( event.target.name == 'olf_sort' ) applySort();
	} );
	// Keep the filters across Show / Search, and leave empty fields out of the query string.
	form.addEventListener( 'submit', function() {
		form.action = location.pathname + location.hash;
		form.querySelectorAll( '[name]' ).forEach( function( field ) { if( field.value === '' ) field.disabled = true; } );
	} );
	window.addEventListener( 'pageshow', function() {
		form.querySelectorAll( '[name]' ).forEach( function( field ) { field.disabled = false; } );
		readHash();
	} );
})();
</script>{/literal}
{/if}


{if $combinableView}
<style>
.combine-view-head { display:flex; flex-wrap:wrap; align-items:baseline; justify-content:space-between; gap:4px 16px; margin:0 0 10px; }
.combine-view-head h2 { margin:0; }
.order-list tr.combine-group-head > td { background:#f5f5f5; border-top:2px solid #ccc; padding-top:10px; padding-bottom:10px; }
.order-list tr.combine-group-head:has(.combine-group-check:checked) > td { background:#d9edf7; border-top-color:#31708f; }
.order-list tr.combine-group-head label { margin:0; font-weight:normal; cursor:pointer; }
.order-list tr.combine-group-head .combine-group-check { margin:0 8px 0 0; vertical-align:-1px; }
.order-list .combine-role { margin-left:6px; }
.combine-bar { position:-webkit-sticky; position:sticky; bottom:0; z-index:2; display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:8px 16px; padding:10px 12px; background:#fff; border-top:2px solid #ccc; box-shadow:0 -4px 8px -6px rgba(0,0,0,.3); }
.combine-bar .checkbox-inline { padding-top:0; margin-right:auto; }
</style>
<div class="combine-view-head">
	<h2 class="h4">{tr}Combinable Orders{/tr} <small>{if $combineGroupCount == 1}{tr}1 address has more than one{/tr}{else}{$combineGroupCount} {tr}addresses have more than one{/tr}{/if} {$combineStatusName|escape} {tr}order{/tr}</small></h2>
	<a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/index.php" class="btn btn-default btn-sm">{tr}Show All Orders{/tr}</a>
</div>
{if !$listOrders}
<p class="alert alert-info">{tr}No{/tr} {$combineStatusName|escape} {tr}orders share a delivery address.{/tr} <a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/index.php">{tr}Show All Orders{/tr}</a></p>
{/if}
<form method="post" action="{$smarty.const.BITCOMMERCE_PKG_URL}admin/index.php?combinable=1" id="combine-groups-form">
<input type="hidden" name="tk" value="{$gBitUser->mTicket}">
{/if}
<style>
/* Rush callouts, from row classes only. Paid Expedited Processing = .has-expedite: red stripe and a label after the status.
   Overnight carrier service = a ship-<code> class naming an overnight, next day, or 1 day method: amber stripe and the code as a pill. */
.order-list { --ol-expedite:#d9534f; --ol-overnight:#f0ad4e; --ol-customer:#31708f; --ol-staff:#999; }
.order-list tr[data-order].has-expedite > td { background-color:rgba(217,83,79,.07); }
.order-list tr[data-order].has-expedite > td:first-child { box-shadow:inset 4px 0 0 var(--ol-expedite); }
.order-list tr[data-order].has-expedite .order-status-name::after { content:"{tr}Expedited{/tr}"; display:inline-block; margin-left:6px; padding:0 6px; border-radius:3px; background:var(--ol-expedite); color:#fff; font-weight:bold; }
.order-list tr[data-order]:is([class*="overnight"],[class*="next-day"],[class*="1-day"],[class*="1day"]) > td:first-child { box-shadow:inset 4px 0 0 var(--ol-overnight); }
.order-list tr[data-order].has-expedite:is([class*="overnight"],[class*="next-day"],[class*="1-day"],[class*="1day"]) > td:first-child { box-shadow:inset 4px 0 0 var(--ol-expedite), inset 8px 0 0 var(--ol-overnight); }
.order-list tr[data-order]:is([class*="overnight"],[class*="next-day"],[class*="1-day"],[class*="1day"]) .ship-code { display:inline-block; padding:0 6px; border-radius:3px; background:var(--ol-overnight); color:#fff; font-weight:bold; }
/* One order = its header row plus the comment and line rows after it (one tbody, so the sort script can move them).
   A heavy rule opens each order; the rows under it drop their border and indent, so a comment reads as part of the order above. */
.order-list > tbody > tr[data-order] > td { border-top:2px solid #bbb; padding-top:6px; }
.order-list > tbody > tr.order-entry:not([data-order]) > td { border-top:0; }
.order-list > tbody > tr.comments > td { padding:0 8px 6px 24px; font-size:90%; line-height:1.35; }
.order-list > tbody > tr.comments > td code.date { padding:0 3px; font-size:85%; }
.order-list > tbody > tr.order-entry:not([data-order]):not(.comments) > td { padding-top:2px; padding-bottom:4px; }
.order-list > tbody > tr.order-entry:not([data-order]):not(.comments) + tr.order-entry:not([data-order]):not(.comments) > td { border-top:1px dotted #e5e5e5; }
/* Most recent comment: written by the customer or by staff. */
.order-list tr.comments.note-customer > td { background-color:rgba(49,112,143,.09); box-shadow:inset 4px 0 0 var(--ol-customer); }
.order-list tr.comments.note-staff > td { color:#666; box-shadow:inset 4px 0 0 var(--ol-staff); }
.order-list tr.comments.note-customer > td::before, .order-list tr.comments.note-staff > td::before { display:inline-block; margin-right:6px; padding:0 6px; border-radius:3px; color:#fff; font-size:85%; font-weight:bold; }
.order-list tr.comments.note-customer > td::before { content:"{tr}Customer{/tr}"; background:var(--ol-customer); }
.order-list tr.comments.note-staff > td::before { content:attr(data-staff); background:var(--ol-staff); }
.order-list tr.comments.note-staff > td[data-staff=""]::before { content:"{tr}Staff{/tr}"; }
</style>
<table class="table data order-list" style="table-layout:fixed">
{assign var=grossTotal value=0}
{assign var=wholesaleProfitTotal value=0}
{assign var=distributorIncomeTotal value=0}
{assign var=cogsTotal value=0}
{assign var=storeCountryName value=$smarty.const.STORE_COUNTRY|zen_get_country_name}
{foreach from=$listOrders key=orderId item=order}
	{assign var=grossTotal value=$grossTotal+$order.order_total}
	{assign var=displayName value=$order|getDisplayNameFromHash}
	{if $combinableView && $order.combine_dest == $orderId}
	<tr class="combine-group-head" data-merges="{$order.combine_count-1}">
		<td colspan="8"><label><input type="checkbox" name="combine_dest[]" value="{$orderId}" class="combine-group-check"><strong>{$order.delivery_street_address|escape}</strong>{if $order.delivery_suburb}, {$order.delivery_suburb|escape}{/if}, {$order.delivery_city|escape}, {$order.delivery_state|escape} {$order.delivery_postcode|escape}{if $order.delivery_country != $storeCountryName} {$order.delivery_country|escape}{/if}</label>
		<span class="pull-right text-muted">{$order.combine_count} {tr}orders, merges into{/tr} {$orderId}</span></td>
	</tr>
	{/if}
	<tr class="order-entry {$order.filter_classes}" data-order="{$orderId}" data-price="{$order.order_total|escape}" data-deadline="{$order.deadline_date|escape}">
		<td colspan="6"><div class="pull-left">{if $order.orders_status_id == $smarty.const.DEFAULT_ORDERS_STATUS_ID}<a class="btn btn-default btn-xs" href="{$smarty.const.BITCOMMERCE_PKG_ADMIN_URL}orders.php?oID={$orderId}&action=process">{tr}Process{/tr}</a> {/if}<a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/orders.php?oID={$orderId}" class="contentlink"><strong>{$orderId}</strong> - {$displayName}</a><br><span class="small order-status-name">{$order.orders_status_name}</span>{if $combinableView}{if $order.combine_dest == $orderId}<span class="label label-primary combine-role">{tr}Keeps{/tr}</span>{else}<span class="label label-default combine-role">{tr}Merges In{/tr}</span>{/if}{/if}</div><div class="date pull-right text-right">{if $displayName != $order.delivery_name && $order.delivery_name != $order.billing_name}<em>{$order.delivery_name}</em>, {/if}{$order.delivery_city}, {$order.delivery_state}{if $order.delivery_country != $storeCountryName} {$order.delivery_country}{/if}{if $order.shipping_method_code}<br><span class="small ship-code">{$order.shipping_method_code}</span>{/if}</div></td>
		<td class="text-right"><div class="date"><span style="white-space:nowrap">{$order.purchase_time}</span>{if $order.deadline_date} <br><span class="badge alert-danger">{$order.deadline_date|cal_date_format:'%a %b %e, %Y'}</span>{/if}</div></td>
		<td class="text-right">{$gCommerceCurrencies->format($order.order_total, TRUE, $order.currency|default:DEFAULT_CURRENCY, $order.currency_value|default:1)}</td>
	</tr>
	{if $order.comments && $order.comments!='Credit Card processed'}
	<tr class="comments order-entry {$order.filter_classes}{if $order.comments_by} note-{$order.comments_by}{/if}">
		<td colspan="8"{if $order.comments_by == 'staff'} data-staff="{$order.comments_login|escape}"{/if}><code class="date inline-block mr-1">{$order.comments_time}</code> {if $order.comments_html}{$order.comments_html}{else}{$order.comments|escape}{/if}</td>
	</tr>
	{/if}
	{if $order.products}
	{foreach from=$order.products item=product key=ordersProductsId name="orderproducts"}
	{assign var=orderProduct value=CommerceProduct::getCommerceObject($product.products_id)}
		{if $orderProduct}
	<tr class="order-entry {$order.row_filter_classes} {$product.filter_classes}">
		<td colspan="6">
			<div class="row">
				<div class="col-xs-3 text-center">
					<img src="{CommerceProduct::getImageUrlFromHash($product)}" class="img-responsive"/><div class="small">{$product.products_id}</div>
				</div>
				<div class="col-xs-9">		
					#{$smarty.foreach.orderproducts.iteration} - <a href="{$orderProduct->getDisplayUrl()}">{$product.products_name}</a>
					<span class="small">{$orderProduct->getProductsModel()}</span>
					{if $product.attributes}
						<ul class="small">
							{foreach from=$product.attributes item=attrName key=optionId}
								<li>{$attrName}</li>
							{/foreach}
						</ul>
					{/if}
				</div>
			</div>
		</td>
		<td colspan="2" class="text-right no-wrap">
			{assign var=quantityTotal value=$quantityTotal+$product.products_quantity}
			{$product.products_quantity} x 
			{assign var=finalIncome value=$product.products_quantity*$product.final_price}
			{assign var=finalTotal value=$finalTotal+$finalIncome}
			${$product.final_price}{if $product.products_quantity>1} : ${$finalIncome} {/if}&nbsp; =<br>
			{math equation="n*(x-y)" assign=wholesaleProfit n=$product.products_quantity x=$product.final_price|default:0 y=$product.products_wholesale|default:0}
			{assign var=wholesaleProfitTotal value=$wholesaleProfitTotal+$wholesaleProfit}
			+ {$wholesaleProfit|number_format:2}<br>
			{if $gBitUser->hasPermission('p_admin')}
			{math equation="n*(x-y)" assign=distributorIncome n=$product.products_quantity x=$product.products_wholesale|default:0 y=$product.products_cogs|default:0}
			{assign var=distributorIncomeTotal value=$distributorIncomeTotal+$distributorIncome}
			+ [{$distributorIncome|number_format:2}]<br>
			{math equation="n*(x)" assign=cogs n=$product.products_quantity x=$product.products_cogs|default:0}
			{assign var=cogsTotal value=$cogsTotal+$cogs}
			+ ({$cogs|number_format:2})
			{/if}
		</td>
		{if $gBitUser->hasPermission('p_admin')}
			{math equation="round( s-x-y-z, 4)" assign=auditValue s=$finalIncome x=$wholesaleProfit|default:0 y=$distributorIncome z=$cogs}
			{if $auditValue != 0}
			<td class="error">
				Audit error {$auditValue}
			</td>
			{/if}
		{/if}
	</tr>
		{/if}
	{/foreach}
	{/if}
{/foreach}
<tr>
	<th class="item text-left"><a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/export_orders.php?{$smarty.server.QUERY_STRING}" class="btn btn-xs btn-default">{tr}Export{/tr}</a></th>
	{if $wholesaleProfitTotal}
	<th class="item text-right" colspan="2"></th>
	<th class="item text-right">{tr}Total{/tr}: {$quantityTotal}</th>
	<th class="item text-right">${$finalTotal|round:2}</th>
	<th class="item text-right">${$wholesaleProfitTotal|round:2}</th>
	<th class="item text-right">{if $gBitUser->hasPermission('p_admin')}${$distributorIncomeTotal|round:2}{/if}</th>
	<th class="item text-right">{if $gBitUser->hasPermission('p_admin')}${$cogsTotal|round:2}{/if}</th>
	{else}
	<th class="item text-right" colspan="7">{tr}Total{/tr}: ${$grossTotal|round:2}</th>
	{/if}
</tr>

</table>
{if $combinableView}
{if $listOrders}
<div class="combine-bar">
	<label class="checkbox-inline"><input type="checkbox" name="combine_notify" value="on" checked> {tr}Notify Customer{/tr}</label>
	<button type="button" class="btn btn-link btn-sm" id="combine-select-all" data-clear="{tr}Clear All Groups{/tr}">{tr}Select All Groups{/tr}</button>
	<button type="submit" name="combine_groups" value="1" class="btn btn-primary btn-sm" id="combine-submit" disabled>{tr}Combine Checked Groups{/tr} (<span id="combine-checked-count">0</span>)</button>
</div>
{/if}
</form>
{literal}<script>
(function() {
	var form = document.getElementById( 'combine-groups-form' );
	var submit = document.getElementById( 'combine-submit' );
	var selectAll = document.getElementById( 'combine-select-all' );
	if( !form || !submit || !selectAll ) return;
	var checks = form.querySelectorAll( '.combine-group-check' );
	selectAll.setAttribute( 'data-select', selectAll.textContent );
	function tally() {
		var groups = 0, merges = 0;
		checks.forEach( function( check ) {
			if( check.checked ) {
				groups++;
				merges += parseInt( check.closest( 'tr' ).getAttribute( 'data-merges' ), 10 ) || 0;
			}
		} );
		return { groups: groups, merges: merges };
	}
	function refresh() {
		var t = tally();
		document.getElementById( 'combine-checked-count' ).textContent = t.groups;
		submit.disabled = ( t.groups === 0 );
		selectAll.textContent = ( checks.length && t.groups === checks.length ) ? selectAll.getAttribute( 'data-clear' ) : selectAll.getAttribute( 'data-select' );
	}
	selectAll.addEventListener( 'click', function() {
		var check = ( tally().groups !== checks.length );
		checks.forEach( function( box ) { box.checked = check; } );
		refresh();
	} );
	form.addEventListener( 'change', refresh );
	form.addEventListener( 'submit', function( event ) {
		var t = tally();
		var message = 'Combine ' + t.groups + ( t.groups == 1 ? ' group' : ' groups' ) + '? ' + t.merges + ( t.merges == 1 ? ' order merges' : ' orders merge' ) + ' into the order its group keeps and ' + ( t.merges == 1 ? 'is' : 'are' ) + ' deleted. This cannot be undone.';
		if( !t.groups || !window.confirm( message ) ) {
			event.preventDefault();
			return;
		}
		// Disable after the browser has read the form, so the clicked button's name still posts.
		setTimeout( function() { submit.disabled = true; }, 0 );
	} );
	window.addEventListener( 'pageshow', refresh );
	refresh();
})();
</script>{/literal}
{/if}
