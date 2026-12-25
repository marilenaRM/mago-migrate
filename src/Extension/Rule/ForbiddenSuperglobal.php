<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use MagoMigrate\Extension\PhpInsightsExtension;

/**
 * The part of PHP Insights' ForbiddenGlobals that Mago's `no-global` leaves out: the superglobals.
 */
final class ForbiddenSuperglobal implements Rule
{
    /** PHP Insights' list, without the `$HTTP_*_VARS` PHP no longer has; `$_SESSION` is not in it. */
    private const array NAMES = ['$_ENV', '$_POST', '$_GET', '$_COOKIE', '$_SERVER', '$_FILES', '$_REQUEST'];

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(PhpInsightsExtension::CODES['ForbiddenGlobals'], 'PHP Insights ForbiddenGlobals', 'Reports the superglobals PHP Insights forbids.', Level::Error, true, [NodeKind::DirectVariable]);
    }

    public function lint(LintContext $context): void
    {
        $name = $context->file->getText($context->node);
        if (\in_array($name, self::NAMES, true)) {
            $context->report(Issue::new(\sprintf('The superglobal %s is forbidden: do not rely on the global scope.', $name), $context->node->span));
        }
    }
}
