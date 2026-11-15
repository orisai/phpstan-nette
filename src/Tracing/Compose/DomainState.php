<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

// What a domain knows on one path; joining two paths keeps what both have and lowers what only one has,
// recording the reason a path lacks it.
interface DomainState
{

	public function joinedWith(self $other, string $reason): self;

}
