<?php
declare(strict_types=1);

namespace App\Models;

final class UserRepository extends PgRepository
{
    protected string $table = 'users';
    protected string $columns = 'id, employee_id, name, email, role';

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns}, password_hash FROM users WHERE email = lower(:email)");
        $stmt->execute(['email' => $email]);
        return $stmt->fetch() ?: null;
    }
}
