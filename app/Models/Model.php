<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Session;
use App\Security\Permissions;
use App\Security\Roles;
use PDO;
use RuntimeException;

abstract class Model
{
    protected string $table;
    protected string $primaryKey = 'id';
    protected bool $tenantScoped = true;
    protected array $fillable = [];
    protected array $attributes = [];

    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    public function fill(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            if ($key === $this->primaryKey || in_array($key, $this->fillable, true)) {
                $this->attributes[$key] = $value;
            }
        }

        return $this;
    }

    public function save(): bool
    {
        return isset($this->attributes[$this->primaryKey])
            ? $this->update()
            : $this->insert();
    }

    public static function find(int|string $id): ?array
    {
        $model = new static();
        $params = ['id' => $id];
        $sql = sprintf(
            'SELECT * FROM %s WHERE %s = :id%s LIMIT 1',
            $model->table,
            $model->primaryKey,
            $model->tenantWhereClause($params)
        );

        $statement = self::db()->prepare($sql);
        $statement->execute($params);

        $result = $statement->fetch();

        return $result ?: null;
    }

    public static function all(): array
    {
        $model = new static();
        $params = [];
        $sql = sprintf(
            'SELECT * FROM %s%s ORDER BY %s DESC',
            $model->table,
            $model->tenantSelectClause($params),
            $model->primaryKey
        );

        $statement = self::db()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function delete(int|string $id): bool
    {
        $model = new static();
        $params = ['id' => $id];
        $sql = sprintf(
            'DELETE FROM %s WHERE %s = :id%s',
            $model->table,
            $model->primaryKey,
            $model->tenantWhereClause($params)
        );

        $statement = self::db()->prepare($sql);

        return $statement->execute($params);
    }

    public function toArray(): array
    {
        return $this->attributes;
    }

    protected static function db(): PDO
    {
        return Database::getInstance()->getConnection();
    }

    protected function insert(): bool
    {
        $data = $this->databaseAttributes();
        unset($data[$this->primaryKey]);

        if ($this->shouldScopeByTenant() && !isset($data['tenant_id'])) {
            $data['tenant_id'] = $this->currentTenantId();
        }

        $columns = array_keys($data);
        $placeholders = array_map(fn (string $column): string => ':' . $column, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        $statement = self::db()->prepare($sql);
        $success = $statement->execute($data);

        if ($success) {
            $this->attributes[$this->primaryKey] = (int) self::db()->lastInsertId();
        }

        return $success;
    }

    protected function update(): bool
    {
        $data = $this->databaseAttributes();
        $id = $data[$this->primaryKey];
        unset($data[$this->primaryKey]);

        if ($this->shouldScopeByTenant() && isset($data['tenant_id'])) {
            $data['tenant_id'] = $this->currentTenantId();
        }

        $assignments = array_map(
            fn (string $column): string => $column . ' = :' . $column,
            array_keys($data)
        );

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s = :primary_key%s',
            $this->table,
            implode(', ', $assignments),
            $this->primaryKey,
            $this->tenantWhereClause($data)
        );

        $data['primary_key'] = $id;

        return self::db()->prepare($sql)->execute($data);
    }

    protected function databaseAttributes(): array
    {
        $data = [];

        foreach ($this->attributes as $key => $value) {
            if ($key === $this->primaryKey || in_array($key, $this->fillable, true)) {
                // Arrays são persistidos como JSON para campos estruturados.
                $data[$key] = is_array($value)
                    ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $value;
            }
        }

        return $data;
    }

    protected function tenantSelectClause(array &$params): string
    {
        if (!$this->shouldScopeByTenant()) {
            return '';
        }

        $params['tenant_id_scope'] = $this->currentTenantId();

        return ' WHERE tenant_id = :tenant_id_scope';
    }

    protected function tenantWhereClause(array &$params): string
    {
        if (!$this->shouldScopeByTenant()) {
            return '';
        }

        $params['tenant_id_scope'] = $this->currentTenantId();

        return ' AND tenant_id = :tenant_id_scope';
    }

    protected function shouldScopeByTenant(): bool
    {
        return $this->tenantScoped && (!$this->isSuperAdmin() || $this->isImpersonating());
    }

    protected function currentTenantId(): int
    {
        Session::start();

        $tenantId = $_SESSION['tenant_id'] ?? $_SESSION['user']['tenant_id'] ?? null;

        if (!$tenantId) {
            throw new RuntimeException('Tenant da sessão não definido.');
        }

        return (int) $tenantId;
    }

    protected function isSuperAdmin(): bool
    {
        Session::start();

        $permissions = $_SESSION['user']['permissions'] ?? [];
        if (is_array($permissions) && in_array(Permissions::PANEL_SHZ_ACCESS, $permissions, true)) {
            return true;
        }

        $role = $_SESSION['user']['role'] ?? $_SESSION['role'] ?? null;

        return $role === Roles::SUPER_ADMIN;
    }

    protected function isImpersonating(): bool
    {
        Session::start();

        return !empty($_SESSION['is_impersonating']);
    }
}
