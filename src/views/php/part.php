<?php
// "Nice" part page: title, then composed of shared fragments (params flow
// through from the PageAction; see emitView/viewBlob).
// @see S46_C15004_PageAction_ShowPartPage
?>
<?php
$pid = $PU->shortUri($iri);
$PU->emitHtmlBoilerplate(trim($pid.(($heading && $heading !== $pid) ? ' · '.$heading : '')), $params);
$vars = get_defined_vars(); // page params for the fragments (they do not inherit scope)
$PU->renderInto('nice-head', $vars);
if( !empty($memberOf) ): ?>
	<p>Member of:
		<?php $first = true; foreach( $memberOf as $group ): ?>
			<a href="<?= $PU->e($PU->url('/group', ['iri' => $group])) ?>"><?= $first ? '' : ', ' ?><?= $PU->e($PU->shortUri($group)) ?></a><?php
			$first = false;
		endforeach; ?>.</p>
<?php endif;
$PU->renderInto('statements-table', $vars);
$PU->emitHtmlFooter();
