<?php

if (!defined('IN_SPYOGAME')) {
    die('Hacking Attempt!');
}

class SystemHandler extends AbstractHandler
{
    public function handle(array $data): void
    {
        if (!$this->requireGrant($this->getRequiredGrant())) {
            return;
        }

        $galaxy = filter_var($data['galaxy'], FILTER_SANITIZE_NUMBER_INT);
        $system = filter_var($data['system'], FILTER_SANITIZE_NUMBER_INT);
        if ((int)$galaxy <= 0 || (int)$system <= 0) {
            throw new UnexpectedValueException('Galaxy: Missing Planet position');
        }

        $galaxy = (int)$galaxy;
        $system = (int)$system;
        if ($galaxy > $this->server_config['num_of_galaxies'] || $system > $this->server_config['num_of_systems']) {
            $this->io->set(['type' => 'plugin univers', 'access' => 'system']);
            $this->io->status(0);
            return;
        }

        $rows = $data['rows'];
        $debrisSnapshot = $this->extractDebrisSnapshot($rows);
        $currentTime = time();
        $systemData = [];
        for ($position = 1; $position < 16; $position++) {
            if (isset($rows[$position])) {
                $line = $rows[$position];
                $line['player_name'] = filter_var($line['player_name'] ?? '');
                $line['planet_name'] = filter_var($line['planet_name'] ?? '');
                $line['planet_id'] = filter_var($line['planet_id'] ?? null, FILTER_VALIDATE_INT);
                $line['ally_tag'] = filter_var($line['ally_tag'] ?? '');
                if (isset($line['debris'])) {
                    $line['debris'] = filter_var_array($line['debris'], [
                        'metal' => FILTER_SANITIZE_NUMBER_INT,
                        'crystal' => FILTER_SANITIZE_NUMBER_INT,
                        'deuterium' => FILTER_SANITIZE_NUMBER_INT,
                    ]);
                }
                $line['status'] = filter_var($line['status'] ?? '');
                $systemData[$position] = $line;
                continue;
            }

            $systemData[$position] = [
                'planet_id' => '',
                'planet_name' => '',
                'player_name' => '',
                'status' => '',
                'ally_tag' => '',
                'debris' => ['metal' => 0, 'cristal' => 0, 'deuterium' => 0],
                'moon' => 0,
                'activity' => '',
            ];
        }

        $observedObjects = [];
        foreach ($systemData as $position => $line) {
            $planetId = isset($line['planet_id']) ? (int)$line['planet_id'] : -1;
            $moonId = isset($line['moon_id']) ? (int)$line['moon_id'] : -1;
            $moon = isset($line['moon']) ? (int)$line['moon'] : 0;

            foreach (['planet' => $planetId, 'moon' => $moon === 1 ? $moonId : 0] as $type => $externalId) {
                if ($externalId <= 0) {
                    continue;
                }
                if (isset($observedObjects[$externalId])) {
                    throw new UnexpectedValueException('Galaxy: Duplicate OGame astro object ID in snapshot');
                }
                $observedObjects[$externalId] = ['row' => $position, 'type' => $type];
            }
        }

        $this->inTransaction(function () use ($galaxy, $system, $observedObjects, $systemData, $debrisSnapshot, $currentTime): void {
            $positionIds = [];
            for ($position = 1; $position <= 15; $position++) {
                $positionIds[$position] = $this->upsertPosition(['galaxy' => $galaxy, 'system' => $system, 'row' => $position]);
            }
            $this->deleteStaleAstroObjects($galaxy, $system, array_keys($observedObjects));

            // Free moving objects' slots before assigning any destination, including swaps.
            foreach ($observedObjects as $externalId => $object) {
                $positionId = $positionIds[$object['row']];
                $this->db->sql_query('UPDATE ' . TABLE_USER_BUILDING
                    . " SET `type` = CONCAT('~', `id`) WHERE `external_id` = {$externalId}"
                    . " AND `type` IN ('planet', 'moon') AND (`position_id` <> {$positionId} OR `type` <> '{$object['type']}')");
            }

            foreach ($systemData as $position => $line) {
                $status = Check::player_status_forbidden($line['status']) ? '' : $line['status'];
                $playerId = isset($line['player_id']) ? (int)$line['player_id'] : -1;
                $planetId = isset($line['planet_id']) ? (int)$line['planet_id'] : -1;
                $moon = isset($line['moon']) ? (int)$line['moon'] : -1;
                $moonId = isset($line['moon_id']) ? (int)$line['moon_id'] : -1;
                $allyId = isset($line['ally_id']) ? (int)$line['ally_id'] : -1;
                $allyTag = $this->db->sql_escape_string($line['ally_tag'] ?? '');
                $planetName = $line['planet_name'];
                $userId = (int)$this->userData['id'];

                if ($planetId > 0) {
                    $this->writeAstroObject($planetId, $positionIds[$position], 'planet', [
                        'name' => $planetName, 'player_id' => $playerId,
                        'last_update' => $currentTime, 'last_update_user_id' => $userId,
                    ]);
                }

                if ($moonId > 0 && $moon === 1) {
                    $this->writeAstroObject($moonId, $positionIds[$position], 'moon', [
                        'name' => $planetName . ' - Moon', 'player_id' => $playerId,
                        'last_update_moon' => $currentTime, 'last_update_user_id' => $userId,
                    ]);
                }

                if ($playerId > 0) {
                    $playerName = $this->db->sql_escape_string($line['player_name']);
                    $escapedStatus = $this->db->sql_escape_string($status);
                    $this->db->sql_query("INSERT INTO " . TABLE_GAME_PLAYER . "
                        (`id`, `name`, `status`, `ally_id`, `datadate`)
                        VALUES ({$playerId}, '{$playerName}', '{$escapedStatus}', {$allyId}, {$currentTime})
                        ON DUPLICATE KEY UPDATE
                            `name` = '{$playerName}',
                            `status` = '{$escapedStatus}',
                            `ally_id` = {$allyId},
                            `datadate` = {$currentTime}");
                }

                if ($allyId > 0) {
                    $this->db->sql_query("INSERT INTO " . TABLE_GAME_ALLY . " (`id`, `tag`, `datadate`)
                        VALUES ({$allyId}, '{$allyTag}', {$currentTime})
                        ON DUPLICATE KEY UPDATE `tag` = '{$allyTag}', `datadate` = {$currentTime}");
                }
            }

            if ($debrisSnapshot !== null && defined('TABLE_GAME_DEBRIS_FIELD')) {
                $this->storeDebrisSnapshot(
                    $galaxy,
                    $system,
                    $debrisSnapshot,
                    $currentTime,
                    (int)$this->userData['id']
                );
            }

            $this->db->sql_query("UPDATE " . TABLE_USER . " SET `planet_imports` = `planet_imports` + 15 WHERE `id` = " . (int)$this->userData['id']);
        });
        $this->registerCallback('system', [
            'data' => $rows,
            'galaxy' => $galaxy,
            'system' => $system,
        ]);
        $this->io->set(['type' => 'system', 'galaxy' => $galaxy, 'system' => $system]);
        update_statistic('planetimports', 15);
        $this->logAction('system', ['coords' => $galaxy . ':' . $system]);
    }

    public function getType(): string
    {
        return 'system';
    }

    public function getRequiredGrant(): string
    {
        return 'system';
    }

    /**
     * Removes planets and moons that are no longer present in a complete
     * observation of the system. Other astro object types are left untouched.
     *
     * @param int[] $observedObjectIds
     */
    private function deleteStaleAstroObjects(int $galaxy, int $system, array $observedObjectIds): void
    {
        $observedObjectIds = array_values(array_unique(array_filter(
            array_map('intval', $observedObjectIds),
            static fn(int $id): bool => $id > 0
        )));
        $preservedIds = $observedObjectIds === []
            ? ''
            : ' AND (object.`external_id` IS NULL OR object.`external_id` NOT IN (' . implode(', ', $observedObjectIds) . '))';

        $result = $this->db->sql_query(
            'SELECT object.`id` FROM ' . TABLE_USER_BUILDING . ' object'
            . ' INNER JOIN ' . TABLE_GAME_POSITION . ' position ON position.`id` = object.`position_id`'
            . ' WHERE position.`galaxy` = ' . $galaxy
            . ' AND position.`system` = ' . $system
            . " AND object.`type` IN ('planet', 'moon')"
            . $preservedIds
        );
        $staleIds = [];
        while ($row = $this->db->sql_fetch_assoc($result)) {
            $staleIds[] = (int)$row['id'];
        }
        $this->deleteAstroObjects($staleIds);
    }

    /**
     * Extracts a complete debris observation for positions 1 to 16.
     *
     * The observation is complete only when positions 1 to 16 are all present
     * and each contains a debris object. Older extension versions send sparse
     * rows, so returning null for an incomplete payload prevents them from
     * clearing stored debris fields.
     *
     * @param array<int|string, mixed> $rows
     * @return array<int, array{metal: int, crystal: int, deuterium: int|null}>|null
     */
    private function extractDebrisSnapshot(array $rows): ?array
    {
        $snapshot = [];

        for ($position = 1; $position <= 16; $position++) {
            if (!isset($rows[$position])
                || !is_array($rows[$position])
                || !array_key_exists('debris', $rows[$position])
                || !is_array($rows[$position]['debris'])
            ) {
                return null;
            }

            $snapshot[$position] = $this->normalizeDebris($rows[$position]['debris']);
        }

        return $snapshot;
    }

    /**
     * @param array<string, mixed> $debris
     * @return array{metal: int, crystal: int, deuterium: int|null}
     */
    private function normalizeDebris(array $debris): array
    {
        $crystal = $debris['crystal'] ?? $debris['cristal'] ?? 0;
        $hasDeuterium = array_key_exists('deuterium', $debris)
            && $debris['deuterium'] !== null
            && $debris['deuterium'] !== '';

        return [
            'metal' => $this->normalizeResourceAmount($debris['metal'] ?? 0),
            'crystal' => $this->normalizeResourceAmount($crystal),
            'deuterium' => $hasDeuterium
                ? $this->normalizeResourceAmount($debris['deuterium'])
                : null,
        ];
    }

    private function normalizeResourceAmount($amount): int
    {
        $filtered = filter_var($amount, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);

        return $filtered === false ? 0 : $filtered;
    }

    /**
     * @param array<int, array{metal: int, crystal: int, deuterium: int|null}> $snapshot
     */
    private function storeDebrisSnapshot(
        int $galaxy,
        int $system,
        array $snapshot,
        int $observedAt,
        int $observerUserId
    ): void {
        $values = [];

        foreach ($snapshot as $position => $debris) {
            $deuterium = $debris['deuterium'] === null ? 'NULL' : (string)$debris['deuterium'];
            $values[] = '(' . $galaxy
                . ', ' . $system
                . ', ' . (int)$position
                . ', ' . $debris['metal']
                . ', ' . $debris['crystal']
                . ', ' . $deuterium
                . ', ' . $observedAt
                . ', ' . $observerUserId
                . ')';
        }

        $this->db->sql_query(
            'INSERT INTO ' . TABLE_GAME_DEBRIS_FIELD . ' '
            . '(`galaxy`, `system`, `position`, `metal`, `crystal`, `deuterium`, `observed_at`, `observer_user_id`) VALUES '
            . implode(', ', $values)
            . ' ON DUPLICATE KEY UPDATE '
            . '`metal` = VALUES(`metal`), '
            . '`crystal` = VALUES(`crystal`), '
            . '`deuterium` = VALUES(`deuterium`), '
            . '`observed_at` = VALUES(`observed_at`), '
            . '`observer_user_id` = VALUES(`observer_user_id`)'
        );
    }
}
