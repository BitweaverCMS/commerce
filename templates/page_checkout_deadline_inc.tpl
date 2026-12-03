{if $christmasMode}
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
.xmas-choice .xmas-price { padding:1px 7px; border-radius:3px; font-weight:bold; white-space:nowrap; }
.xmas-choice .xmas-free { background:#e8f5e9; color:#2e7d32; }
.xmas-choice .xmas-fee { background:#c62828; color:#fff; }
.xmas-choice .xmas-rush-date { display:block; width:170px; margin-top:6px; }
.xmas-choice .xmas-card:not(:has(> input:checked)) .xmas-rush-date { display:none; }
/* Narrow column (the confirmation sidebar): badge drops under the explanation, radio stays centered. */
@container (max-width:460px) {
	.xmas-choice .xmas-card { grid-template-columns:auto 1fr; }
	.xmas-choice .xmas-card > input[type=radio] { grid-row:span 2; }
	.xmas-choice .xmas-price { grid-column:2; justify-self:start; }
}
</style>
{fieldset legend="Christmas Delivery" class="xmas-choice"}
	<p>{tr}When do you need this order?{/tr}</p>
	{if $christmasRushOpen}
	<label class="xmas-card xmas-card-rush">
		<input type="radio" name="christmas_delivery" autocomplete="off" value="rush" required{if $christmasDelivery == 'rush'} checked{/if}>
		<span class="xmas-body">
			<span class="xmas-title"><i class="fa fal fa-bolt"></i> {tr}Rush: Before{/tr} {$christmasRushBefore|cal_date_format:'%B %e'}</span>
			<span class="xmas-desc">{tr}Pick the date you need it by.{/tr}</span>
			<span class="xmas-rush-date">
				<span class="input-group input-group-sm date">
					<input type="text" class="form-control" name="christmas_rush_date" value="{$christmasRushDate|escape}" placeholder="{$christmasRushLast}" autocomplete="off"{if $christmasDelivery == 'rush'} required{/if}><span class="input-group-addon"><i class="glyphicon glyphicon-calendar"></i></span>
				</span>
			</span>
		</span>
		{if $christmasFeeLabel}<span class="xmas-price xmas-fee">+{$christmasFeeLabel} {tr}Expedite Fee{/tr}</span>{else}<span class="xmas-price xmas-free">{tr}No extra charge{/tr}</span>{/if}
	</label>
	{/if}
	<label class="xmas-card">
		<input type="radio" name="christmas_delivery" autocomplete="off" value="before" required{if $christmasDelivery == 'before'} checked{/if}>
		<span class="xmas-body">
			<span class="xmas-title">🎄 {tr}By Christmas{/tr}</span>
			<span class="xmas-desc">{tr}Delivered by{/tr} {$christmasDeliverBy|cal_date_format:'%A, %B %e'}</span>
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
$('.xmas-choice .input-group.date').datepicker({
    format: "yyyy-mm-dd",
    clearBtn: true,
    todayHighlight: true,
    startDate: new Date(),
    endDate: "{$christmasRushLast}"
});
/* The rush date is required only while Rush is chosen. */
$('.xmas-choice input[name=christmas_delivery]').on( 'change', function() {
	$('.xmas-choice input[name=christmas_rush_date]').prop( 'required', this.value == 'rush' );
} ).filter( ':checked' ).trigger( 'change' );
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
