<?php
// Isolated 3D-parts gallery. Styles inlined so it owns its look; delete with
// its PageAction. @see S46_C15004_PageAction_ShowPartsPage
?><style>
.gallery { display: flex; flex-wrap: wrap; gap: .8rem; }
.card { width: 170px; border: 1px solid #ddd; background: #fff; padding: .4rem; text-align: center; }
.card a.thumb { display: block; line-height: 0; height: 130px; }
.card img { max-height: 130px; max-width: 100%; object-fit: contain; }
.card .noimg { display: flex; align-items: center; justify-content: center; height: 130px; color: #bbb; background: #f5f5f5; }
.card .name { font-size: .8rem; line-height: 1.2; margin-top: .3rem;
	display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.card .id { font-family: ui-monospace, monospace; font-size: .95rem; font-weight: 600; color: #37474f; }
.card .id a { color: inherit; text-decoration: none; }
</style>

<?php $PU->emitHtmlBoilerplate("3D Parts", $params); ?>

<?php if( empty($parts) ): ?>
	<p class="muted">No 3D parts loaded.</p>
<?php else: ?>
	<p class="muted"><?= $PU->e(count($parts)) ?> part(s).</p>
	<div class="gallery">
		<?php foreach( $parts as $part ):
			$label = $part['name'] ?: $PU->shortUri($part['iri']); ?>
			<div class="card">
				<div class="id"><a href="<?= $PU->e($PU->url('/part', ['iri' => $part['iri']])) ?>">
					<?= $PU->e($PU->shortUri($part['iri'])) ?></a></div>
				<a class="thumb" href="<?= $PU->e($PU->url('/part', ['iri' => $part['iri']])) ?>">
					<?php if( $part['thumb'] ): ?>
						<img src="<?= $PU->e($part['thumb']) ?>" alt="" loading="lazy">
					<?php else: ?>
						<div class="noimg">no image</div>
					<?php endif; ?>
				</a>
				<div class="name"><a href="<?= $PU->e($PU->url('/part', ['iri' => $part['iri']])) ?>">
					<?= $PU->e($label) ?></a></div>
			</div>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
