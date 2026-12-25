<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

/**
 * Makes one configuration of translations made one by one, for source tools where each rule has
 * files of its own and where two rules may ask Mago for opposite things.
 */
final class Combiner
{
    /**
     * @param list<Translation> $translations
     * @param list<FileScope>   $scopes       one per translation
     *
     * @return list<Translation>
     */
    public static function combine(array $translations, array $scopes): array
    {
        return self::settleConflicts(self::scope($translations, $scopes));
    }

    /**
     * A rule kept from some files: a lint rule can leave them out too, unless another source rule
     * needs the same lint rule there. The formatter has one setting for every file.
     *
     * @param list<Translation> $translations
     * @param list<FileScope>   $scopes
     *
     * @return list<Translation>
     */
    private static function scope(array $translations, array $scopes): array
    {
        $excludes = [];
        foreach ($translations as $index => $translation) {
            foreach (array_keys($translation->lintRules) as $rule) {
                $excludes[$rule][] = $scopes[$index]->excludes;
            }
        }

        $scoped = [];
        foreach ($translations as $index => $translation) {
            $scope = $scopes[$index];
            if (Status::Missing === $translation->status || $scope->isEverywhere()) {
                $scoped[] = $translation;

                continue;
            }

            $lintRules = $translation->lintRules;
            // An extension rule runs on every file.
            $exact = [] !== $lintRules && [] === $translation->extensionCodes && [] === $scope->only && !\in_array(null, $scope->globs, true);
            foreach (array_keys($lintRules) as $rule) {
                $exact = $exact && 1 === \count(array_unique($excludes[$rule], \SORT_REGULAR));
            }
            if ($exact) {
                foreach (array_keys($lintRules) as $rule) {
                    $lintRules[$rule]['exclude'] = array_values(array_filter($scope->globs, \is_string(...)));
                }
                $scoped[] = self::copy($translation, $translation->status, $lintRules, $translation->notes);

                continue;
            }

            $scoped[] = self::copy($translation, Status::Approximate, $lintRules, [
                ...$translation->notes,
                [] === $scope->excludes
                    ? \sprintf('The configuration runs it on %s only; Mago on every file.', self::code($scope->only))
                    : \sprintf('The configuration keeps it from %s; Mago checks these files too.', self::code($scope->excludes)),
            ]);
        }

        return $scoped;
    }

    /**
     * Two rules may want the same formatter setting set two ways: the first one has it.
     *
     * @param list<Translation> $translations
     *
     * @return list<Translation>
     */
    private static function settleConflicts(array $translations): array
    {
        $settings = [];
        $settled = [];
        foreach ($translations as $translation) {
            $notes = [];
            foreach ($translation->formatterSettings as $setting => $value) {
                $settings[$setting] ??= [$value, $translation->sourceRule];
                if ($value !== $settings[$setting][0]) {
                    $notes[] = \sprintf('%s sets `%s` the other way.', $settings[$setting][1], $setting);
                }
            }
            $settled[] = [] === $notes ? $translation : self::copy($translation, Status::Approximate, $translation->lintRules, [...$translation->notes, ...$notes]);
        }

        return $settled;
    }

    /**
     * @param array<string, array<string, bool|int|float|string|list<string>>> $lintRules
     * @param list<string>                                                     $notes
     */
    private static function copy(Translation $translation, Status $status, array $lintRules, array $notes): Translation
    {
        return new Translation($translation->sourceRule, $status, $lintRules, $translation->analyzerCodes, $translation->analyzerSettings, $notes, $translation->extensionCodes, $translation->formatterSettings);
    }

    /**
     * @param list<string> $patterns
     */
    private static function code(array $patterns): string
    {
        return '`'.implode('`, `', $patterns).'`';
    }
}
