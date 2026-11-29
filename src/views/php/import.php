<?php $PU->emitHtmlBoilerplate("Document Import", $params); ?>

<?php if( isset($error) ): ?>
	<p class="error"><?= $PU->e($error) ?></p>
<?php else: ?>
	<p>Source: <code><?= $PU->e($source) ?></code>
		· <span class="muted"><?= $PU->e($count) ?> statement(s)</span></p>

	<?php if( empty($bySubject) ): ?>
		<p class="muted">No statements from this source.</p>
	<?php else: ?>
		<?php foreach( $bySubject as $subject => $rows ): ?>
			<h2><a href="<?= $PU->e($PU->subjectUrl($subject)) ?>">
				<?= $PU->e($PU->shortUri($subject)) ?></a></h2>
			<table>
			<tr><th>Predicate</th><th>Object</th><th>Location</th></tr>
			<?php foreach( $rows as $row ): ?>
				<tr>
					<td><a href="<?= $PU->e($PU->subjectUrl($row['predicate'])) ?>">
						<?= $PU->e($PU->shortUri($row['predicate'])) ?></a></td>
					<td><?= $PU->refLink($row['object']) ?></td>
					<td><code><?= $PU->e($row['location']) ?></code></td>
				</tr>
			<?php endforeach; ?>
			</table>
		<?php endforeach; ?>
	<?php endif; ?>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
