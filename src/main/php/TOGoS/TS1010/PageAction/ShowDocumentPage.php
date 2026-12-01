<?php

/**
 * One document import: all statements that came from that source, grouped by
 * subject. The import also describes itself (its subject is the same URI), so
 * its metadata (source document, format, counts) shows up in the same listing.
 */
class TOGoS_TS1010_PageAction_ShowDocumentPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'import'; }

	protected function getTemplateParameters() {
		$source = $this->requireParam('source');
		$rows = $this->database->fetchAll(
			'SELECT location, subject, predicate, object FROM statement'
			.' WHERE source = ? ORDER BY subject, predicate, object, location',
			[$source]
		);
		$bySubject = [];
		foreach( $rows as $row ) $bySubject[$row['subject']][] = $row;
		return [
			'source' => $source,
			'bySubject' => $bySubject,
			'count' => count($rows),
		];
	}
}
