<?php

/**
 * Importer tests that touch the database (and, for the file path, a temp file).
 * These are the I/O cases; the pure grammar lives in TogetltsvParserTest.
 * The DB is in-memory (sqlite::memory:), so no files persist between runs.
 */
class S46_C15004_ImporterIOTest extends TOGoS_SimplerTest_TestCase
{
	private function importer() {
		return new S46_C15004_Importer(new S46_C15004_Registry('/tmp'));
	}

	private function memoryDb() {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		S46_C15004_Importer::ensureSchema($pdo);
		return $pdo;
	}

	private function sampleStream() {
		$fmt = S46_C15004_TogetltsvParser::FORMAT_IRI;
		return implode("\n", [
			"#format {$fmt}",
			'#alias togetl: tag:nuke24.net,2026-11:togetl:',
			'#alias general: tag:nuke24.net,2026-11:general:',
			'',
			'togetl:document-import:X - general:part1 general:name data:,Widget',
			'togetl:document-import:X L2C1 general:part1 general:tag data:,a',
		])."\n";
	}

	public function testImportBlob_insertsExpandedRows() {
		$pdo = $this->memoryDb();
		$result = $this->importer()->importBlob($pdo, new Nife_StringBlob($this->sampleStream()), 'mem');
		$this->assertEquals(2, $result['rows'], 'two data rows inserted');
		$this->assertEquals(0, $result['skipped'], 'no duplicates first time');

		$names = $pdo->query("SELECT object FROM statement WHERE predicate='tag:nuke24.net,2026-11:general:name'")->fetchAll(PDO::FETCH_COLUMN);
		$this->assertEquals(['data:,Widget'], $names, 'object stored expanded, literal verbatim');

		$preds = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(2, $preds, 'row count in table');
	}

	public function testImportBlob_isIdempotent() {
		$pdo = $this->memoryDb();
		$imp = $this->importer();
		$blob = new Nife_StringBlob($this->sampleStream());
		$first = $imp->importBlob($pdo, $blob, 'mem');
		$second = $imp->importBlob($pdo, $blob, 'mem');
		$this->assertEquals(2, $first['rows'], 'first import inserts all');
		$this->assertEquals(0, $second['rows'], 'second import inserts none');
		$this->assertEquals(2, $second['skipped'], 'second import skips all as duplicates');
		$total = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(2, $total, 'table still has two rows');
	}

	public function testImportBlob_rollsBackOnBadLine() {
		$pdo = $this->memoryDb();
		$bad = "#format ".S46_C15004_TogetltsvParser::FORMAT_IRI."\n"
			."good line\n"            // 3 columns -> invalid
			."imp L1 sub pred obj\n"; // valid
		$threw = false;
		try {
			$this->importer()->importBlob($pdo, new Nife_StringBlob($bad), 'mem');
		} catch( RuntimeException $e ) {
			$threw = true;
			$this->assertTrue(strpos($e->getMessage(), 'mem:') !== false || strpos($e->getMessage(), 'mem') !== false,
				'error message names the stream');
		}
		$this->assertTrue($threw, 'bad column count throws');
		$total = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(0, $total, 'transaction rolled back; nothing committed');
	}

	public function testImportFile_readsFromDisk() {
		$tmp = tempnam(sys_get_temp_dir(), 'togetltsv') ;
		$streamPath = $tmp;
		file_put_contents($streamPath, $this->sampleStream());
		$dbPath = $tmp.'.sqlite';
		try {
			$pdo = new PDO('sqlite:'.$dbPath);
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			S46_C15004_Importer::ensureSchema($pdo);
			$result = $this->importer()->importFile($pdo, $streamPath);
			$this->assertEquals(2, $result['rows'], 'file rows inserted');
		} finally {
			unset($pdo);
			@unlink($streamPath);
			@unlink($dbPath);
		}
	}

	public function testImportFile_missingFileThrows() {
		$this->expectException('RuntimeException');
		$this->importer()->importFile($this->memoryDb(), '/definitely/not/a/real/file.togetltsv');
	}
}
