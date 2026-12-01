<?php

/**
 * Central component factory and config loader.
 *
 * Lazily constructs and caches components (database, importer, router).
 * A component reached as $registry->foo is built by loadFoo() or by
 * instantiating TOGoS_TS1010_Foo, mirroring the Phrebar Registry.
 *
 * The database file path is configuration, not a component: supply it to the
 * constructor (init-environment.php derives it from the TOGETL_DB environment
 * variable) or per-instance via withDbPath(). Unspecified, it falls back to
 * config/www.json's db.path, then out/thedb.sqlite3 under the project root.
 */
class TOGoS_TS1010_Registry
{
	protected $projectRootDir;

	/** Explicit database path override (raw; null = resolve from config/default). */
	protected $dbPath;

	/** Lazily constructed, reusable components. */
	protected $cachedComponents = [];

	/**
	 * @param string     $projectRootDir absolute path to the project root.
	 * @param string|null $dbPath        database file path; an empty string
	 *                                   counts as unspecified.
	 */
	public function __construct( $projectRootDir, $dbPath = null ) {
		$this->projectRootDir = rtrim($projectRootDir, '/');
		$this->dbPath = ($dbPath === '' ? null : $dbPath);
	}

	/**
	 * @return static a Registry like this one but pointed at $dbPath. Cached
	 *   components are NOT carried over, so they are rebuilt against the new
	 *   path on next access; use this to retarget (e.g. -o on the CLI).
	 */
	public function withDbPath( $dbPath ) {
		return new self($this->projectRootDir, $dbPath);
	}

	/** Resolve a possibly-relative path against the project root. */
	public function rootPath( $path ) {
		if( $path === null || $path === '' ) return null;
		if( $path[0] === '/' ) return $path;
		return $this->projectRootDir.'/'.$path;
	}

	/**
	 * @return string absolute path to the database file, honoring the
	 *   constructor/withDbPath override first, then config, then the default.
	 */
	public function databasePath() {
		if( $this->dbPath !== null ) return $this->dbPath;
		$configured = $this->getConfig('www/db/path');
		if( $configured ) return $this->rootPath($configured);
		return $this->rootPath('out/thedb.sqlite3');
	}

	/** @return mixed config value at "<file>/<slash/separated/key>", or null. */
	public function getConfig( $name ) {
		$parts = explode('/', $name);
		$file = array_shift($parts);
		$path = $this->projectRootDir.'/config/'.$file.'.json';
		if( !file_exists($path) ) return null;
		$json = file_get_contents($path);
		$data = json_decode($json, true);
		if( !is_array($data) ) {
			throw new Exception("Failed to parse config from '$path'");
		}
		foreach( $parts as $p ) {
			if( is_array($data) && array_key_exists($p, $data) ) $data = $data[$p];
			else return null;
		}
		return $data;
	}

	/**
	 * Magic property access to lazily-built components.
	 * Not intended for arbitrary attributes; unknown names throw.
	 */
	public function __get( $attrName ) {
		if( isset($this->cachedComponents[$attrName]) ) {
			return $this->cachedComponents[$attrName];
		}
		$ucf = ucfirst($attrName);
		$loader = "load{$ucf}";
		if( method_exists($this, $loader) ) {
			return $this->cachedComponents[$attrName] = $this->$loader();
		}
		$className = "TOGoS_TS1010_{$ucf}";
		if( class_exists($className) ) {
			return $this->cachedComponents[$attrName] = new $className($this);
		}
		throw new Exception("No such component: TOGoS_TS1010_Registry#{$attrName}");
	}

	public function loadDatabase() { return new TOGoS_TS1010_Database($this->databasePath()); }
	public function loadImporter() { return new TOGoS_TS1010_TOGETLTSVImporter($this); }
	public function loadRouter()  { return new TOGoS_TS1010_Router($this); }

	/** Directory holding view templates (src/views/php). */
	public function getViewTemplateDirectory() {
		return $this->projectRootDir.'/src/views/php';
	}
}
