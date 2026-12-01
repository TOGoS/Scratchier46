<?php

/**
 * Central component factory and config loader.
 *
 * Lazily constructs and caches components (database, importer, router).
 * A component reached as $registry->foo is built by loadFoo() or by
 * instantiating TOGoS_TS1010_Foo, mirroring the Phrebar Registry.
 *
 * Construction settings arrive as a config array (currently: dbPath);
 * withX() mutators are sugar for withConfig() over that array, which
 * rebuilds the Registry with an EMPTY component cache so components are
 * reconstructed against the updated settings. Not to be confused with
 * getConfig(), which reads the separate config/*.json documents.
 */
class TOGoS_TS1010_Registry
{
	protected $projectRootDir;

	/** Construction settings; see withConfig(). */
	protected $config;

	/** Lazily constructed, reusable components. */
	protected $cachedComponents = [];

	/**
	 * @param string $projectRootDir absolute path to the project root.
	 * @param array  $config         construction settings (e.g. ['dbPath' => ...]).
	 */
	public function __construct( $projectRootDir, array $config = [] ) {
		$this->projectRootDir = rtrim($projectRootDir, '/');
		$this->config = $config;
	}

	/**
	 * @return static a Registry over the same root with $overrides merged
	 *   over the current config (override values win). Cached components
	 *   are not carried over, so they rebuild against the new settings.
	 */
	public function withConfig( array $overrides ) {
		return new self($this->projectRootDir, $overrides + $this->config);
	}

	/** @return static this Registry's config, but pointing at $dbPath. */
	public function withDbPath( $dbPath ) {
		return $this->withConfig(['dbPath' => $dbPath]);
	}

	/** Resolve a possibly-relative path against the project root. */
	public function rootPath( $path ) {
		if( $path === null || $path === '' ) return null;
		if( $path[0] === '/' ) return $path;
		return $this->projectRootDir.'/'.$path;
	}

	/**
	 * @return string absolute path to the database file, honoring the
	 *   dbPath config (constructor or withDbPath) first, then config/www.json,
	 *   then the default out/thedb.sqlite3.
	 */
	public function databasePath() {
		$dbPath = $this->config['dbPath'] ?? null;
		if( $dbPath !== null && $dbPath !== '' ) return $dbPath;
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
