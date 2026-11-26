<?php declare(strict_types = 1);

/**
 * Test: the pipe operator
 * @phpversion 8.5
 */

$latte = new Latte\Engine;
echo $latte->renderToString('{="abc" |> "strtoupper"}');
