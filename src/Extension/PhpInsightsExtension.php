<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Extension;
use MagoMigrate\Extension\Rule\ForbiddenDeclaration;
use MagoMigrate\Extension\Rule\ForbiddenSuperglobal;
use MagoMigrate\PhpInsights\Insight;

/**
 * PHP Insights' own checks that Mago has no rule for: declarations and superglobals it forbids.
 */
final class PhpInsightsExtension
{
    public const string IDENTIFIER = 'mago-migrate/phpinsights';

    /** The extension host's environment variable holding, as JSON, the checks to run and their options. */
    public const string RULES_VARIABLE = 'MAGO_MIGRATE_PHPINSIGHTS_RULES';

    /** PHP Insights' class => the code its extension rule reports. */
    public const array CODES = [
        'ForbiddenDefineFunctions' => 'phpinsights-function',
        'ForbiddenFinalClasses' => 'phpinsights-final-class',
        'ForbiddenGlobals' => 'phpinsights-superglobal',
        'ForbiddenNormalClasses' => 'phpinsights-normal-class',
        'ForbiddenPrivateMethods' => 'phpinsights-private-method',
        'ForbiddenSetterSniff' => 'phpinsights-setter',
        'ForbiddenTraits' => 'phpinsights-trait',
    ];

    /**
     * @param list<Insight> $insights
     *
     * @return string|null the value of {@see self::RULES_VARIABLE}, or null when none of the checks runs
     */
    public static function environment(array $insights): ?string
    {
        $rules = [];
        foreach ($insights as $insight) {
            if (isset(self::CODES[$insight->name])) {
                $rules[$insight->name] = (object) array_intersect_key($insight->options, ['allowedMethodRegex' => true]);
            }
        }

        return [] === $rules ? null : json_encode($rules, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function fromEnvironment(string $value): Extension
    {
        /** @var array<string, array{allowedMethodRegex?: list<string>}> $rules */
        $rules = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $linterRules = [];
        foreach ($rules as $name => $options) {
            $linterRules[] = 'ForbiddenGlobals' === $name ? new ForbiddenSuperglobal() : new ForbiddenDeclaration($name, $options['allowedMethodRegex'] ?? []);
        }

        return new Extension(self::IDENTIFIER, 'PHP Insights checks for Mago', '0.1.0', linterRules: $linterRules);
    }
}
