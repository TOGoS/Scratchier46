<?php
// Parts gallery/search page: chrome + search bar + group chips; the card grid
// is the shared parts-grid fragment. @see TOGoS_TS1010_PageAction_ShowPartsPage
$PU->emitHtmlBoilerplate("3D Parts", $viewVars);
?>
<style>
.searchbar { margin: .5rem 0; }
.searchbar input[type=text] { padding: .3rem .5rem; width: 22em; border: 1px solid #bbb; }
.searchbar button { padding: .3rem .8rem; }
.searchbar .clear { margin-left: .6rem; font-size: .85rem; }
.filterline { font-size: .85rem; }
.chips { margin: .4rem 0 1rem; }
.chips a { display: inline-block; border: 1px solid #ccc; background: #fff;
	padding: .15rem .5rem; margin: .15rem .2rem .15rem 0; font-size: .85rem; text-decoration: none; }
.chips .cid { font-family: ui-monospace, monospace; font-weight: 600; color: #37474f; }
</style>

<form class="searchbar" method="get" action="<?= $PU->e($PU->url('/parts')) ?>">
	<input type="text" name="anyText:containsWords"
		value="<?= $PU->e($searchWords) ?>"
		placeholder="search descriptions, keywords, comments...">
	<?php if( $filter->typeTerm() !== null ): ?>
		<input type="hidden" name="type" value="<?= $PU->e($filter->typeTerm()) ?>">
	<?php endif; ?>
	<button type="submit">Search</button>
	<?php if( $filter->isFiltered() ): ?>
		<a class="clear" href="<?= $PU->e($PU->url('/parts')) ?>">clear</a>
	<?php endif; ?>
</form>

<?php if( empty($parts) ): ?>
	<p class="muted">
		<?= $filter->isFiltered() ? 'No parts match the current filter.' : 'No 3D parts loaded.' ?>
		<?php if( $filter->isFiltered() ): ?>
			(<span class="filterline"><?= $PU->e($filter->describe()) ?></span>)
		<?php endif; ?>
	</p>
<?php else: ?>
	<p class="muted">
		<?= $PU->e(count($parts)) ?> part(s)
		<?php if( $filter->isFiltered() ): ?>
			matching <code><?= $PU->e($filter->describe()) ?></code>
		<?php endif; ?>.
	</p>
	<?php if( !empty($groups) ): ?>
		<h2 class="section-h">Sets &amp; categories</h2>
		<div class="chips">
			<?php foreach( $groups as $group ): ?>
				<a href="<?= $PU->e($PU->url('/group', ['uri' => $group['uri']])) ?>">
					<span class="cid"><?= $PU->e($PU->shortUri($group['uri'])) ?></span>
					<?= $PU->e($group['name'] ?: '') ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php $PU->emitView('parts-grid', ['parts' => $parts]); ?>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
