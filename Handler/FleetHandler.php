<?php

if (!defined('IN_SPYOGAME')) {
    die('Hacking Attempt!');
}

class FleetHandler extends AbstractHandler
{
    public function handle(array $data): void
    {
        if (!$this->requireGrant($this->getRequiredGrant())) {
            return;
        }

        $coordinates = filter_var($data['planet']['coords']);
        $planetName = filter_var($data['planet']['name']);
        $planetType = filter_var($data['planet']['type']);
        $planetId = filter_var($data['planet']['id'], FILTER_VALIDATE_INT);
        $fleet = $data['fleet'] ?? [];
        if (!isset($coordinates, $planetName, $planetType)) {
            throw new UnexpectedValueException('Fleet: Missing Planet Details');
        }

        $parsed = $this->parseCoordinates($coordinates);
        $planetType = $this->resolvePlanetType($planetType);
        $planetTypeString = $this->planetTypeToString($planetType);
        $playerId = (int)($this->userData['player_id'] ?? -1);

        $fields = ['name' => $planetName];
        foreach ($this->database['fleet_production'] as $code) {
            if (isset($fleet[$code])) {
                $fields[$code] = (int)$fleet[$code];
            }
        }
        $this->inTransaction(function () use ($planetId, $parsed, $planetTypeString, $fields, $fleet, $playerId): void {
            $id = $this->writeAstroObject($planetId, $this->upsertPosition($parsed), $planetTypeString, $fields, insertDefaults: ['player_id' => $playerId])['id'];
            $this->upsertFleet($id, $fleet);
        });

        $this->setPageUpdatedResponse('fleet', $parsed['coords']);
        $this->registerCallback('fleet', [
            'coords' => explode(':', $parsed['coords']),
            'planet_type' => $planetType,
            'planet_name' => $planetName,
            'fleet' => $fleet,
        ]);
        $this->logAction('fleet', ['coords' => $parsed['coords'], 'planet_name' => $planetName]);
    }

    private function upsertFleet(int $id, array $fleet): void
    {
        $fields = [];
        $values = [];
        $updates = [];
        foreach ($this->database['fleet'] as $code) {
            if (isset($fleet[$code])) {
                $level = (int)$fleet[$code];
                $fields[] = "`$code`";
                $values[] = $level;
                $updates[] = "`$code` = {$level}";
            }
        }
        if ($fields === []) {
            return;
        }

        $this->db->sql_query("INSERT INTO " . TABLE_GAME_PLAYER_FLEET . " (astro_object_id, " . implode(', ', $fields) . ")
            VALUES ({$id}, " . implode(', ', $values) . ")
            ON DUPLICATE KEY UPDATE " . implode(', ', $updates));
    }

    public function getType(): string
    {
        return 'fleet';
    }

    public function getRequiredGrant(): string
    {
        return 'empire';
    }
}
