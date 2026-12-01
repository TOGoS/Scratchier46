<?php

/**
 * Robust, dependency-light error/exception logging.
 *
 * Loads BEFORE the application, so it must not require Nife or the project
 * classes; it defines a local Nife_Blob interface if absent so error output
 * can still be streamed as blobs. Mirrors PHPTemplateProject's approach.
 */

// PHP 8 deprecation notices (e.g. from dependencies) are neither fatal nor
// worth echoing into output; exclude them from reporting entirely.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

if( !class_exists('Nife_Blob', false) ) {
	interface Nife_Blob {
		public function getLength();
		public function writeTo($callback);
	}
}

class TOGoS_TS1010_Thneed {
	protected $items;
	public function __invoke($item) { $this->items[] = $item; }
	public function __toString() { return implode('', (array)$this->items); }
}

class TOGoS_TS1010_StreamWriter {
	protected $stream;
	public function __construct($stream) { $this->stream = $stream; }
	public function __invoke($item) { fwrite($this->stream, $item); }
}

class TOGoS_TS1010_ErrorTraceBlob implements Nife_Blob {
	protected $text;
	protected $backtrace;
	protected $cause;
	public function __construct( $text, ?array $backtrace = null, $cause = null ) {
		$this->text = $text;
		$this->backtrace = $backtrace ?: [];
		$this->cause = $cause;
	}
	public function getLength() { return null; }
	public function writeTo( $callback ) {
		$text = $this->text; $backtrace = $this->backtrace; $cause = $this->cause;
		while( true ) {
			call_user_func($callback, "{$text}\n");
			foreach( $backtrace as $item ) {
				$f = isset($item['file']) ? $item['file'] : '';
				$l = isset($item['line']) ? $item['line'] : '';
				$u = isset($item['function']) ? $item['function'] : '';
				call_user_func($callback, '  '.$f.($l ? ":{$l}" : '').($u ? " in {$u}" : '')."\n");
			}
			if( $cause === null ) return;
			call_user_func($callback, "Caused by...\n");
			$text = get_class($cause).': '.$cause->getMessage();
			$backtrace = array_merge(
				[['file'=>$cause->getFile(), 'line'=>$cause->getLine()]], $cause->getTrace());
			$cause = $cause->getPrevious();
		}
	}
	public function __toString() {
		$t = new TOGoS_TS1010_Thneed(); $this->writeTo($t); return (string)$t;
	}
	public static function forException( $ex ) {
		return new self(
			get_class($ex).': '.$ex->getMessage(),
			array_merge([['file'=>$ex->getFile(), 'line'=>$ex->getLine()]], $ex->getTrace()),
			$ex->getPrevious()
		);
	}
}

class TOGoS_TS1010_ErrorHandler {
	public $dumpStream;
	public $bypassOnShutdown = false;
	public $midRenderError = false;

	public function __construct( $dumpStream ) { $this->dumpStream = $dumpStream; }

	public static function create() {
		$stream = fopen(PHP_SAPI === 'cli' ? 'php://stderr' : 'php://output', 'wb');
		return new self($stream);
	}

	protected static function write( $thing, $stream ) {
		if( is_scalar($thing) ) fwrite($stream, $thing);
		else if( $thing instanceof Nife_Blob ) $thing->writeTo(new TOGoS_TS1010_StreamWriter($stream));
		else fwrite($stream, "<weird error value: ".gettype($thing).">");
	}

	public function sendErrorHeaders( $status ) {
		if( !headers_sent() ) {
			header("HTTP/1.0 $status");
			header("Status: $status");
			header('Content-Type: text/plain');
			ini_set('html_errors', false);
		}
	}

	public function onException( $ex ) {
		$this->noteIfMidRender();
		$this->sendErrorHeaders('500 Uncaught Exception');
		self::write(TOGoS_TS1010_ErrorTraceBlob::forException($ex), $this->dumpStream);
		$this->bypassOnShutdown = true;
		exit(1);
	}

	public function onPhpError( $errno, $errstr, $errfile = null, $errline = null ) {
		if( (error_reporting() & $errno) === 0 ) return;
		$this->noteIfMidRender();
		$this->sendErrorHeaders('500 PHP Error');
		self::write("Error code={$errno}: {$errstr} at {$errfile}:{$errline}\n", $this->dumpStream);
		$this->bypassOnShutdown = true;
		exit(1);
	}

	public function onShutdown() {
		if( $this->bypassOnShutdown ) return;
		$error = error_get_last();
		if( $error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) ) {
			$this->noteIfMidRender();
			$this->sendErrorHeaders('500 PHP Fatal Error');
			self::write(
				"Fatal error ({$error['type']}) {$error['message']} at {$error['file']}:{$error['line']}\n",
				$this->dumpStream
			);
			exit(1);
		}
	}

	/**
	 * A failure after output has started means the status line (200) is now a
	 * retroactive lie; the body ends with a trace but looks like a page.
	 * Remember that so emitAbortBanner() can make the truncation obvious.
	 */
	protected function noteIfMidRender() {
		if( headers_sent() ) $this->midRenderError = true;
	}

	/** Appended to whatever half-page escaped, so incompleteness is unmistakable. */
	public function emitAbortBanner() {
		if( !$this->midRenderError || PHP_SAPI === 'cli' ) return;
		echo '<div style="background:#b71c1c;color:#fff;padding:.7rem 1rem;'
			.'font-family:system-ui,sans-serif;font-weight:bold;margin:1rem 0">'
			.'&#9888; PAGE ABORTED &mdash; everything above this is from a response '
			.'that crashed mid-render (the 200 status was accurate when sent, not now). '
			.'Error details: in the output above, or server logs.</div>';
	}

	public function register() {
		set_error_handler([$this, 'onPhpError'], E_ALL);
		set_exception_handler([$this, 'onException']);
		register_shutdown_function([$this, 'onShutdown']);
		// Master Qwen's suggested mid-render error obviousifier
		//(second shutdown fn: runs even after the others exit() mid-shutdown)
		register_shutdown_function([$this, 'emitAbortBanner']);
	}
}

global $TOGoS_TS1010_ErrorHandler;
$TOGoS_TS1010_ErrorHandler = TOGoS_TS1010_ErrorHandler::create();
$TOGoS_TS1010_ErrorHandler->register();
