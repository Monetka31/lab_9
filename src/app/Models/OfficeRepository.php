<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class OfficeRepository extends PgRepository
{
    public function __construct(string $resource)
    {
        $this->table = $resource;
        $this->columns = match ($resource) {
            'bookings' => 'id, workspace_id, employee_id, booking_date, status, time_slot',
            'workspaces' => 'id, title, location, description, zone_id',
            'employees' => 'id, name, email, department',
            default => throw new \LogicException('Неизвестный ресурс'),
        };
    }

    public function search(array $filters, string $query, string $sort): array
    {
        $where = [];
        $params = $filters;
        foreach ($filters as $column => $value) {
            $where[] = "r.$column = :$column";
        }
        $columns = 'r.' . str_replace(', ', ', r.', $this->columns);
        $joins = '';
        if ($this->table === 'bookings') {
            $columns .= ', w.title AS workspace, w.location, e.name AS employee';
            $joins = ' JOIN workspaces w ON w.id = r.workspace_id JOIN employees e ON e.id = r.employee_id';
            if ($query !== '') {
                $where[] = 'strpos(lower(w.title COLLATE "und-x-icu"), lower(:place COLLATE "und-x-icu")) + strpos(lower(e.name COLLATE "und-x-icu"), lower(:person COLLATE "und-x-icu")) > 0';
                $params['place'] = $params['person'] = $query;
            }
        }
        $order = match ($sort) {
            'date' => 'r.booking_date ASC, r.id ASC',
            'newest' => 'r.id DESC',
            default => 'r.id ASC',
        };
        $sql = "SELECT $columns FROM {$this->table} r$joins";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $stmt = $this->pdo()->prepare("$sql ORDER BY $order");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
