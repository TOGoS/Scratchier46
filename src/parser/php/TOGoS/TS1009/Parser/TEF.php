<?php

/**
 * TEF (TOGoS's Entry Format) v0.3.0 parser -> the common array-node model.
 *
 * A Document whose children are TEFEntry nodes: {type, id?, scope,
 * children}. An implicit leading entry (scope 'fileHeader') covers content
 * before the first '=' line. Each entry's children are, in source order,
 * TEFHeader/Comment/TEFDirective nodes (header block) and at most one
 * trailing TEFContent node (the verbatim content region).
 *
 * Grammar notes (spec: https://github.com/TOGoS/TEF README):
 *  - a blank line ends the header block; content runs to the next
 *    LF+'=' (that LF is boundary, NOT content) or EOF (a final LF at EOF
 *    IS content);
 *  - '==' at line start escapes '='; in header position the line becomes
 *    a header whose key starts with '='; in content the line is literal;
 *  - header continuation lines (leading whitespace) append
 *    "\n" + (line minus its first whitespace char) to the last value
 *    (spec-exact); emission prefixes them with a canonical TAB;
 *  - comment lines: '#', '# '+ws, '#!'; other '#x' lines are sharp-format
 *    directives (name + value) per S0036's LLChunks convention;
 *  - 'key:value' with no space is accepted URI-ishly (music.txt) but
 *    warns so sources can be normalized (S0036 convention); a line with
 *    no usable colon at all warns and starts the content early.
 * Deviations: CRLF is normalized (LineSplitter drops CR before LF; the
 * spec treats such a CR as value content) -- canonical output is LF.
 */
class TOGoS_TS1009_Parser_TEF
{
	/** @var array completed entries */
	private $entries = [];
	/** @var array|null entry under construction */
	private $cur = null;
	/** @var string 'headers'|'content' */
	private $region = 'headers';
	/** @var array raw (unescaped) content lines of the current region */
	private $contentLines = [];
	/** @var array|null sourceLocation of the first content line */
	private $contentStart = null;
	/** @var array|null sourceLocation of the last content line */
	private $contentEnd = null;
	/** @var bool content region was entered without consuming a blank line (demotion) */
	private $impliedBlank = false;
	/** @var bool the content region was entered via its blank terminator line */
	private $blankTerm = false;
	/** @var array|null sourceLocation of that blank terminator line */
	private $blankLoc = null;
	/** @var bool whether the source ended with a newline */
	private $eofNewline = true;
	/** @var string label stamped into every sourceLocation */
	private $sourceRef = '';

	public static function parse( $text, $sourceRef ) {
		return self::parseBlob( new Nife_StringBlob( $text ), $sourceRef );
	}

	public static function parseBlob( Nife_Blob $source, $sourceRef ) {
		$p = new self();
		$p->sourceRef = $sourceRef;
		$p->eofNewline = substr( (string)$source, -1 ) === "\n" || (string)$source === '';
		$splitter = new TOGoS_TS1009_Common_LineSplitter( $sourceRef, function ( $token ) use ( $p ) {
			if( $token === null ) { $p->finish(); return; }
			$p->line( $token['text'], $token['sourceLocation'] );
		} );
		$source->writeTo( $splitter );
		$splitter( null );
		$children = $p->entries;
		$first = $children === [] ? null : $children[0]['sourceLocation'];
		$last = $children === [] ? null : $children[count( $children ) - 1]['sourceLocation'];
		return [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::DOCUMENT,
			'children' => $children,
			'sourceLocation' => $first === null ? TOGoS_TS1009_Common_SourceLocation::create( $sourceRef, 0, 0, 0, 0, 0, 0 )
				: TOGoS_TS1009_Common_SourceLocation::create( $sourceRef,
					$first['startByte'], $first['startLine'], $first['startCol'],
					$last['endByte'], $last['endLine'], $last['endCol'] ),
		];
	}

	private function __construct() {}

	// --- state machine ---

