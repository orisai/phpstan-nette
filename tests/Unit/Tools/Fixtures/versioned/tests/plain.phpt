<?php declare(strict_types = 1);

/**
 * @phpversion < 8.5
 */

$latte = new Latte\Engine;
echo $latte->renderToString('{=1}');
