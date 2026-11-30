<?php

if (!defined('IN_SPYOGAME')) {
    die('Hacking Attempt!');
}

class DefenseHandler extends AbstractHandler
{
    public function handle(array $data): void
    {
        if (!$this->requireGrant($this->getRequiredGrant())) {
            return;
        }

        $coordinates = filter_var($data['planet']['coords']);
        $planetName = filter_var($data['planet']['name']);
        $planetId = filter_var($data['planet']['id'], FILTER_VALIDATE_INT);
        $planetType = filter_var($data['planet']['type']);
        $defense = $data['defense'] ?? [];
        if (!isset($coordinates, $planetName, $planetType)) {
            throw new UnexpectedValueException('Defense: Missing Planet Details');
        }

        $parsed = $this->parseCoordinates($coordinates);
        $planetType = $this->resolvePlanetType($planetType);
        $planetTypeString = $this->planetTypeToString($planetType);
        $playerId = (int)($this->userData['player_id'] ?? -1);

        $fields = [];
        $values = [];
        $updates = [];
        $callbackDefense = [];
        foreach ($this->database['defense'] as $code) {
            if (isset($defense[$code])) {
                $level = (int)$defense[$code];
                $fields[] = "`$code`";
                $values[] = $level;
                $updates[] = "`$code` = {$level}";
                $callbackDefense[$code] = $level;
            }
        }

        $this->inTransaction(function () use ($planetId, $parsed, $planetTypeString, $planetName, $playerId, $fields, $values, $updates): void {
            $id = $this->writeAstroObject($planetId, $this->upsertPosition($parsed), $planetTypeString, [
                'name' => $planetName,
            ], insertDefaults: ['player_id' => $playerId])['id'];
            if ($fields !== []) {
                $this->db->sql_query("INSERT INTO " . TABLE_GAME_PLAYER_DEFENSE . "
                    (astro_object_id, " . implode(', ', $fields) . ")
                    VALUES ({$id}, " . implode(', ', $values) . ")
                    ON DUPLICATE KEY UPDATE " . implode(', ', $updates));
            }
        });

        $this->setPageUpdatedResponse('defense', $parsed['coords']);
        $this->registerCallback('defense', [
            'coords' => explode(':', $parsed['coords']),
            'planet_type' => $planetType,
            'planet_name' => $planetName,
            'defense' => $callbackDefense,
        ]);
        $this->logAction('defense', ['coords' => $parsed['coords'], 'planet_name' => $planetName]);
    }

    public function getType(): string
    {
        return 'defense';
    }

    public function getRequiredGrant(): string
    {
        return 'empire';
    }
}
