<?php

/**
 * Query-capturing mock database for xtense unit tests.
 * Records all sql_query() calls so tests can assert on exact SQL structure
 * without a real database connection.
 */
class SpyDatabase
{
    public const ASTRO_OBJECT_ID = 42;

    public ?array $existingAstroObject = null;
    public ?array $positionOccupant = null;

    /** @var string[] */
    private array $queries = [];

    public function sql_query(string $query)
    {
        $this->queries[] = $query;
        return true;
    }

    public function sql_transaction(string $status): bool
    {
        $this->queries[] = 'TRANSACTION ' . strtoupper($status);
        return true;
    }

    public function sql_escape_string(string $string): string
    {
        return addslashes($string);
    }

    public function sql_fetch_assoc($result): array
    {
        return [];
    }

    public function sql_numrows($result): int
    {
        return 0;
    }

    public function sql_fetch_row($result): array
    {
        $query = $this->getLastQuery() ?? '';
        if (str_starts_with($query, 'SELECT `id`, GREATEST(')) {
            return str_contains($query, 'WHERE `external_id`')
                ? ($this->existingAstroObject ?? [])
                : ($this->positionOccupant ?? []);
        }
        if (preg_match('/SELECT\s+(?:object\.)?`id`\s+FROM\s+ogspy_game_astro_object/i', $query)) {
            return [self::ASTRO_OBJECT_ID];
        }
        return [null];
    }

    private int $lastInsertId = 0;

    public function sql_insertid(): int
    {
        if (str_starts_with($this->getLastQuery() ?? '', 'INSERT INTO ogspy_game_astro_object')) {
            return self::ASTRO_OBJECT_ID;
        }
        return ++$this->lastInsertId;
    }

    /** @return string[] All captured queries in order. */
    public function getQueries(): array
    {
        return $this->queries;
    }

    public function getLastQuery(): ?string
    {
        return empty($this->queries) ? null : end($this->queries);
    }

    /**
     * Returns all captured queries whose text contains $substring (case-insensitive).
     * @return string[]
     */
    public function getQueriesContaining(string $substring): array
    {
        return array_values(array_filter(
            $this->queries,
            fn(string $q): bool => stripos($q, $substring) !== false
        ));
    }

    public function reset(): void
    {
        $this->queries = [];
    }
}
