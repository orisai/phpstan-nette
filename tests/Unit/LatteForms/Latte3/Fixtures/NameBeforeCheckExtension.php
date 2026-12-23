<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Latte3\Fixtures;

use Latte\Extension;
use Nette\Bridges\FormsLatte\Nodes\FieldNNameNode;
use stdClass;

/** An application's extension opening n:name before n:ifset of the same element. */
final class NameBeforeCheckExtension extends Extension
{

	/**
	 * @return array<string, stdClass>
	 */
	public function getTags(): array
	{
		return [
			'n:name' => self::order([FieldNNameNode::class, 'create'], ['ifset']),
		];
	}

}
