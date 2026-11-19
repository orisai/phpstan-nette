<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

final class ScopeTypingRows
{

	public function first(): ?ScopeTypingRow
	{
		return null;
	}

	/**
	 * @return mixed
	 */
	public function any()
	{
		return new ScopeTypingRow();
	}

}
