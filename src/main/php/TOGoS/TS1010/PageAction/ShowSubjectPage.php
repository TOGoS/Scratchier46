<?php

/**
 * One subject: every statement about it from every import. For now we simply
 * slurp all rows with this subject, grouped by predicate (special-purpose
 * per-kind views come later).
 */
class TOGoS_TS1010_PageAction_ShowSubjectPage extends TOGoS_TS1010_PageAction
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
		$objectsByPredicate = TOGoS_TS1010_Parts::groupByPredicate($rows);
		return [
			'uri' => $uri,
			'byPredicate' => $byPredicate,
			'count' => count($rows),
			'isPart' => TOGoS_TS1010_Parts::isPart($objectsByPredicate),
			'isCollection' => TOGoS_TS1010_Parts::isCollection($objectsByPredicate),
		];
	}
}
