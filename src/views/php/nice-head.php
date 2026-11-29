<?php /*
	"Nice view" header block for a subject: muted IRI line (plus a link to the
	full statement list, given $count), summary, formatted description texts,
	inline renderings, file downloads, and reference links.
	Vars: $iri, $count, $summary, $texts, $images, $downloads, $links,
	$declaredType, $PU. Self-contained styles; removable as one unit.
*/ ?>
<style>
.nice-head .subtitle { color: #555; margin: .1rem 0 .6rem; }
.nice-head .thumbs { display: flex; flex-wrap: wrap; gap: .5rem; margin: .6rem 0; }
.nice-head .thumbs a { line-height: 0; }
.nice-head .thumbs img { max-height: 160px; max-width: 160px; object-fit: contain; border: 1px solid #ddd; background: #fff; }
.nice-head .filelist { list-style: none; padding: 0; margin: .4rem 0; }
.nice-head .filelist li { padding: .1rem 0; }
</style>
<div class="nice-head">
	<p class="muted"><code><?= $PU->e($iri) ?></code>
		· <a href="<?= $PU->e($PU->subjectUrl($iri)) ?>">all statements (<?= $PU->e($count) ?>)</a></p>

	<?php $DF = 'S46_C15004_DescriptionFormatter'; ?>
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
</div>
