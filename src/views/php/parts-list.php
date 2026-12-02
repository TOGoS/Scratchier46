<?php /*
	Row-per-part list layout: id+name, formatted descriptions, ALL images
	(mid, laid out RIGHT-TO-LEFT so the first-listed -- the primary openscad
	rendering -- always sits in the same spot against the files box), and a
	files/links box (right). Consumes TOGoS_TS1010_Parts::partRows output.
	Vars: $rows, $PU. Self-contained styles; removable as one unit.
	@see TOGoS_TS1010_PageAction_ShowPartsPage
*/ ?>
<style>
.prow { display: flex; gap: 1rem; flex-wrap: wrap; border-bottom: 1px solid #ddd;
	padding: .6rem .2rem; background: #fff; margin-bottom: .5rem; }
.prow .part-row-main { flex: 1 1 20em; min-width: 16em; }
.prow .pid { font-family: ui-monospace, monospace; font-weight: 600; font-size: 1.05rem; color: #37474f; }
.prow .pname { color: #37474f; }
.prow .pdesc { margin-top: .3rem; max-width: 60ch; }
.prow .pdesc p { margin: .25rem 0; }
/* row-reverse: DOM order stays primary-first; visually the primary is the
   right-most image and extras grow leftward. */
.prow .part-row-images { flex: 0 0 auto; display: flex; flex-direction: row-reverse;
	flex-wrap: wrap; gap: .4rem; max-width: 34em; align-content: flex-start; }
.prow .part-row-images a { line-height: 0; }
.prow .part-row-images img { max-height: 110px; max-width: 110px; object-fit: contain; border: 1px solid #ddd; background: #fff; }
.prow .part-row-files { flex: 0 0 12em; font-size: .85rem; border-left: 1px solid #eee; padding-left: .8rem; }
.prow .part-row-files h3 { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: #999; margin: 0 0 .2rem; }
.prow .part-row-files ul { list-style: none; margin: 0 0 .5rem; padding: 0; }
.prow .part-row-files li { padding: .1rem 0; }
.prow .part-row-files a { word-break: break-all; }
</style>
<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
<?php foreach( $rows as $row ): ?>
	<div class="prow">
		<div class="part-row-main">
			<span class="pid"><a href="<?= $PU->e($PU->url('/part', ['uri' => $row['uri']])) ?>">
				<?= $PU->e($PU->shortUri($row['uri'])) ?></a></span>
			<span class="pname"><?= $PU->e($row['name'] ?: '') ?></span>
			<div class="pdesc">
				<?php foreach( $row['texts'] as $t ): ?>
					<div class="desc"><?= $DF::toHtmlRef($t, $row['declaredType'], $row['uri']) ?></div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php if( $row['images'] ): ?>
			<div class="part-row-images">
				<?php foreach( $row['images'] as $img ): ?>
					<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
						<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if( $row['files'] || $row['links'] ): ?>
			<div class="part-row-files">
				<?php if( $row['files'] ): ?>
					<h3>Files</h3>
					<ul>
						<?php foreach( $row['files'] as $f ): ?>
							<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if( $row['links'] ): ?>
					<h3>References</h3>
					<ul>
						<?php foreach( $row['links'] as $f ): ?>
							<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