	private function line( $text, array $loc ) {
		if( $this->region === 'content' ) {
			if( $this->isEntryStart( $text ) ) {
				$this->closeContent( false );
				$this->closeEntry();
				$this->openEntry( $text, $loc );
				return;
			}
			if( $this->contentStart === null ) $this->contentStart = $loc;
			$this->ensureCur( $loc ); // content-only fileHeader entry
			if( $text === '' ) { $this->contentLines[] = ''; $this->contentEnd = $loc; $this->remember( $loc ); return; }
			$this->contentLines[] = $this->unescape( $text );
			$this->contentEnd = $loc;
			$this->remember( $loc );
			return;
		}
		// header block
		if( $this->isEntryStart( $text ) ) {
			$this->closeEntry();
			$this->openEntry( $text, $loc );
			return;
		}
		if( $text === '' ) {
			$this->region = 'content';
			$this->blankTerm = true;
			$this->blankLoc = $loc; // the flip blank: span anchor for 'empty' nodes (L2)
			return;
		}
		if( substr( $text, 0, 1 ) === '#' ) {
			$this->headerLineNode( $this->commentOrDirective( $text, $loc ) );
			return;
		}
		if( substr( $text, 0, 1 ) === ' ' || substr( $text, 0, 1 ) === "\t" ) {
			$this->continuation( $text, $loc );
			return;
		}
		$this->header( $text, $loc );
	}

	private function isEntryStart( $text ) {
		return substr( $text, 0, 1 ) === '=' && substr( $text, 0, 2 ) !== '==';
	}

	private function unescape( $text ) {
		return substr( $text, 0, 2 ) === '==' ? substr( $text, 1 ) : $text;
	}

	private function openEntry( $text, array $loc ) {
		if( !preg_match( '/^=([^\s]*)(?:[ \t]+(.*))?$/', $text, $m ) ) { // unreachable; defensive
			$this->warn( 'malformed entry line: '.$text, $loc );
			$this->openImplicit( $loc );
			return;
		}
		$this->cur = [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::TEF_ENTRY,
			'type' => $m[1], 'children' => [], 'scope' => 'item',
			'startByte' => $loc['startByte'], 'startLine' => $loc['startLine'], 'startCol' => $loc['startCol'],
			'endByte' => $loc['endByte'], 'endLine' => $loc['endLine'], 'endCol' => $loc['endCol'],
		];
		if( isset( $m[2] ) ) $this->cur['id'] = $m[2];
		$this->region = 'headers';
		$this->resetContent();
	}

	private function openImplicit( array $loc ) {
		$this->cur = [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::TEF_ENTRY,
			'children' => [], 'scope' => 'fileHeader',
			'startByte' => $loc['startByte'], 'startLine' => $loc['startLine'], 'startCol' => $loc['startCol'],
			'endByte' => $loc['endByte'], 'endLine' => $loc['endLine'], 'endCol' => $loc['endCol'],
		];
		// region deliberately NOT reset: ensureCur fires mid-stream from the
		// content branch too (file starting with blank lines), and clobbering
		// region='headers' there replayed content as headers (corpus caught)
	}

	private function ensureCur( array $loc ) {
		if( $this->cur === null ) $this->openImplicit( $loc );
	}

	private function header( $text, array $loc ) {
		$line = $this->unescape( $text ); // '==key: v' -> header key '=key'
		// delimiter = first ':' followed by one space/tab (or EOL); colons
		// NOT followed by whitespace belong to the key (tef:content-type)
		$len = strlen( $line );
		for( $i = 0; $i < $len; $i++ ) {
			if( $line[$i] !== ':' ) continue;
			$after = $i + 1;
			if( $after === $len || $line[$after] === ' ' || $line[$after] === "\t" ) {
				if( $i === 0 ) continue; // leading colon is not a key
				$value = $after === $len ? '' : substr( $line, $after + 1 ); // strip exactly one ws
				$this->addHeader( substr( $line, 0, $i ), $value, $loc );
				return;
			}
		}
		// no 'colon+space' anywhere: music.txt-style compact header?
		$colon = strpos( $line, ':' );
		if( $colon !== false && $colon > 0 ) {
			$key = substr( $line, 0, $colon );
			if( strpos( $key, ' ' ) === false && strpos( $key, "\t" ) === false ) {
				$this->warn( 'compact header line (no space after colon): '.$line, $loc );
				$this->addHeader( $key, substr( $line, $colon + 1 ), $loc );
				return;
			}
		}
		// unusable header line: recovery per S0036 doctrine -- warn, and
		// treat this line and the rest as content (spec says content must
		// follow a blank line, so this input is malformed anyway). The
		// blank line stays IMPLIED so emission does not invent one and
		// the warning reproduces stably on reparse.
		$this->warn( "header line has no 'key: value' colon; treating as content: ".$line, $loc );
		$this->region = 'content';
		$this->impliedBlank = true;
		$this->contentStart = $loc;
		$this->contentLines[] = $line;
		$this->contentEnd = $loc;
	}

