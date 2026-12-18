<?php
namespace PassGo\Repository;

use PDO;

/** Staffed drop-off points (services with integration 'rvolta_dropoff') and their free places. Read only. */
class DropoffPointRepository
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * One row per bookable drop-off service. free_places = places still free in the next $days days
     * (booked tickets only; cancelled ones free the place). next_free_at = first time that still has a place.
     */
    public function all(int $days = 7): array
    {
        $taken = "(SELECT count(*) FROM appointments a WHERE a.slot_id = t.id AND a.status = 'booked')";
        $st = $this->pdo->prepare(
            "SELECT s.id AS service_id, i.id AS institution_id, i.name, i.address, i.city, i.opening_hours,
                    i.latitude, i.longitude, i.retailer,
                    (SELECT COALESCE(SUM(GREATEST(t.capacity - $taken, 0)), 0)
                       FROM time_slots t
                      WHERE t.institution_id = i.id AND t.starts_at > now()
                        AND t.starts_at < now() + (:d1 || ' days')::interval) AS free_places,
                    (SELECT t.starts_at FROM time_slots t
                      WHERE t.institution_id = i.id AND t.starts_at > now()
                        AND t.starts_at < now() + (:d2 || ' days')::interval
                        AND t.capacity > $taken
                      ORDER BY t.starts_at LIMIT 1) AS next_free_at
               FROM services s
               JOIN institutions i ON i.id = s.institution_id
              WHERE s.integration = 'rvolta_dropoff' AND s.requires_appointment
              ORDER BY i.name"
        );
        $st->execute([':d1' => (string) $days, ':d2' => (string) $days]);
        return $st->fetchAll();
    }
}
