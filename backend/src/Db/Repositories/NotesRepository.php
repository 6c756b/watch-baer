<?php

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

final class NotesRepository
{
    /** @param 'show'|'movie' $itemType */
    public function upsert(string $itemType, int $tmdbId, string $note): void
    {
        Database::pdo()->prepare(
            'INSERT INTO notes (item_type, tmdb_id, note) VALUES (:item_type, :tmdb_id, :note)
             ON DUPLICATE KEY UPDATE note = VALUES(note)'
        )->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId, 'note' => $note]);
    }

    /** @param 'show'|'movie' $itemType */
    public function delete(string $itemType, int $tmdbId): void
    {
        Database::pdo()->prepare('DELETE FROM notes WHERE item_type = :item_type AND tmdb_id = :tmdb_id')
            ->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId]);
    }
}
