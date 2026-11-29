<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\OfficeRepository;

abstract class OfficeController
{
    protected const RESOURCE = '';
    private OfficeRepository $records;

    public function __construct()
    {
        $this->records = new OfficeRepository(static::RESOURCE);
    }

    public function index(): never
    {
        if (static::RESOURCE === 'bookings') {
            $filters = [];
            foreach (['workspace_id', 'employee_id'] as $field) {
                if (isset($_GET[$field])) {
                    $filters[$field] = $this->id($_GET[$field], $field);
                }
            }
            foreach (['status', 'date'] as $field) {
                if (isset($_GET[$field])) {
                    $column = $field === 'date' ? 'booking_date' : $field;
                    $filters[$column] = $this->value($column, $_GET[$field]);
                }
            }
            $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
            $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'newest';
            json_response($this->records->search($filters, $query, $sort));
        }
        if (static::RESOURCE === 'employees' && isset($_GET['department'])) {
            json_response($this->records->search(['department' => $this->value('department', $_GET['department'])], '', 'id'));
        }
        json_response($this->records->all());
    }

    public function show(string $id): never
    {
        json_response($this->find($id));
    }

    public function bookings(string $id): never
    {
        $record = $this->find($id);
        $key = static::RESOURCE === 'workspaces' ? 'workspace_id' : 'employee_id';
        json_response((new OfficeRepository('bookings'))->search([$key => $record['id']], '', 'newest'));
    }

    public function store(): never
    {
        $user = $this->writer();
        $data = $this->input(true, $user);
        $record = $this->records->add($data);
        header('Location: /api/' . static::RESOURCE . '/' . $record['id']);
        json_response($record, 201);
    }

    public function update(string $id): never
    {
        $user = $this->writer();
        $record = $this->find($id);
        if (static::RESOURCE === 'bookings' && $user['role'] !== 'manager'
            && $user['employee_id'] !== $record['employee_id']) {
            json_error('Можно менять только свои бронирования', 403);
        }
        $data = $this->input(false, $user);
        $updated = $data ? $this->records->update($record['id'], $data) : $record;
        if ($updated === null) {
            json_error('Запись не найдена', 404);
        }
        json_response($updated);
    }

    public function destroy(string $id): never
    {
        require_role('manager');
        if (!$this->records->delete($this->id($id))) {
            json_error('Запись не найдена', 404);
        }
        no_content();
    }

    private function find(string $id): array
    {
        return $this->records->find($this->id($id)) ?? json_error('Запись не найдена', 404);
    }

    private function writer(): array
    {
        return static::RESOURCE === 'bookings' ? require_auth() : require_role('manager');
    }

    private function id(mixed $value, string $field = 'id'): int
    {
        $id = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]])
            : false;
        if ($id === false) {
            json_error('Ошибка проверки данных', 422, [$field => 'Укажите положительный целый номер']);
        }
        return $id;
    }

    private function input(bool $creating, array $user): array
    {
        $input = json_input();
        [$required, $optional] = match (static::RESOURCE) {
            'bookings' => [['workspace_id', 'booking_date'], ['employee_id', 'status', 'time_slot']],
            'workspaces' => [['title', 'location'], ['description', 'zone_id']],
            'employees' => [['name', 'email', 'department'], []],
        };
        $data = [];
        foreach (array_merge($required, $optional) as $field) {
            if (array_key_exists($field, $input) || ($creating && in_array($field, $required, true))) {
                $data[$field] = $this->value($field, $input[$field] ?? null);
            }
        }
        if (static::RESOURCE === 'bookings') {
            if ($user['role'] !== 'manager') {
                if (isset($data['employee_id']) && $data['employee_id'] !== $user['employee_id']) {
                    json_error('Можно бронировать только для себя', 403);
                }
                unset($data['employee_id']);
            }
            if ($creating) {
                $data['employee_id'] ??= $user['employee_id'];
            }
        }
        return $data;
    }

    private function value(string $field, mixed $value): mixed
    {
        if (in_array($field, ['workspace_id', 'employee_id', 'zone_id'], true)) {
            return $field === 'zone_id' && $value === null ? null : $this->id($value, $field);
        }
        $text = is_string($value) ? trim($value) : '';
        $valid = match ($field) {
            'status' => in_array($text, ['new', 'confirmed', 'cancelled'], true),
            'time_slot' => in_array($text, ['morning', 'afternoon', 'full_day'], true),
            'department' => in_array($text, ['it', 'sales', 'hr', 'finance'], true),
            'booking_date' => preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $text)
                && checkdate((int) substr($text, 5, 2), (int) substr($text, 8, 2), (int) substr($text, 0, 4)),
            'email' => strlen($text) <= 150 && filter_var($text, FILTER_VALIDATE_EMAIL) !== false,
            'title' => mb_strlen($text) >= 3 && mb_strlen($text) <= 120,
            'location' => mb_strlen($text) >= 2 && mb_strlen($text) <= 150,
            'name' => mb_strlen($text) >= 2 && mb_strlen($text) <= 120,
            'description' => $value === null || is_string($value),
            default => false,
        };
        if (!$valid || str_contains($text, "\0")) {
            json_error('Ошибка проверки данных', 422, [$field => 'Проверьте значение поля']);
        }
        return match ($field) {
            'email' => strtolower($text),
            'description' => $text === '' ? null : $text,
            default => $text,
        };
    }
}
