<?php
// "Nice" PartSet/PartCategory page: same building blocks as the part page,
// with the shared card grid for members in between.
// @see S46_C15004_PageAction_ShowGroupPage
$gid = $PU->shortUri($iri);
$PU->emitHtmlBoilerplate(trim($gid.(($heading && $heading !== $gid) ? ' · '.$heading : '')), $params);
$vars = get_defined_vars(); // page params for the fragments (they do not inherit scope)
$PU->renderInto('nice-head', $vars);
?>
<h2 class="section-h">Members</h2>
<?php
if( !empty($members) ) {
	$PU->renderInto('parts-grid', ['parts' => $members]);
} else {
	echo '<p class="muted">No members recorded.</p>';
}
$PU->renderInto('statements-table', $vars);
$PU->emitHtmlFooter();
