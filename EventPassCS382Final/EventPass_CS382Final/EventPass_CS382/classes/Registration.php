<?php

class Registration
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // Register a user in an event
    public function register(int $uid, int $eid): string
    {
        if ($uid <= 0 || $eid <= 0) {
            throw new InvalidArgumentException('Invalid user or event ID.');
        }

        try {
            $this->db->beginTransaction();

            // Lock event row to prevent overbooking
            $q = $this->db->prepare(
                'SELECT seats FROM events WHERE event_id = ? FOR UPDATE'
            );
            $q->execute([$eid]);
            $event = $q->fetch(PDO::FETCH_ASSOC);

            if (!$event) {
                throw new Exception('Event not found.');
            }

            // Check existing registration
            $q = $this->db->prepare(
                'SELECT registration_id, status
                 FROM registrations
                 WHERE user_id = ? AND event_id = ?'
            );
            $q->execute([$uid, $eid]);
            $old = $q->fetch(PDO::FETCH_ASSOC);

            if ($old && $old['status'] !== 'cancelled') {
                throw new Exception('You are already registered.');
            }

            // Count active and attended registrations
            $q = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM registrations
                 WHERE event_id = ?
                 AND status IN ('active', 'attended')"
            );
            $q->execute([$eid]);

            $registered = (int) $q->fetchColumn();

            if ($registered >= (int) $event['seats']) {
                throw new Exception('This event is full.');
            }

            // Generate unique pass code
            $code = 'EP-' . strtoupper(bin2hex(random_bytes(3)));

            if ($old) {
                // Reactivate cancelled registration
                $q = $this->db->prepare(
                    "UPDATE registrations
                     SET pass_code = ?,
                         status = 'active',
                         registered_at = NOW()
                     WHERE registration_id = ?"
                );

                $q->execute([$code, $old['registration_id']]);
            } else {
                // Create new registration
                $q = $this->db->prepare(
                    "INSERT INTO registrations
                     (user_id, event_id, pass_code, status)
                     VALUES (?, ?, ?, 'active')"
                );

                $q->execute([$uid, $eid, $code]);
            }

            $this->db->commit();

            return $code;

        } catch (Throwable $e) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    // Cancel a registration
    public function cancel(int $uid, int $rid): void
    {
        $q = $this->db->prepare(
            "UPDATE registrations
             SET status = 'cancelled'
             WHERE registration_id = ?
             AND user_id = ?
             AND status = 'active'"
        );

        $q->execute([$rid, $uid]);

        if (!$q->rowCount()) {
            throw new Exception(
                'This registration cannot be cancelled.'
            );
        }
    }

    // Get all passes belonging to a user
    public function passes(int $uid): array
    {
        $q = $this->db->prepare(
            'SELECT r.*, e.title, e.event_date,
                    e.location, e.category
             FROM registrations r
             JOIN events e ON e.event_id = r.event_id
             WHERE r.user_id = ?
             ORDER BY r.registered_at DESC'
        );

        $q->execute([$uid]);

        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get user dashboard statistics
    public function dashboard(int $uid): array
    {
        $q = $this->db->prepare("
            SELECT
                COUNT(
                    CASE WHEN r.status IN ('active', 'attended')
                    THEN 1 END
                ) AS registered,

                COUNT(
                    CASE WHEN r.status = 'active'
                    AND e.event_date >= CURDATE()
                    THEN 1 END
                ) AS upcoming,

                COUNT(
                    CASE WHEN r.status = 'attended'
                    THEN 1 END
                ) AS attended,

                COUNT(
                    CASE WHEN r.status = 'cancelled'
                    THEN 1 END
                ) AS cancelled

            FROM registrations r
            JOIN events e ON e.event_id = r.event_id
            WHERE r.user_id = ?
        ");

        $q->execute([$uid]);

        $counts = $q->fetch(PDO::FETCH_ASSOC) ?: [];

        // Get upcoming events and available seats
        $q = $this->db->query("
            SELECT e.*,

                (e.seats - (
                    SELECT COUNT(*)
                    FROM registrations r
                    WHERE r.event_id = e.event_id
                    AND r.status IN ('active', 'attended')
                )) AS seats_left

            FROM events e
            WHERE e.event_date >= CURDATE()
            ORDER BY e.event_date ASC
            LIMIT 6
        ");

        return [
            'counts' => [
                'registered' => (int) ($counts['registered'] ?? 0),
                'upcoming' => (int) ($counts['upcoming'] ?? 0),
                'attended' => (int) ($counts['attended'] ?? 0),
                'cancelled' => (int) ($counts['cancelled'] ?? 0)
            ],

            'upcoming_events' => $q->fetchAll(PDO::FETCH_ASSOC)
        ];
    }

    // Confirm event attendance using pass code
    public function checkin(string $code): void
    {
        $code = trim($code);

        if ($code === '') {
            throw new InvalidArgumentException(
                'Pass code is required.'
            );
        }

        $q = $this->db->prepare(
            "UPDATE registrations
             SET status = 'attended'
             WHERE pass_code = ?
             AND status = 'active'"
        );

        $q->execute([$code]);

        if (!$q->rowCount()) {
            throw new Exception(
                'Active pass code not found.'
            );
        }
    }
}
