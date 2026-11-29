<?php
// Parts gallery page: chrome + group chips; the card grid itself is the shared
// parts-grid fragment. @see S46_C15004_PageAction_ShowPartsPage
?><style>
.chips { margin: .4rem 0 1rem; }
.chips a { display: inline-block; border: 1px solid #ccc; background: #fff;
	padding: .15rem .5rem; margin: .15rem .2rem .15rem 0; font-size: .85rem; text-decoration: none; }
.chips .cid { font-family: ui-monospace, monospace; font-weight: 600; color: #37474f; }
</style>

<?php $PU->emitHtmlBoilerplate("3D Parts", $params); ?>

<?php if( empty($parts) ): ?>
	<p class="muted">No 3D parts loaded.</p>
<?php else: ?>
	<p class="muted"><?= $PU->e(count($parts)) ?> part(s).</p>
	<?php if( !empty($groups) ): ?>
		<h2 class="section-h">Sets &amp; categories</h2>
		<div class="chips">
			<?php foreach( $groups as $group ): ?>
				<a href="<?= $PU->e($PU->url('/group', ['iri' => $group['iri']])) ?>">
					<span class="cid"><?= $PU->e($PU->shortUri($group['iri'])) ?></span>
					<?= $PU->e($group['name'] ?: '') ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php $PU->renderInto('parts-grid', ['parts' => $parts]); ?>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
