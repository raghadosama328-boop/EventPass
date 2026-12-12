<?php

class Event {

    // Database connection
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    // Get all events with search and filters
    public function all($search = '', $category = '', $date = ''): array {

        $sql = "
            SELECT e.*,
            (
                e.seats - (
                    SELECT COUNT(*)
                    FROM registrations r
                    WHERE r.event_id = e.event_id
                    AND r.status IN ('active', 'attended')
                )
            ) seats_left
            FROM events e
            WHERE 1=1
        ";

        $p = [];

        // Search by title, description, or location
        if ($search !== '') {

            $sql .= '
                AND (
                    e.title LIKE ?
                    OR e.description LIKE ?
                    OR e.location LIKE ?
                )
            ';

            $v = "%$search%";

            array_push($p, $v, $v, $v);
        }

        // Filter by category
        if ($category !== '') {
            $sql .= ' AND e.category = ?';
            $p[] = $category;
        }

        // Filter by date
        if ($date !== '') {
            $sql .= ' AND e.event_date = ?';
            $p[] = $date;
        }

        // Sort events by date
        $sql .= ' ORDER BY e.event_date';

        $q = $this->db->prepare($sql);
        $q->execute($p);

        return $q->fetchAll();
    }

    // Add or update an event
    public function save($d): void {

        // Validate required fields
        foreach (
            ['title', 'category', 'event_date', 'location', 'seats']
            as $f
        ) {
            if (empty($d[$f])) {
                throw new Exception(
                    'Complete all required event fields.'
                );
            }
        }

        // Validate number of seats
        if ((int)$d['seats'] < 1) {
            throw new Exception(
                'Seats must be at least 1.'
            );
        }

        // Update existing event. Lock the event row and ensure the new
        // capacity cannot be lower than its active/attended registrations.
        if (!empty($d['event_id'])) {

            $this->db->beginTransaction();
            try {
                $eventId = (int)$d['event_id'];
                $q = $this->db->prepare(
                    'SELECT seats FROM events WHERE event_id = ? FOR UPDATE'
                );
                $q->execute([$eventId]);
                if (!$q->fetch()) {
                    throw new Exception('Event not found.');
                }

                $q = $this->db->prepare(
                    "SELECT COUNT(*) FROM registrations
                     WHERE event_id = ? AND status IN ('active', 'attended')"
                );
                $q->execute([$eventId]);
                $registered = (int)$q->fetchColumn();

                if ((int)$d['seats'] < $registered) {
                    throw new Exception(
                        'Seats cannot be lower than the current active and attended registrations (' . $registered . ').'
                    );
                }

                $q = $this->db->prepare(
                    'UPDATE events
                     SET title=?, description=?, category=?,
                         event_date=?, location=?, seats=?
                     WHERE event_id=?'
                );

                $q->execute([
                    $d['title'],
                    $d['description'] ?? '',
                    $d['category'],
                    $d['event_date'],
                    $d['location'],
                    (int)$d['seats'],
                    $eventId
                ]);
                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $e;
            }

        } else {

            // Insert new event
            $q = $this->db->prepare(
                'INSERT INTO events
                 (title, description, category, event_date, location, seats)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );

            $q->execute([
                $d['title'],
                $d['description'] ?? '',
                $d['category'],
                $d['event_date'],
                $d['location'],
                (int)$d['seats']
            ]);
        }
    }

    // Delete an event
    public function delete($id): void {

        $q = $this->db->prepare(
            'DELETE FROM events WHERE event_id=?'
        );

        $q->execute([$id]);
    }

    // Get system statistics
    public function stats(): array {

        return [

            // Total users
            'users' => (int)$this->db
                ->query('SELECT COUNT(*) FROM users')
                ->fetchColumn(),

            // Total events
            'events' => (int)$this->db
                ->query('SELECT COUNT(*) FROM events')
                ->fetchColumn(),

            // Total registrations
            'registrations' => (int)$this->db
                ->query('SELECT COUNT(*) FROM registrations')
                ->fetchColumn(),

            // Registrations for each event
            'by_event' => $this->db->query(
                'SELECT e.title,
                        COUNT(r.registration_id) total
                 FROM events e
                 LEFT JOIN registrations r
                    ON e.event_id = r.event_id
                 GROUP BY e.event_id'
            )->fetchAll()

        ];
    }
}
