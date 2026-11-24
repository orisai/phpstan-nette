<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

// What the end-of-run judgement of a process did: the facts it judged from what their workers resolved, those it typed
// itself (a fact left to the end of the run, a file no worker analysed), the classes it reflected, and how often it had
// to reflect.
final class JudgementStatistics
{

	public int $resolved = 0;

	public int $typed = 0;

	public int $reflected = 0;

	public int $fellBack = 0;

}
