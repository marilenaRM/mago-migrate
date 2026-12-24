<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\ReferenceRegistry;
use Mago\Sdk\Analyzer\SymbolReferences;

/**
 * What the hooks on calls find goes to the after-analysis hook through Mago's reference graph: they
 * may run in different workers. Mago wants an existing target but takes any source: the finding is
 * the source, and `stdClass` the target.
 */
final class Accesses
{
    public const string UNTYPED = 'untyped';
    public const string ANY_MEMBER = 'any';
    public const string TEMPLATE = 'template';
    public const string FORM = 'form';

    private const string CARRIER = 'stdClass';
    private const string PREFIX = 'mago-migrate-dead-code-';

    /**
     * @param string $subject a member's name for UNTYPED, a class for the others
     */
    public static function add(ReferenceRegistry $references, string $access, string $subject, ?MemberKind $kind, string $file, int $offset): void
    {
        // In hexadecimal: Mago lowercases the source.
        $references->add(self::PREFIX.bin2hex(json_encode([$access, $subject, $kind?->value, $file, $offset], \JSON_THROW_ON_ERROR)), self::CARRIER);
    }

    /**
     * @return list<array{string, string, MemberKind|null, string, int}> the access, its subject, the kind of member, the file and the offset
     */
    public static function all(SymbolReferences $references): array
    {
        $accesses = [];
        foreach ($references->getReferencesTo(self::CARRIER) as $reference) {
            $source = $reference->source->symbol;
            if (\is_string($source) && str_starts_with($source, self::PREFIX)) {
                /** @var array{string, string, string|null, string, int} $access */
                $access = json_decode((string) hex2bin(substr($source, \strlen(self::PREFIX))), true, flags: \JSON_THROW_ON_ERROR);
                $accesses[] = [$access[0], $access[1], null === $access[2] ? null : MemberKind::from($access[2]), $access[3], $access[4]];
            }
        }

        return $accesses;
    }
}
