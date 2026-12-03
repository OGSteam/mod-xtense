<?php

namespace Ogsteam\Ogspy\Model;

/** Test double for the OGSpy cleanup service used by Xtense handlers. */
class AstroObject_Model
{
    /** @var array<int, array{ids: int[], manageTransaction: bool, cleanupEmptyPositions: bool}> */
    public static array $calls = [];

    public function delete_objects(
        array $ids,
        bool $manageTransaction = true,
        bool $cleanupEmptyPositions = true
    ): void
    {
        self::$calls[] = [
            'ids' => $ids,
            'manageTransaction' => $manageTransaction,
            'cleanupEmptyPositions' => $cleanupEmptyPositions,
        ];
    }
}
