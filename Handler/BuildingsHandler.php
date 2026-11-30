<?php

if (!defined('IN_SPYOGAME')) {
    die('Hacking Attempt!');
}

class BuildingsHandler extends AbstractHandler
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
        if (!isset($coordinates, $planetName, $planetType)) {
            throw new UnexpectedValueException('Buildings- Missing data');
        }

        $buildings = $data['buildings'];
        $parsed = $this->parseCoordinates($coordinates);
        $coordinates = $parsed['coords'];
        $planetType = $this->resolvePlanetType($planetType);

        $fields = ['name' => $planetName];
        foreach ($this->database['buildings'] as $code) {
            if (isset($buildings[$code])) {
                $fields[$code] = (int)$buildings[$code];
            }
        }
        $this->inTransaction(fn() => $this->writeAstroObject(
            $planetId, $this->upsertPosition($parsed), $planetType, $fields
        ));

        $this->setPageUpdatedResponse('buildings', $coordinates);
        $this->registerCallback('buildings', [
            'coords' => explode(':', $coordinates),
            'planet_type' => $planetType,
            'planet_name' => $planetName,
            'buildings' => $buildings,
        ]);
        $this->logAction('buildings', ['coords' => $coordinates, 'planet_name' => $planetName]);
    }

    public function getType(): string
    {
        return 'buildings';
    }

    public function getRequiredGrant(): string
    {
        return 'empire';
    }
}
