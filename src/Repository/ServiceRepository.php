<?php
namespace PassGo\Repository;

use PDO;

class ServiceRepository
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function categories(): array
    {
        return $this->pdo->query('SELECT id, name, slug, cluster FROM categories ORDER BY name')->fetchAll();
    }

    /** Escape LIKE wildcards so a user typing % or _ searches for the literal character. */
    public static function likePattern(string $q): string
    {
        return '%' . addcslashes($q, '%_\\') . '%';
    }

    /**
     * Search services by keyword (name, summary, institution), optional category, theme (cluster) and booking
     * ('none' = walk-in only, 'required' = needs a booking). The SQL text only contains fixed fragments;
     * user input is always bound.
     */
    public function search(string $q = '', ?int $categoryId = null, ?string $booking = null, ?string $cluster = null): array
    {
        $sql = 'SELECT s.id, s.name, s.summary, s.estimated_minutes, s.requires_appointment, s.integration,
                       c.id AS category_id, c.name AS category_name, c.cluster, i.name AS institution_name
                  FROM services s
                  JOIN categories c   ON c.id = s.category_id
                  JOIN institutions i ON i.id = s.institution_id
                 WHERE TRUE';
        $params = [];
        $q = trim($q);
        if ($q !== '') {
            $sql .= ' AND (s.name ILIKE :q1 OR s.summary ILIKE :q2 OR i.name ILIKE :q3)';
            $like = self::likePattern($q);
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        if ($categoryId !== null) {
            $sql .= ' AND s.category_id = :cat';
            $params[':cat'] = $categoryId;
        }
        if ($booking === 'none') {
            $sql .= ' AND NOT s.requires_appointment';
        } elseif ($booking === 'required') {
            $sql .= ' AND s.requires_appointment';
        }
        if ($cluster !== null) {
            $sql .= ' AND c.cluster = :cluster';
            $params[':cluster'] = $cluster;
        }
        $sql .= ' ORDER BY s.name';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT s.id, s.name, s.summary, s.description, s.estimated_minutes, s.requires_appointment,
                    s.institution_id, s.integration, c.id AS category_id, c.name AS category_name, c.cluster,
                    i.name AS institution_name, i.address, i.city, i.phone, i.opening_hours, i.website,
                    i.latitude, i.longitude, i.retailer
               FROM services s
               JOIN categories c   ON c.id = s.category_id
               JOIN institutions i ON i.id = s.institution_id
              WHERE s.id = :id'
        );
        $st->execute([':id' => $id]);
        return $st->fetch() ?: null;
    }

    /** Services marked for an integration, e.g. 'rvolta_dropoff'. Used to link to the bookable ones. */
    public function byIntegration(string $integration): array
    {
        $st = $this->pdo->prepare(
            'SELECT s.id, s.name, i.name AS institution_name
               FROM services s JOIN institutions i ON i.id = s.institution_id
              WHERE s.integration = :k ORDER BY s.name'
        );
        $st->execute([':k' => $integration]);
        return $st->fetchAll();
    }

    /** A few services to show on the home page. */
    public function popular(int $limit = 4): array
    {
        $st = $this->pdo->prepare(
            'SELECT s.id, s.name, s.summary, s.estimated_minutes, s.requires_appointment, s.integration,
                    c.id AS category_id, c.name AS category_name, c.cluster, i.name AS institution_name
               FROM services s
               JOIN categories c   ON c.id = s.category_id
               JOIN institutions i ON i.id = s.institution_id
              ORDER BY s.id
              LIMIT :lim'
        );
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }
}
