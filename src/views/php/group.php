<?php
// "Nice" PartSet/PartCategory page: same building blocks as the part page,
// with the shared card grid for members in between.
// @see TOGoS_TS1010_PageAction_ShowGroupPage
$gid = $PU->shortUri($uri);
$PU->emitHtmlBoilerplate(trim($gid.(($heading && $heading !== $gid) ? ' · '.$heading : '')), $viewVars);
$vars = get_defined_vars(); // page params for the fragments (they do not inherit scope)
$PU->emitView('nice-head', $vars);
?>
<h2 class="section-h">Members</h2>
<?php
if( !empty($members) ) {
	$PU->emitView('parts-grid', ['parts' => $members]);
} else {
	echo '<p class="muted">No members recorded.</p>';
}
$PU->emitView('statements-table', $vars);
$PU->emitHtmlFooter();
