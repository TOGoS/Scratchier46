<?php
// "Nice" part page: title, then composed of shared fragments (params flow
// through from the PageAction; see emitView/viewBlob). Membership and
// see-also lines live in nice-head so group pages get them too.
// @see S46_C15004_PageAction_ShowPartPage
?>
<?php
$pid = $PU->shortUri($iri);
$PU->emitHtmlBoilerplate(trim($pid.(($heading && $heading !== $pid) ? ' · '.$heading : '')), $params);
$vars = get_defined_vars(); // page params for the fragments (they do not inherit scope)
$PU->emitView('nice-head', $vars);
$PU->emitView('statements-table', $vars);
$PU->emitHtmlFooter();
