{include file="bitpackage:bitcommerce/admin_header_inc.tpl"}

<div class="admin bitcommerce">
	<header class="page-header">
		<h1>{tr}Revenue{/tr}</h1>
	</header>
	<div class="body">

	<div class="revenue-matrix-controls">
		<div class="btn-group btn-group-sm" role="group" aria-label="{tr}Numbers shown{/tr}">
			<a class="btn btn-default{if !$revenueMatrix.projected} active{/if}" href="{$revenueMatrix.url_actual|escape}">{tr}Actual{/tr}</a>
			<a class="btn btn-default{if $revenueMatrix.projected} active{/if}" href="{$revenueMatrix.url_projected|escape}">{tr}Projected{/tr}</a>
		</div>
		{if $revenueMatrix.windows|@count > 1}
		<form method="get" action="{$smarty.const.BITCOMMERCE_PKG_URL}admin/revenue.php" class="revenue-window">
			{foreach from=$revenueMatrix.hidden_window key=name item=value}<input type="hidden" name="{$name}" value="{$value|escape}">{/foreach}
			<label for="growth_window">{tr}Growth window{/tr}</label>
			<select name="growth_window" id="growth_window" class="form-control input-sm" data-autosubmit="1">
				{foreach from=$revenueMatrix.windows key=w item=label}<option value="{$w}"{if $w == $revenueMatrix.window} selected="selected"{/if}>{$label|escape}</option>{/foreach}
			</select>
			<noscript><button type="submit" class="btn btn-default btn-sm">{tr}Apply{/tr}</button></noscript>
		</form>
		{/if}
	</div>

	<div class="table-responsive revenue-matrix" id="revenue-matrix">
	<table class="table revenue-matrix-table">
	<thead>
	<tr>
		<th></th>
	{foreach from=$revenueMatrix.cols item=col}
		<th class="text-center">{$col}</th>
	{/foreach}
	</tr>
	</thead>
	<tbody>
	{foreach from=$revenueMatrix.rows key=rowKey item=row}
	<tr class="revenue-row">
		<th>
			<span class="revenue-rowhead">{$row.label}
			{if $revenueMatrix.chart}<button type="button" class="btn btn-link btn-xs revenue-chart-btn" data-row="{$rowKey}" aria-expanded="{if $row.open}true{else}false{/if}" title="{tr}Chart{/tr} {$row.label}">{booticon iname="fa-chart-line" iexplain="Chart"}</button>{/if}
			</span>
			{if $row.next_growth}
			<form method="get" action="{$smarty.const.BITCOMMERCE_PKG_URL}admin/revenue.php" class="revenue-next-growth">
				{foreach from=$revenueMatrix.hidden_next key=name item=value}<input type="hidden" name="{$name}" value="{$value|escape}">{/foreach}
				<input type="hidden" name="projected" value="1">
				<label for="next_growth">{tr}growth{/tr}</label>
				<input type="number" step="1" name="next_growth" id="next_growth" value="{$row.next_growth.value}">%
				<button type="submit" class="btn btn-default btn-xs">{tr}Apply{/tr}</button>
				{if $row.next_growth.is_set}<a class="btn btn-link btn-xs" href="{$revenueMatrix.url_reset_growth|escape}">{tr}Reset{/tr}</a>{/if}
			</form>
			{/if}
		</th>
	{foreach from=$row.cells item=cell}
		{if $cell}
		<td class="revenue-cell {$cell.class}">
			{if $cell.partial}<span class="revenue-tag">{tr}partial{/tr}</span>{/if}
			<div class="revenue-rev"><span style="width:{$cell.rev_pct}%">{if $cell.stat_key}<a href="{$smarty.const.BITCOMMERCE_PKG_URL}admin/revenue.php?period={$revenueMatrix.period|escape:url}&amp;timeframe={$cell.stat_key|escape:url}">{$cell.rev_label}</a>{else}{$cell.rev_label}{/if}</span></div>
			<div class="revenue-ord"><span style="width:{$cell.ord_pct}%">&sum;{$cell.orders}</span></div>
			<div class="revenue-avg">x&#772; {$cell.avg_label}</div>
			{if $cell.yoy_label}<div class="revenue-yoy {$cell.yoy_class}">{$cell.yoy_label}</div>{/if}
			{if $cell.sofar_label}<div class="revenue-sofar">{$cell.sofar_label} {tr}so far{/tr}</div>{/if}
		</td>
		{else}
		<td></td>
		{/if}
	{/foreach}
	</tr>
	{if $revenueMatrix.chart}
	<tr class="revenue-chart" data-row="{$rowKey}"{if !$row.open} hidden{/if}>
		<th class="revenue-summary">
			{$row.summary.title}
			<span class="revenue-total">{$row.summary.total}</span>
			{if $row.summary.change}<strong>{$row.summary.change}</strong> {tr}vs{/tr} {$row.summary.prior_total}<br>{/if}
			{foreach from=$row.summary.lines item=line}{$line}<br>{/foreach}
		</th>
		<td colspan="{$revenueMatrix.colspan}"><div class="revenue-legend"></div><svg class="revenue-cum" role="img" aria-label="{tr}Cumulative revenue against the two years before{/tr}"></svg></td>
	</tr>
	{/if}
	{/foreach}
	</tbody>
	</table>
	</div>
	{if $revenueMatrix.chart_json}<script type="application/json" id="revenue-chart-data">{$revenueMatrix.chart_json nofilter}</script>{/if}

	<p class="help-block revenue-model">{tr}Each remaining period of this year is last year's same period multiplied by the growth over the most recent complete periods; orders get their own growth rate. Next year is this year (actual where complete, projected otherwise) multiplied by the next-year growth, which starts at this year's projected total against last year. The current period is incomplete, so it is left out of the growth rate and marked partial. The range uses year-to-date growth for its other end.{/tr}</p>

	</div><!-- end .body -->
</div><!-- end .bitcommerce -->
