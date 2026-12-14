<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures;

use Nette\Bridges\ApplicationLatte\Template;

/** Declares every key a template factory may write, untyped, and one it never writes. */
final class ParityEveryKeyTemplate extends Template
{

	/** @var mixed */
	public $user;

	/** @var mixed */
	public $baseUrl;

	/** @var mixed */
	public $basePath;

	/** @var mixed */
	public $flashes;

	/** @var mixed */
	public $control;

	/** @var mixed */
	public $presenter;

	/** @var mixed */
	public $other;

}
