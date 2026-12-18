<?php
namespace PassGo\Repository;

use PDO;

/**
 * Staffed drop-off points (institutions flagged is_dropoff_point) with their free places. Read only.
 * There is ONE drop-off service (integration 'rvolta_dropoff'); the person chooses the point when booking.
 */
class DropoffPointRepository
{
    const PAGE_SIZE = 8;

    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** The single drop-off service. */
    public function serviceId(): ?int
    {
        $id = $this->pdo->query("SELECT id FROM services WHERE integration = 'rvolta_dropoff' ORDER BY id LIMIT 1")->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /**
     * SQL of one row per point. free_places = places still free in the next 7 days (booked tickets only; a cancelled
     * ticket frees its place). next_free_at = first time that still has a place. distance_m only with a location.
     */
    private function select(): string
    {
        $taken = "(SELECT count(*) FROM appointments a WHERE a.slot_id = t.id AND a.status = 'booked')";
        return "SELECT (SELECT id FROM services WHERE integration = 'rvolta_dropoff' ORDER BY id LIMIT 1) AS service_id,
                       i.id AS institution_id, i.name, i.address, i.city, i.opening_hours, i.phone,
                       i.latitude, i.longitude, i.retailer,
                       (SELECT COALESCE(SUM(GREATEST(t.capacity - $taken, 0)), 0)
                          FROM time_slots t
                         WHERE t.institution_id = i.id AND t.starts_at > now() AND t.starts_at < now() + INTERVAL '7 days') AS free_places,
                       (SELECT t.starts_at FROM time_slots t
                         WHERE t.institution_id = i.id AND t.starts_at > now() AND t.starts_at < now() + INTERVAL '7 days'
                           AND t.capacity > $taken
                         ORDER BY t.starts_at LIMIT 1) AS next_free_at,
                       CASE WHEN p.la IS NULL OR i.latitude IS NULL THEN NULL
                            ELSE round(2 * 6371000 * asin(sqrt(
                                 power(sin(radians(i.latitude - p.la) / 2), 2)
                               + cos(radians(p.la)) * cos(radians(i.latitude)) * power(sin(radians(i.longitude - p.ln) / 2), 2))))::int
                       END AS distance_m
                  FROM institutions i
                  CROSS JOIN (SELECT CAST(:la AS float8) AS la, CAST(:ln AS float8) AS ln) p
                 WHERE i.is_dropoff_point";
    }

    private function location(?float $lat, ?float $lng): array
    {
        $has = $lat !== null && $lng !== null;
        return [':la' => $has ? $lat : null, ':ln' => $has ? $lng : null];
    }

    /** Every point (used by the REST API, which sorts and cuts the list itself). */
    public function all(): array
    {
        $st = $this->pdo->prepare($this->select() . ' ORDER BY i.name');
        $st->execute($this->location(null, null));
        return $st->fetchAll();
    }

    /**
     * One page of points for the chooser: optional text (name or town), optional chain, nearest first when a
     * location is given, otherwise A to Z. Returns ['rows' => [...], 'total' => n, 'page' => n, 'pages' => n].
     * User input is always bound.
     */
    public function search(string $q = '', ?string $chain = null, ?float $lat = null, ?float $lng = null, int $page = 1): array
    {
        $where = '';
        $params = $this->location($lat, $lng);
        $q = trim($q);
        if ($q !== '') {
            $where .= ' AND (i.name ILIKE :q1 OR i.city ILIKE :q2)';
            $like = ServiceRepository::likePattern($q);
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($chain === 'none') {
            $where .= ' AND i.retailer IS NULL';
        } elseif ($chain !== null && $chain !== '') {
            $where .= ' AND i.retailer = :chain';
            $params[':chain'] = $chain;
        }

        $count = $this->pdo->prepare('SELECT count(*) FROM institutions i WHERE i.is_dropoff_point' . $where);
        $countParams = $params;
        unset($countParams[':la'], $countParams[':ln']);
        $count->execute($countParams);
        $total = (int) $count->fetchColumn();

        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $order = ($lat !== null && $lng !== null) ? 'distance_m NULLS LAST, i.name' : 'i.name';
        $st = $this->pdo->prepare('SELECT * FROM (' . $this->select() . $where . ') x ORDER BY ' . str_replace('i.name', 'name', $order)
            . ' LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE));
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** One point by institution id, or null if it does not exist or is not a drop-off point. */
    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare($this->select() . ' AND i.id = :id');
        $st->execute($this->location(null, null) + [':id' => $id]);
        return $st->fetch() ?: null;
    }
}
