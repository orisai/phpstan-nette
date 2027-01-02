<?php declare(strict_types = 1);

return [
	'includes' => [__DIR__ . '/../../../extension.neon'],
	'parameters' => [
		'orisai' => ['trace' => ['additionalTestPaths' => [__DIR__]]],
	],
];
