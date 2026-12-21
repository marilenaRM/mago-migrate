<?php

namespace App\Domain;

use App\Infra as Storage;
use App\Infra\DbError;

/**
 * @method Storage\Db connection()
 *
 * @template T
 */
final class Policy
{
    /**
     * @param T                     $subject
     * @param array<string, Storage\Db> $databases
     *
     * @return list<Storage\Db>
     *
     * @throws DbError
     */
    public function apply(mixed $subject, array $databases): array
    {
        try {
            /** @var Storage\Db $db */
            $db = $this->lookup();
        } catch (DbError $error) {
            return [];
        }

        return [$db];
    }

    private function lookup(): mixed
    {
        return null;
    }
}
