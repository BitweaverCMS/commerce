{strip}
{if $gBitUser->hasPermission( 'p_bitcommerce_product_search' )}
{bitmodule title=$moduleTitle|default:'Search Products' name="bc_search"}
	<form action="{$smarty.const.BITCOMMERCE_PKG_URL}index.php" method="get" role="search">
		<input type="hidden" name="main_page" value="search" />
		<div class="input-group">
			<input type="search" class="form-control" name="find" maxlength="160" value="{$searchFind|default:''|escape}" placeholder="{tr}Words In The Title{/tr}" aria-label="{tr}Words In The Title{/tr}" />
			<span class="input-group-btn">
				<button type="submit" class="btn btn-default">{tr}Search{/tr}</button>
			</span>
		</div>
	</form>
{/bitmodule}
{/if}
{/strip}
