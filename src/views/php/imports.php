<?php $PU->emitHtmlBoilerplate("Document Imports", $viewVars); ?>

<?php if( empty($imports) ): ?>
	<p class="muted">No statements are loaded. Run
		<code>util/load-togetltsv fixtures/demo/*.togetltsv</code> to populate the database.</p>
<?php else: ?>
	<table>
	<tr><th>Import (source)</th><th>Statements</th></tr>
	<?php foreach( $imports as $row ): ?>
		<tr>
			<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
				<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
			<td><?= $PU->e($row['statement_count']) ?></td>
		</tr>
	<?php endforeach; ?>
	</table>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
