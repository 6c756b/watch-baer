<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

final class RatingRepository
{
    public function upsertOne(string $itemType, int $tmdbId, int $rating, string $ratedAt): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO ratings (item_type, tmdb_id, rating, rated_at) VALUES (:item_type, :tmdb_id, :rating, :rated_at)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), rated_at = VALUES(rated_at)'
        );
        $stmt->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId, 'rating' => $rating, 'rated_at' => $ratedAt]);
    }

    public function deleteOne(string $itemType, int $tmdbId): void
    {
        Database::pdo()->prepare('DELETE FROM ratings WHERE item_type = :item_type AND tmdb_id = :tmdb_id')
            ->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId]);
    }

    /** Seed ids for the recommendations approximation: the user's own highest-rated items,
     *  used to ask TMDB for "recommendations similar to X" since there's no more Trakt
     *  account history to derive personalized recommendations from directly.
     *  @param 'show'|'movie' $itemType @return int[] */
    public function topRatedTmdbIds(string $itemType, int $limit, int $minRating): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT tmdb_id FROM ratings WHERE item_type = :item_type AND rating >= :min_rating
             ORDER BY rating DESC, rated_at DESC LIMIT :limit'
        );
        $stmt->bindValue('item_type', $itemType);
        $stmt->bindValue('min_rating', $minRating, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
