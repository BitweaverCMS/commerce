{* Renders every active package template registered under $serviceName, e.g. commerce_order_status_form_tpl *}
{assign var=orderServiceTpls value=$gLibertySystem->getServiceValues($serviceName)}
{if $orderServiceTpls}
	{foreach from=$orderServiceTpls item=orderServiceTpl}
		{include file=$orderServiceTpl}
	{/foreach}
{/if}
