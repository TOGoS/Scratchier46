<?php

/**
 * One subject: every statement about it from every import. For now we simply
 * slurp all rows with this subject, grouped by predicate (special-purpose
 * per-kind views come later).
 */
class S46_C15004_PageAction_ShowSubjectPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'subject'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$byPredicate = [];
		foreach( $rows as $row ) $byPredicate[$row['predicate']][] = $row;
		$objectsByPredicate = S46_C15004_Parts::groupByPredicate($rows);
		return [
			'uri' => $uri,
			'byPredicate' => $byPredicate,
			'count' => count($rows),
			'isPart' => S46_C15004_Parts::isPart($objectsByPredicate),
			'isCollection' => S46_C15004_Parts::isCollection($objectsByPredicate),
		];
	}
}
