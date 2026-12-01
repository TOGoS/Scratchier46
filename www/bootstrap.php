<?php

/**
 * Document root bootstrap. Builds a Nife request from the environment, asks
 * the Router for a Nife response, and outputs it. Used by `php -S -t www`
 * (with this file as the router script) and by Apache via .htaccess rewrite.
 */

error_reporting(E_ALL);
ini_set('display_errors', 'on');

require_once __DIR__.'/../init-error-handling.php';
$registry = require __DIR__.'/../init-environment.php';

$request = TOGoS_TS1010_Request::fromGlobals();

$response = $registry->router->handleRequest($request);

// null means "let the web server serve a real file out of www/" (php -S).
if( $response === null ) return false;

Nife_Util::outputResponse($response);
