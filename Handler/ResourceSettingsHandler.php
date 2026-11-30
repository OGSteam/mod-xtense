<?php

if (!defined('IN_SPYOGAME')) {
    die('Hacking Attempt!');
}

class ResourceSettingsHandler extends AbstractHandler
{
    public function handle(array $data): void
    {
        if (!$this->requireGrant($this->getRequiredGrant())) {
            return;
        }

        $coordinates = filter_var($data['planet']['coords']);
        $planetName = filter_var($data['planet']['name']);
        $planetType = filter_var($data['planet']['type'], FILTER_VALIDATE_INT);
        $planetId = filter_var($data['planet']['id'], FILTER_VALIDATE_INT);
        $resourceSettings = isset($data['resourceSettings']) && is_array($data['resourceSettings'])
            ? $data['resourceSettings']
            : null;

        if (!isset($coordinates, $planetName, $planetType)
            || $planetId === false
            || $planetType === false
            || $resourceSettings === null
        ) {
            throw new UnexpectedValueException('ResourceSettings: Missing or invalid planet details or resourceSettings data');
        }

        $parsed = $this->parseCoordinates($coordinates);
        $coordinates = $parsed['coords'];
        $planetTypeConstant = $this->resolvePlanetType($planetType);
        $planetTypeString = $this->planetTypeToString($planetTypeConstant);

        $settingsMap = [
            'M_percentage' => 'M_percentage',
            'C_Percentage' => 'C_Percentage',
            'D_percentage' => 'D_percentage',
            'CES_percentage' => 'CES_percentage',
            'CEF_percentage' => 'CEF_percentage',
            'SAT_percentage' => 'Sat_percentage',
            'FOR_percentage' => 'FOR_percentage',
        ];

        $fields = ['name' => $planetName];
        foreach ($settingsMap as $jsonKey => $databaseColumn) {
            $fields[$databaseColumn] = isset($resourceSettings[$jsonKey]) ? (int)$resourceSettings[$jsonKey] : 100;
        }
        $this->inTransaction(fn() => $this->writeAstroObject(
            $planetId, $this->upsertPosition($parsed), $planetTypeString, $fields
        ));

        // The existing Xtense protocol reports resource settings as a buildings page update.
        $this->setPageUpdatedResponse('buildings', $coordinates);
        $this->registerCallback('resourceSettings', [
            'coords' => explode(':', $coordinates),
            'planet_type' => $planetTypeConstant,
            'planet_name' => $planetName,
            'resourceSettings' => $resourceSettings,
        ]);
        $this->logAction('resourceSettings', ['coords' => $coordinates, 'planet_name' => $planetName]);
    }

    public function getType(): string
    {
        return 'resourceSettings';
    }

    public function getRequiredGrant(): string
    {
        return 'empire';
    }
}
