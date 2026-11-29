<?php
// Isolated "nice" part view. Styles are inlined so this file owns the whole look
// and can be deleted with its PageAction. @see S46_C15004_PageAction_ShowPartPage
?><style>
.part .pid { font-size: 1.5rem; margin: 0 0 .1rem; }
.part .heading { font-size: 1.05rem; color: #37474f; margin: 0 0 .5rem; }
.part .subtitle { color: #555; margin: .1rem 0 .6rem; }
.part .desc { max-width: 70ch; }
.thumbs { display: flex; flex-wrap: wrap; gap: .5rem; margin: .6rem 0; }
.thumbs a { line-height: 0; }
.thumbs img { max-height: 160px; max-width: 160px; object-fit: contain; border: 1px solid #ddd; background: #fff; }
.filelist { list-style: none; padding: 0; margin: .4rem 0; }
.filelist li { padding: .1rem 0; }
.section-h { font-size: 1rem; margin: 1rem 0 .2rem; color: #37474f; }
</style>

<?php
$pid = $PU->shortUri($iri);
$DF = 'S46_C15004_DescriptionFormatter';
$PU->emitHtmlBoilerplate(trim($pid.(($heading && $heading !== $pid) ? ' · '.$heading : '')), $params);
?>
<div class="part">
	<h1 class="pid"><?= $PU->e($pid) ?></h1>
	<p class="muted"><code><?= $PU->e($iri) ?></code>
		· <a href="<?= $PU->e($PU->subjectUrl($iri)) ?>">all statements (<?= $PU->e($count) ?>)</a></p>

	<?php if( $heading ): ?><div class="heading"><?= $DF::toHtml($heading, $declaredType) ?></div><?php endif; ?>
	<?php if( $summary ): ?><p class="subtitle"><?= $DF::toHtml($summary, $declaredType) ?></p><?php endif; ?>
	<?php foreach( $texts as $t ): ?><div class="desc"><?= $DF::toHtml($t, $declaredType) ?></div><?php endforeach; ?>

	<?php if( $images ): ?>
		<h2 class="section-h">Renderings</h2>
		<div class="thumbs">
			<?php foreach( $images as $img ): ?>
				<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
					<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if( $downloads ): ?>
		<h2 class="section-h">Files</h2>
		<ul class="filelist">
			<?php foreach( $downloads as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if( $links ): ?>
		<h2 class="section-h">References</h2>
		<ul class="filelist">
			<?php foreach( $links as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h2 class="section-h">All statements</h2>
	<?php if( empty($rows) ): ?>
		<p class="muted">Nothing recorded for this subject.</p>
	<?php else: ?>
		<table>
		<tr><th>Predicate</th><th>Object</th><th>Import</th><th>Location</th></tr>
		<?php foreach( $rows as $row ): ?>
			<tr>
				<td><a href="<?= $PU->e($PU->subjectUrl($row['predicate'])) ?>">
					<?= $PU->e($PU->shortUri($row['predicate'])) ?></a></td>
				<td><?= S46_C15004_Parts::objectHtml($PU, $row['object']) ?></td>
				<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
					<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
				<td><code><?= $PU->e($row['location']) ?></code></td>
			</tr>
		<?php endforeach; ?>
		</table>
	<?php endif; ?>
</div>

<?php $PU->emitHtmlFooter(); ?>