	private function addHeader( $key, $value, array $loc ) {
		$this->ensureCur( $loc );
		$this->cur['children'][] = [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::TEF_HEADER,
			'key' => $key, 'value' => $value,
			'sourceLocation' => $loc,
		];
		$this->remember( $loc );
	}

	private function continuation( $text, array $loc ) {
		$n = $this->cur === null ? 0 : count( $this->cur['children'] );
		if( $n > 0 ) {
			$i = $n - 1;
			if( ( $this->cur['children'][$i]['classRef'] ?? '' ) === TOGoS_TS1009_Common_Nodetypes::TEF_HEADER ) {
				// spec v0.3.0 exact: newline + all-but-first whitespace char
				$this->cur['children'][$i]['value'] .= "\n".substr( $text, 1 );
				$s = &$this->cur['children'][$i]['sourceLocation'];
				$s['endByte'] = $loc['endByte']; $s['endLine'] = $loc['endLine']; $s['endCol'] = $loc['endCol'];
				unset( $s );
				$this->remember( $loc );
				return;
			}
		}
		// Orphan continuation (pickle round 8 M1): warnings are invisible in
		// text emitters, so the line must ALSO survive as content -- same
		// demotion as a colonless header line, or we'd silently eat bytes.
		$this->warn( 'indented continuation line with no preceding header: '.$text, $loc );
		$this->region = 'content';
		$this->impliedBlank = true;
		$this->contentStart = $loc;
		$this->contentLines[] = $text;
		$this->contentEnd = $loc;
		$this->remember( $loc );
	}

	private function commentOrDirective( $text, array $loc ) {
		$second = strlen( $text ) > 1 ? substr( $text, 1, 1 ) : '';
		if( $text === '#' || $second === ' ' || $second === "\t" || $second === '!' ) {
			return [
				'classRef' => TOGoS_TS1009_Common_Nodetypes::COMMENT,
				'text' => substr( $text, 1 ), 'sourceLocation' => $loc,
			];
		}
		if( !preg_match( '/^#([^\s]+)(?:[ \t]+(.*))?$/', $text, $m ) ) { // unreachable
			return [ 'classRef' => TOGoS_TS1009_Common_Nodetypes::COMMENT, 'text' => substr( $text, 1 ) ];
		}
		return [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::TEF_DIRECTIVE,
			'name' => $m[1], 'value' => isset( $m[2] ) ? rtrim( $m[2] ) : '',
			'sourceLocation' => $loc,
		];
	}

	private function headerLineNode( array $node ) {
		$this->ensureCur( $node['sourceLocation'] );
		$this->cur['children'][] = $node;
		$this->remember( $node['sourceLocation'] );
	}

	private function warn( $message, array $loc ) {
		$this->ensureCur( $loc );
		$this->cur['children'][] = [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::WARNING,
			'message' => $message, 'sourceLocation' => $loc,
		];
		$this->remember( $loc );
	}

	private function remember( array $loc ) {
		if( $this->cur === null ) return; // empty document
		$this->cur['endByte'] = $loc['endByte'];
		$this->cur['endLine'] = $loc['endLine'];
		$this->cur['endCol'] = $loc['endCol'];
	}

