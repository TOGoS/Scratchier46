<?php /* Page <head> + opening chrome. Vars: $title, $PU */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $PU->e($title) ?> — CRAT-15004</title>
<link rel="stylesheet" href="<?= $PU->e($PU->url('/base.css')) ?>">
</head>
<body>
<header class="site">
	<strong>CRAT-15004</strong>
	<nav>
		<a href="<?= $PU->e($PU->url('/imports')) ?>">Imports</a>
	</nav>
</header>
<main>
<h1><?= $PU->e($title) ?></h1>
