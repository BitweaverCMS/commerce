{if $christmasMode && $christmasPhase == 'closed'}
{* Christmas Mode after the last order day (CommerceShoppingCart::getChristmasPhase): no choice and no deadline box, only the notice. *}
{fieldset legend="Christmas Delivery" class="xmas-closed"}
	<div class="xmas-dates hidden" data-arrival="{$christmasShipArrival}"></div>
	<p><strong>{tr}Christmas delivery deadlines have passed. Orders placed now will arrive after Christmas.{/tr}</strong></p>
	<p class="xmas-closed-arrival"></p>
{/fieldset}
<script>
/* Estimated arrival of the chosen shipping method: the quote radios on the shipping step, else the shipping already chosen. */
(function() {
	function showArrival() {
		var $quote = $('input[type=radio][name=shipping_quote]:checked, input[type=hidden][name=shipping_quote]').first(),
			src = $quote.length ? $quote : $('.xmas-closed .xmas-dates'),
			arrival = String( src.data( 'arrival' ) || '' ), p = arrival.split( '-' );
		$('.xmas-closed .xmas-closed-arrival').text( p.length == 3 ? '{tr}Estimated arrival with this shipping:{/tr} ' + new Date( p[0], p[1] - 1, p[2] ).toLocaleDateString( 'en-US', { weekday:'short', month:'short', day:'numeric' } ) : '' );
	}
	$( document ).on( 'change', 'input[name=shipping_quote]', showArrival );
	$( showArrival );
})();
</script>
{elseif $christmasMode}
{* Christmas Mode (CommerceShoppingCart::isChristmasMode): a required Rush / By Christmas / After choice in place of the Order Deadline box. *}
<style>
.xmas-choice { container-type:inline-size; }
.xmas-choice .xmas-card { display:grid; grid-template-columns:auto 1fr auto; align-items:center; gap:6px 12px; margin:0 0 8px; padding:10px 14px; border:2px solid #ddd; border-radius:6px; font-weight:normal; cursor:pointer; }
.xmas-choice .xmas-card > input[type=radio] { margin:0; }
.xmas-choice .xmas-card:hover { border-color:#bbb; }
.xmas-choice .xmas-card:has(> input:checked) { border-color:#2e7d32; background:rgba(46,125,50,.06); }
.xmas-choice .xmas-card:has(> input:focus-visible) { outline:2px solid #2e7d32; outline-offset:2px; }
.xmas-choice .xmas-card-rush:has(> input:checked) { border-color:#c62828; background:rgba(198,40,40,.05); }
.xmas-choice .xmas-body { min-width:0; }
.xmas-choice .xmas-title { display:block; font-size:16px; font-weight:bold; }
.xmas-choice .xmas-title .fa { margin-right:4px; }
.xmas-choice .xmas-desc { display:block; }
.xmas-choice .xmas-note { font-weight:bold; }
.xmas-choice .xmas-note:empty { display:none; }
.xmas-choice .xmas-price { padding:1px 7px; border-radius:3px; font-weight:bold; white-space:nowrap; }
.xmas-choice .xmas-free { background:#e8f5e9; color:#2e7d32; }
.xmas-choice .xmas-fee { background:#c62828; color:#fff; }
.xmas-choice .xmas-rush-date { display:block; width:170px; margin-top:6px; }
.xmas-choice .xmas-card:not(:has(> input:checked)) .xmas-rush-date { display:none; }
/* Rush cannot be met with the shipping chosen: no date box, the reason is shown instead. */
.xmas-choice .xmas-rush-off .xmas-rush-date { display:none; }
.xmas-choice .xmas-flash { animation:xmas-flash 1.6s ease-out; }
@keyframes xmas-flash { from { background:#fff3b0; } to { background:transparent; } }
@media (prefers-reduced-motion:reduce) { .xmas-choice .xmas-flash { animation:none; } }
/* Days the Rush date cannot be (before the earliest delivery for the shipping method, or after the rush cutoff). */
.datepicker table tr td.day.disabled, .datepicker table tr td.day.disabled:hover { color:#bbb; text-decoration:line-through; background:none; cursor:not-allowed; }
/* Narrow column (the confirmation sidebar): badge drops under the explanation, radio stays centered. */
@container (max-width:460px) {
	.xmas-choice .xmas-card { grid-template-columns:auto 1fr; }
	.xmas-choice .xmas-card > input[type=radio] { grid-row:span 2; }
	.xmas-choice .xmas-price { grid-column:2; justify-self:start; }
}
</style>
{fieldset legend="Christmas Delivery" class="xmas-choice"}
	<div class="xmas-dates hidden" data-arrival="{$christmasShipArrival}" data-rush-arrival="{$christmasShipRushArrival}" data-rush-before="{$christmasRushBefore}" data-deliver-by="{$christmasDeliverBy}"></div>
	<p>{tr}When do you need this order?{/tr}</p>
	{if $christmasRushNotExpeditable}<p class="text-muted">{tr}Rush is not available for some items in your cart.{/tr}</p>{/if}
	{if $christmasRushOpen}
	<label class="xmas-card xmas-card-rush">
		<input type="radio" name="christmas_delivery" autocomplete="off" value="rush" required{if $christmasDelivery == 'rush'} checked{/if}>
		<span class="xmas-body">
			<span class="xmas-title"><i class="fa fal fa-bolt"></i> {tr}Rush: Before{/tr} {$christmasRushBefore|cal_date_format:'%B %e'}</span>
			<span class="xmas-desc xmas-rush-note">{tr}Pick the date you need it by.{/tr}</span>
			<span class="xmas-rush-date">
				<span class="input-group input-group-sm date">
					<input type="text" class="form-control" name="christmas_rush_date" value="{$christmasRushDate|escape}" placeholder="{$christmasRushLast}" autocomplete="off"{if $christmasDelivery == 'rush'} required{/if}><span class="input-group-addon"><i class="glyphicon glyphicon-calendar"></i></span>
				</span>
			</span>
			<span class="xmas-desc xmas-note xmas-rush-error text-danger" aria-live="polite"></span>
		</span>
		{if $christmasFeeLabel}<span class="xmas-price xmas-fee">+{$christmasFeeLabel} {tr}Expedite Fee{/tr}</span>{else}<span class="xmas-price xmas-free">{tr}No extra charge{/tr}</span>{/if}
	</label>
	{/if}
	<label class="xmas-card">
		<input type="radio" name="christmas_delivery" autocomplete="off" value="before" required{if $christmasDelivery == 'before'} checked{/if}>
		<span class="xmas-body">
			<span class="xmas-title">🎄 {tr}By Christmas{/tr}</span>
			<span class="xmas-desc">{tr}Delivered by{/tr} {$christmasDeliverBy|cal_date_format:'%A, %B %e'}</span>
			<span class="xmas-desc xmas-note xmas-before-note text-danger"></span>
		</span>
		<span class="xmas-price xmas-free">{tr}No extra charge{/tr}</span>
	</label>
	<label class="xmas-card">
		<input type="radio" name="christmas_delivery" autocomplete="off" value="after" required{if $christmasDelivery == 'after'} checked{/if}>
		<span class="xmas-body">
			<span class="xmas-title"><i class="fa fal fa-calendar"></i> {tr}After Christmas{/tr}</span>
			<span class="xmas-desc">{tr}Order will arrive after December 25{/tr}</span>
		</span>
		<span class="xmas-price xmas-free">{tr}No extra charge{/tr}</span>
	</label>
	{formhelp note="Delivery dates are our best effort. Tell us about any hard deadline in the order comments."}
{/fieldset}
<script>
/* The Rush date box, and the arrival limits of the chosen shipping method: the quote radios on the shipping step, else the shipping already chosen. */
(function() {
	var $dates = $('.xmas-choice .xmas-dates'), lastRush = null, lastArrival = null,
		$picker = $('.xmas-choice .input-group.date'),
		$rushDate = $('.xmas-choice input[name=christmas_rush_date]'),
		$rushRadio = $('.xmas-choice input[name=christmas_delivery][value=rush]'),
		$rushError = $('.xmas-choice .xmas-rush-error'),
		rushBefore = String( $dates.data( 'rush-before' ) ),
		monthNames = [ 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' ],
		rushMin = '', rushMinMsg = '', rushOff = '',
		noShipping = false; /* shipping step with no method chosen yet: no date box, no calendar */
	function toYmd( date ) {
		return date.getFullYear() + '-' + ( '0' + ( date.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + date.getDate() ).slice( -2 );
	}
	/* short: TRUE = Wed, Dec 16; FALSE = Wednesday, December 16; 'day' = December 16 */
	function ymdText( ymd, short ) {
		var p = ymd.split( '-' );
		return new Date( p[0], p[1] - 1, p[2] ).toLocaleDateString( 'en-US', short === 'day' ? { month:'long', day:'numeric' } : ( short ? { weekday:'short', month:'short', day:'numeric' } : { weekday:'long', month:'long', day:'numeric' } ) );
	}
	/* What the customer typed, as Y-m-d. Takes 2026-12-18, 12/18, 12/18/2026, 12-18-26, Dec 18, December 18th 2026, 18 Dec, Fri Dec 18. Empty when it is not a date. */
	function parseRush( text ) {
		var t = $.trim( String( text ) ).toLowerCase().replace( /^(mon|tue|wed|thu|fri|sat|sun)[a-z]*[.,]? +/, '' ).replace( /(\d)(st|nd|rd|th)\b/g, '$1' ),
			p, y, m, d, swap, date;
		function monthNumber( name ) {
			for( var i = 0; name.length >= 3 && i < 12; i++ ) {
				if( monthNames[i].indexOf( name ) === 0 ) { return i + 1; }
			}
			return 0;
		}
		if( ( p = t.match( /^(\d\d\d\d)[-\/. ](\d\d?)[-\/. ](\d\d?)$/ ) ) ) {
			y = p[1]; m = +p[2]; d = +p[3];
		} else if( ( p = t.match( /^(\d\d?)[-\/. ](\d\d?)(?:[-\/. ](\d\d\d\d|\d\d))?$/ ) ) ) {
			m = +p[1]; d = +p[2]; y = p[3];
			if( m > 12 && d <= 12 ) { swap = m; m = d; d = swap; } /* day first: 18/12 */
		} else if( ( p = t.match( /^([a-z]+)\.? *(\d\d?)(?:,? +(\d\d\d\d|\d\d))?$/ ) ) ) {
			m = monthNumber( p[1] ); d = +p[2]; y = p[3];
		} else if( ( p = t.match( /^(\d\d?) *([a-z]+)\.?(?:,? +(\d\d\d\d|\d\d))?$/ ) ) ) {
			d = +p[1]; m = monthNumber( p[2] ); y = p[3];
		} else {
			return '';
		}
		y = y ? +y : +rushBefore.substr( 0, 4 ); /* no year typed: the year of this Christmas */
		if( y < 100 ) { y += 2000; }
		date = new Date( y, m - 1, d );
		return ( m && date.getFullYear() === y && date.getMonth() === m - 1 && date.getDate() === d ) ? toYmd( date ) : '';
	}
	/* The calendar is a convenience: the box works typed when the date picker script is missing. */
	function picker() {
		if( $.fn.datepicker ) { $picker.datepicker.apply( $picker, arguments ); }
	}
	picker( {
		format: {
			toDisplay: function( date ) { return date.toISOString().substr( 0, 10 ); },
			toValue: function( text ) {
				var p = parseRush( text ).split( '-' );
				return p.length == 3 ? new Date( Date.UTC( p[0], p[1] - 1, p[2] ) ) : undefined;
			}
		},
		forceParse: false, /* never erase what was typed: checkRush() says what is wrong with it */		clearBtn: true,
		todayHighlight: true,
		startDate: new Date(),
		endDate: "{$christmasRushLast}"
	} );
	/* Says under the Rush box what is wrong with the choice, and holds the form until it is fixed. Rewrites a readable date as Y-m-d; never erases one.
	   The date is required only while Rush is chosen, and is off (no box, no calendar) while Rush cannot be met with the shipping. */
	function checkRush() {
		var rush = $rushRadio.is( ':checked' ), raw = $.trim( $rushDate.val() || '' ), date, example, msg = '';
		if( !$rushRadio.length || !$rushDate.length ) { return; }
		$rushRadio[0].setCustomValidity( '' );
		$rushDate[0].setCustomValidity( '' );
		$rushDate.prop( 'required', rush && !rushOff && !noShipping ).prop( 'disabled', !!rushOff || noShipping );
		$rushRadio.closest( '.xmas-card' ).toggleClass( 'xmas-rush-off', !!rushOff || noShipping );
		if( rush && noShipping ) {
			/* The shipping radios are required already; this only says why there is no date box yet. */
			msg = '{tr}Choose a Shipping Method first.{/tr}';
		} else if( rush && rushOff ) {
			msg = rushOff;
			$rushRadio[0].setCustomValidity( msg );
		} else if( rush && raw ) {
			date = parseRush( raw );
			if( !date ) {
				example = "{$christmasRushLast}".split( '-' );
				msg = '{tr}Enter the date like{/tr} ' + (+example[1]) + '/' + (+example[2]) + ', {tr}or pick it from the calendar.{/tr}';
			} else {
				if( date !== raw ) { $rushDate.val( date ); }
				if( date < rushMin ) {
					msg = rushMinMsg;
				} else if( date >= rushBefore ) {
					msg = '{tr}Rush delivery needs the date you need it by, before{/tr} ' + ymdText( rushBefore, 'day' ) + '.';
				}
			}
			$rushDate[0].setCustomValidity( msg );
		}
		$rushError.text( msg );
	}
	function flash( $el ) {
		$el.removeClass( 'xmas-flash' );
		void $el[0].offsetWidth; /* restart the animation */
		$el.addClass( 'xmas-flash' );
	}
	function applyShipping() {
		var $radios = $('input[type=radio][name=shipping_quote]'),
			$quote = $('input[type=radio][name=shipping_quote]:checked, input[type=hidden][name=shipping_quote]').first(),
			src = $quote.length ? $quote : $dates,
			arrival = String( src.data( 'arrival' ) || '' ),
			rushArrival = String( src.data( 'rush-arrival' ) || '' ),
			deliverBy = String( $dates.data( 'deliver-by' ) ),
			chosen = !!( $quote.length || !$radios.length ),
			wasNoShipping = noShipping,
			rushNote = '{tr}Pick the date you need it by.{/tr}', beforeNote = '';
		if( $radios.length && !$quote.length ) {
			/* No method chosen yet: nothing earlier than the fastest method can deliver. */
			$radios.each( function() {
				var r = String( $(this).data( 'rush-arrival' ) || '' );
				if( r && ( !rushArrival || r < rushArrival ) ) { rushArrival = r; }
			} );
			rushNote = '{tr}Select shipping to see dates.{/tr}';
		} else if( rushArrival && rushArrival >= rushBefore ) {
			rushNote = '{tr}Not possible with this shipping.{/tr}';
		} else if( rushArrival ) {
			rushNote = '{tr}Earliest with this shipping:{/tr} ' + ymdText( rushArrival, true );
		}
		if( $quote.length || !$radios.length ) {
			if( arrival && arrival > deliverBy ) {
				beforeNote = '{tr}The selected shipping is estimated to arrive{/tr} ' + ymdText( arrival ) + '. {tr}Choose Rush or faster shipping.{/tr}';
			}
		}
		$('.xmas-choice .xmas-rush-note').text( rushNote );
		$('.xmas-choice .xmas-before-note').text( beforeNote );
		/* Limits checkRush() holds the typed date to. A date the new shipping cannot meet stays in the box with the reason under it. */
		rushMin = ( rushArrival && rushArrival < rushBefore ) ? rushArrival : toYmd( new Date() );
		if( !rushArrival ) {
			rushMinMsg = '{tr}Choose today or a later date.{/tr}';
		} else if( chosen ) {
			rushMinMsg = '{tr}The earliest Rush delivery with this shipping is{/tr} ' + ymdText( rushArrival, true ) + '. {tr}Choose that date or later, or faster shipping.{/tr}';
		} else {
			rushMinMsg = '{tr}The earliest Rush delivery is{/tr} ' + ymdText( rushArrival, true ) + '.';
		}
		rushOff = '';
		if( rushArrival && rushArrival >= rushBefore ) {
			rushOff = '{tr}Rush cannot arrive before{/tr} ' + ymdText( rushBefore, 'day' ) + ' ' + ( chosen ? '{tr}with this shipping. Choose faster shipping, or By Christmas.{/tr}' : '{tr}with any shipping method offered.{/tr}' );
		}
		picker( 'setStartDate', ( rushArrival && rushArrival < rushBefore ) ? rushArrival : ( rushArrival ? rushBefore : new Date() ) );
		noShipping = !chosen;
		checkRush();
		/* Method just chosen while Rush waited for it: open the calendar Rush was asking for. */
		if( wasNoShipping && !noShipping && $rushRadio.is( ':checked' ) && !rushOff && !$rushDate.val() ) {
			$rushDate.trigger( 'focus' );
		}
		/* Show the customer what moved when they change the shipping method. */
		if( lastRush !== null && lastRush !== rushArrival ) { flash( $('.xmas-choice .xmas-rush-note') ); }
		if( lastArrival !== null && lastArrival !== arrival && beforeNote ) { flash( $('.xmas-choice .xmas-before-note') ); }
		lastRush = rushArrival;
		lastArrival = arrival;
	}
	$rushDate.on( 'change blur', checkRush );
	$('.xmas-choice input[name=christmas_delivery]').on( 'change', function() {
		checkRush();
		/* Rush chosen before a shipping method: point at the message that replaces the date box. */
		if( this.value == 'rush' && noShipping ) { flash( $rushError ); }
	} );
	$( document ).on( 'change', 'input[name=shipping_quote]', applyShipping );
	$( applyShipping ); /* quotes may render after this block */
})();
</script>
{else}
{fieldset legend="Order Deadline"}
	<div class="input-group date" id="order-deadline">
		<input type="text" class="form-control" name="deadline_date" value="{$deadline|date_format:'Y-m-d'}"><span class="input-group-addon"><i class="glyphicon glyphicon-calendar"></i></span>
	</div>
	{formhelp note="If you have an urgent deadline to receive your order, enter it here like 2023-04-01. <br><strong>This is not a guarantee</strong>, but will let us know if it can be delivered in time."}
{/fieldset}
<script>
$('.input-group.date').datepicker({
    format: "yyyy-mm-dd",
    clearBtn: true,
    todayHighlight: true
});
</script>
{/if}