	private function closeContent( $atEof ) {
		$hasLines = $this->contentLines !== [];
		if( $this->cur === null || ( !$hasLines && !$this->blankTerm && !$this->impliedBlank ) ) {
			$this->resetContent();
			return;
		}
		// 'empty' marks the case where the blank terminator line's own LF
		// doubles as the next entry's boundary LF: the emitter must not add
		// a second one (byte-fidelity on "header\n\n=next" files)
		$text = $hasLines
			? implode( "\n", $this->contentLines ) . ( $atEof && $this->eofNewline ? "\n" : '' )
			: '';
		$end = $this->contentEnd;
		$endByte = $end === null ? $this->cur['endByte'] + 1
			: ( $hasLines && $atEof && $this->eofNewline ? $end['endByte'] + 1 : $end['endByte'] );
		$this->cur['children'][] = [
			'classRef' => TOGoS_TS1009_Common_Nodetypes::TEF_CONTENT,
			'text' => $text,
			'boundary' => $this->impliedBlank ? 'implied' : 'blank-line',
			'empty' => !$hasLines,
			'sourceLocation' => $end === null && $this->blankLoc !== null ? TOGoS_TS1009_Common_SourceLocation::create(
					$this->sourceRef, $this->blankLoc['startByte'], $this->blankLoc['startLine'], $this->blankLoc['startCol'],
					$this->blankLoc['endByte'] + 1, $this->blankLoc['endLine'], $this->blankLoc['endCol'] + 1 )
				: ( $end === null ? TOGoS_TS1009_Common_SourceLocation::create(
					$this->sourceRef, $this->cur['endByte'], $this->cur['endLine'], $this->cur['endCol'],
					$this->cur['endByte'] + 1, $this->cur['endLine'], $this->cur['endCol'] )
				: TOGoS_TS1009_Common_SourceLocation::create(
					$end['source'], $this->contentStart['startByte'], $this->contentStart['startLine'], $this->contentStart['startCol'],
					$endByte, $end['endLine'], $end['endCol'] ) ),
		];
		if( $end !== null ) {
			$this->cur['endByte'] = $endByte;
			$this->cur['endLine'] = $end['endLine'];
			$this->cur['endCol'] = $end['endCol'];
		} elseif( $this->blankLoc !== null ) {
			$this->cur['endByte'] = $this->blankLoc['endByte'] + 1;
			$this->cur['endLine'] = $this->blankLoc['endLine'];
			$this->cur['endCol'] = $this->blankLoc['endCol'] + 1;
		} else {
			$this->cur['endByte']++; // the terminator blank's LF
		}
		$this->resetContent();
	}

	private function resetContent() {
		$this->contentLines = [];
		$this->contentStart = null;
		$this->contentEnd = null;
		$this->impliedBlank = false;
		$this->blankTerm = false;
		$this->blankLoc = null;
	}

	private function closeEntry() {
		if( $this->cur === null ) return;
		$entry = array_merge( [
			'classRef' => $this->cur['classRef'],
		], $this->cur, [
			'sourceLocation' => TOGoS_TS1009_Common_SourceLocation::create(
				$this->sourceRef,
				$this->cur['startByte'], $this->cur['startLine'], $this->cur['startCol'],
				$this->cur['endByte'], $this->cur['endLine'], $this->cur['endCol'] ),
		] );
		// canonical key order: classRef, type?, id?, scope, children, sourceLocation
		$ordered = [ 'classRef' => $entry['classRef'] ];
		foreach( [ 'type', 'id', 'scope' ] as $k ) if( isset( $entry[$k] ) ) $ordered[$k] = $entry[$k];
		$ordered['children'] = $entry['children'];
		$ordered['sourceLocation'] = $entry['sourceLocation'];
		$this->entries[] = $ordered;
		$this->cur = null;
	}

	private function finish() {
		if( $this->cur !== null ) {
			if( $this->region === 'content' ) $this->closeContent( true );
			$this->closeEntry();
		}
		// an implicit file-header entry with nothing in it is not an entry
		if( isset( $this->entries[0] ) && $this->entries[0]['scope'] === 'fileHeader' && $this->entries[0]['children'] === [] ) {
			array_shift( $this->entries );
		}
	}
}
