<?php

declare(strict_types=1);

namespace App\Insights;

use NunoMaduro\PhpInsights\Domain\Insights\Insight;

final class NoInsight extends Insight
{
    public function hasIssue(): bool
    {
        return false;
    }

    public function getTitle(): string
    {
        return 'Nothing';
    }
}
