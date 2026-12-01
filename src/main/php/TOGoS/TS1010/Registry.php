<?php

/**
 * Central component factory and config loader.
 *
 * Lazily constructs and caches components (database, importer, router).
 * A component reached as $registry->foo is built by loadFoo() or by
 * instantiating TOGoS_TS1010_Foo, mirroring the Phrebar Registry.
 */
class TOGoS_TS1010_Registry
{
	protected $projectRootDir;

	/** Lazily constructed, reusable components. */
	protected $cachedComponents = [];

	/** @param string $projectRootDir absolute path to the project root. */
	public function __construct( $projectRootDir ) {
		$this->projectRootDir = rtrim($projectRootDir, '/');
	}

	/** Resolve a possibly-relative path against the project root. */
	public function rootPath( $path ) {
		if( $path === null || $path === '' ) return null;
		if( $path[0] === '/' ) return $path;
		return $this->projectRootDir.'/'.$path;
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

	public function loadDatabase() { return new TOGoS_TS1010_Database($this); }
	public function loadImporter() { return new TOGoS_TS1010_TOGETLTSVImporter($this); }
	public function loadRouter()  { return new TOGoS_TS1010_Router($this); }

	/** Directory holding view templates (src/views/php). */
	public function getViewTemplateDirectory() {
		return $this->projectRootDir.'/src/views/php';
	}
}
