<?php /*
	Row-per-part list layout: rows are fixed-preference-width flex items that
	wrap into columns on wide screens (structurally the card grid, wider
	cards), shrink on narrow ones, and overflow to a horizontal scroll below
	the min-width floor. Each row: id+name, formatted descriptions, ALL
	images (laid out RIGHT-TO-LEFT so the first-listed primary openscad
	rendering always sits against the files box), and an ALWAYS-PRESENT
	files/links box so the image column lines up across rows even when a
	part has no files (headers only appear with content).
	Vars: $rows, $PU. Consumes TOGoS_TS1010_Parts::partRows output.
	Self-contained styles; removable as one unit.
	@see TOGoS_TS1010_PageAction_ShowPartsPage
*/ ?>
<style>
.part-list { display: flex; flex-wrap: wrap; gap: .7rem; overflow-x: auto; }
.prow { flex: 0 1 52rem; min-width: 38rem; display: flex; gap: 1rem; flex-wrap: wrap;
	border: 1px solid #e0e0e0; padding: .6rem .7rem; background: #fff; align-items: flex-start; }
.prow .part-row-main { flex: 1 1 18em; min-width: 15em; }
.prow .pid { font-family: ui-monospace, monospace; font-weight: 600; font-size: 1.05rem; color: #37474f; }
.prow .pname { color: #37474f; }
.prow .pdesc { margin-top: .3rem; max-width: 42ch; }
.prow .pdesc p { margin: .25rem 0; }
/* row-reverse: DOM order stays primary-first; visually the primary is the
   right-most image and extras grow leftward. margin-left:auto keeps them
   right-aligned when the row is tight enough that the cluster wraps to a
   line of its own below the description (flex-grow on .part-row-main means
   the auto margin only claims slack on wrapped lines). */
.prow .part-row-images { flex: 0 0 auto; display: flex; flex-direction: row-reverse;
	flex-wrap: wrap; gap: .4rem; max-width: 15em; align-content: flex-start; margin-left: auto; }
.prow .part-row-images a { line-height: 0; }
.prow .part-row-images img { max-height: 110px; max-width: 110px; object-fit: contain; border: 1px solid #ddd; background: #fff; }
.prow .part-row-files { flex: 0 0 11em; min-height: 4rem; font-size: .85rem;
	border-left: 1px solid #eee; padding-left: .8rem; overflow-wrap: break-word; }
.prow .part-row-files h3 { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: #999; margin: 0 0 .2rem; }
.prow .part-row-files ul { list-style: none; margin: 0 0 .5rem; padding: 0; }
.prow .part-row-files li { padding: .1rem 0; }
.prow .part-row-files a { word-break: break-all; }
</style>
<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
<div class="part-list">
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
	</div>
<?php endforeach; ?>
</div>
