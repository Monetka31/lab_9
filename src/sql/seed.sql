-- Первые сотрудники, места и бронирования перенесены из JSON лабораторной №7.

BEGIN;

INSERT INTO employees (name, email, department) VALUES
    ('Иванов Иван', 'ivanov@example.com', 'it'),
    ('Смирнова Анна', 'smirnova@example.com', 'sales'),
    ('Петров Олег', 'petrov@example.com', 'it'),
    ('Кузнецова Мария', 'kuznetsova@example.com', 'hr'),
    ('Фёдоров Дмитрий', 'fedorov@example.com', 'finance'),
    ('Васильева Елена', 'vasilieva@example.com', 'sales'),
    ('Орлова Елена', 'orlova@example.com', 'hr');

INSERT INTO employee_profiles (employee_id, phone, position) VALUES
    (1, '+7 900 000-00-01', 'Разработчик'),
    (2, NULL, 'Менеджер'),
    (4, NULL, 'Специалист по персоналу'),
    (7, NULL, NULL);

INSERT INTO office_zones (title, floor) VALUES
    ('Тихая зона', 1),
    ('Открытая зона', 2),
    ('Переговорные', 3);

INSERT INTO workspaces (title, location, description, zone_id) VALUES
    ('Стол №5 (open space)', '2 этаж, у окна', 'Открытое пространство, монитор 27"', 2),
    ('Переговорная «Алтай»', '3 этаж', 'Закрытая комната на 6 человек, проектор', 3),
    ('Кабинет тишины №2', '1 этаж', 'Отдельный кабинет на 1 человека, без окон', 1),
    ('Стол №8 (open space)', '2 этаж, у лифта', 'Открытое пространство, две розетки', 2),
    ('Резервный стол', '1 этаж', NULL, NULL);

INSERT INTO equipment (title) VALUES
    ('Монитор 27"'),
    ('Проектор'),
    ('Док-станция'),
    ('Розетки');

INSERT INTO workspace_equipment (workspace_id, equipment_id) VALUES
    (1, 1),
    (1, 3),
    (2, 2),
    (4, 1),
    (4, 4);

INSERT INTO bookings (workspace_id, employee_id, status, time_slot, booking_date) VALUES
    (1, 1, 'confirmed', 'morning', '2026-10-01'),
    (1, 2, 'new', 'afternoon', '2026-10-10'),
    (1, 3, 'cancelled', 'full_day', '2026-10-15'),
    (2, 4, 'confirmed', 'full_day', '2026-09-28'),
    (2, 5, 'new', 'morning', '2026-10-12'),
    (2, 6, 'confirmed', 'afternoon', '2026-10-25'),
    (3, 1, 'new', 'morning', '2026-10-08');

INSERT INTO users (employee_id, name, email, password_hash, role)
SELECT id, name, email, '$2y$10$7C34QkaFyrA19d6lYCxjCesVBfRDnpZsEMoBFwc5sZCoI7uz2VWFS',
       CASE WHEN id = 1 THEN 'manager' ELSE 'employee' END
FROM employees ORDER BY id;

COMMIT;
