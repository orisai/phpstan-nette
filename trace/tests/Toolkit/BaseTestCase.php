<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Toolkit;

use PHPUnit\Framework\TestCase;

abstract class BaseTestCase extends TestCase
{

	/** @var bool */
	protected $preserveGlobalState = false; // phpcs:ignore SlevomatCodingStandard.TypeHints.PropertyTypeHint.MissingNativeTypeHint

}
