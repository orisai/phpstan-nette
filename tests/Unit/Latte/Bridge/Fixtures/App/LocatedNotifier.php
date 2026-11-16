<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

final class LocatedNotifier
{

	private LocatedMailerReplica $mails;

	public function __construct(LocatedMailerReplica $mails)
	{
		$this->mails = $mails;
	}

	public function welcome(): string
	{
		return $this->mails->createMessage('located-welcome', ['name' => 'x']);
	}

}
