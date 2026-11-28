<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

// Hooks told when their trace spends its budget (Composer::MAX_BODY_ENTRIES): from then on every call is opaque, and
// a domain answers what the trace holds as open for the reason, never as certain.
interface BudgetListener
{

	public function budgetSpent(string $reason): void;

}
