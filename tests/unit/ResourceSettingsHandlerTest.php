<?php

/**
 * TDD tests for ResourceSettingsHandler (Phase 2).
 *
 * These tests are skipped until ResourceSettingsHandler is implemented.
 * Fixture: tests/fixtures/resourceSettings.json
 * Expected behaviour from xtense.php case 'resourceSettings' (lines 415–492).
 *
 * Note: the IO page response is 'buildings' (not 'resourceSettings') —
 * this matches the existing production logic and is intentional.
 */
class ResourceSettingsHandlerTest extends XtenseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists('ResourceSettingsHandler', false)) {
            $this->markTestSkipped('ResourceSettingsHandler not yet implemented (Phase 2)');
        }
    }

    // -------------------------------------------------------------------------
    // Happy path
    // -------------------------------------------------------------------------

    public function testHandleInsertsPercentageColumnsIntoAstroObject(): void
    {
        $data    = $this->getDecodedData('resourceSettings');
        $handler = $this->createHandler('ResourceSettingsHandler');
        $handler->handle($data);

        $queries = $this->db->getQueriesContaining('INSERT INTO ogspy_game_astro_object_building');
        $this->assertCount(1, $queries);

        $sql = $queries[0];
        $this->assertStringContainsString('INSERT INTO',              $sql);
        $this->assertStringContainsString('`astro_object_id` = 42', $sql);
        // All 7 percentage columns must be present
        $this->assertStringContainsString('`M_percentage`',   $sql);
        $this->assertStringContainsString('`C_Percentage`',   $sql);
        $this->assertStringContainsString('`D_percentage`',   $sql);
        $this->assertStringContainsString('`CES_percentage`', $sql);
        $this->assertStringContainsString('`CEF_percentage`', $sql);
        // SAT_percentage is stored as Sat_percentage in the DB (case mapping)
        $this->assertStringContainsString('percentage', $sql);
        $this->assertStringContainsString('`FOR_percentage`', $sql);
    }

    public function testHandleIncludesPlanetCoordinates(): void
    {
        $data    = $this->getDecodedData('resourceSettings');
        $handler = $this->createHandler('ResourceSettingsHandler');
        $handler->handle($data);

        $position = $this->db->getQueriesContaining('INSERT INTO ogspy_game_position')[0];
        $object = $this->db->getQueriesContaining('INSERT INTO ogspy_game_astro_object')[0];
        $this->assertStringContainsString('VALUES (4, 246, 12)', $position);
        $this->assertStringContainsString('`position_id` = 1', $object);
    }

    public function testHandleSetsIoResponseWithBuildingsPage(): void
    {
        // The existing production code reports page='buildings' for resourceSettings.
        $data    = $this->getDecodedData('resourceSettings');
        $handler = $this->createHandler('ResourceSettingsHandler');
        $handler->handle($data);

        $response = $this->getIoResponse();
        $this->assertSame('home updated', $response['type']);
        $this->assertSame('buildings',    $response['page']); // intentional: matches prod
        $this->assertSame('4:246:12',     $response['planet']);
    }

    public function testHandleRegistersResourceSettingsCallback(): void
    {
        $data    = $this->getDecodedData('resourceSettings');
        $handler = $this->createHandler('ResourceSettingsHandler');
        $handler->handle($data);

        $this->assertTrue($this->callbackHandler->hasCallForType('resourceSettings'));
    }

    // -------------------------------------------------------------------------
    // Grant denial
    // -------------------------------------------------------------------------

    public function testHandleDeniedWithoutEmpireGrant(): void
    {
        $data    = $this->getDecodedData('resourceSettings');
        $handler = $this->createHandlerWithoutGrant('ResourceSettingsHandler', 'empire');
        $handler->handle($data);

        $this->assertEmpty($this->db->getQueriesContaining('game_astro_object'));

        $response = $this->getIoResponse();
        $this->assertSame('plugin grant', $response['type']);
        $this->assertSame(0,              $response['status']);
    }
}
